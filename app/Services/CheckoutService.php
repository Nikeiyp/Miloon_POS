<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\HoldOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\TransactionRequest;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(private StockService $stock)
    {
    }

    /**
     * @return array{order: Order, duplicate: bool}
     */
    public function checkout(User $actor, array $data): array
    {
        $hash = $this->payloadHash($data);

        try {
            $order = DB::transaction(fn () => $this->create($actor, $data, $hash));

            return ['order' => $order, 'duplicate' => false];
        } catch (UniqueConstraintViolationException $e) {
            // request_key sudah pernah dipakai: retry / double-click / response sebelumnya hilang
            $existing = TransactionRequest::where('request_key', $data['request_key'])->first();

            if (! $existing) {
                throw $e; // unique violation lain (bukan idempotency), jangan ditelan
            }

            if ($existing->payload_hash !== $hash || $existing->actor_id !== $actor->id) {
                abort(409, 'Request key ini sudah dipakai untuk transaksi yang berbeda.');
            }

            if ($existing->status !== 'succeeded' || ! $existing->order_id) {
                abort(409, 'Transaksi ini sedang diproses. Coba cek lagi sebentar.');
            }

            return ['order' => $existing->order->load('items', 'payments'), 'duplicate' => true];
        }
    }

    private function create(User $actor, array $data, string $hash): Order
    {
        $now = now();

        // 1. Daftarkan request dulu. Kalau key sama sudah ada, INSERT ini gagal -> ditangani di atas.
        //    Karena satu transaction dengan order, registry ikut batal kalau order gagal dibuat.
        $registry = TransactionRequest::create([
            'request_key' => $data['request_key'],
            'actor_id' => $actor->id,
            'payload_hash' => $hash,
            'status' => 'processing',
        ]);

        // 1b. Order berasal dari hold? Kunci barisnya: hold hanya boleh dikonversi SEKALI.
        $hold = null;

        if (! empty($data['hold_id'])) {
            $hold = HoldOrder::whereKey($data['hold_id'])->lockForUpdate()->first();

            if (! $hold || ! $hold->isActive()) {
                throw ValidationException::withMessages([
                    'hold_id' => 'Hold order ini sudah diproses atau dibuang. Cek riwayat order sebelum membuat order baru.',
                ]);
            }
        }

        // 2. Harga dihitung ulang dari database; client tidak dipercaya
        [$lines, $subtotal] = $this->priceLines($data['items']);
        $total = $subtotal; // diskon/promo menyusul

        // 3. Pembayaran
        $method = $data['payment_method'];
        $isCash = $method === 'cash';
        $cash = $isCash ? (int) ($data['cash_received'] ?? 0) : null;

        if ($isCash && $cash < $total) {
            throw ValidationException::withMessages(['cash_received' => 'Uang diterima kurang dari total.']);
        }

        $customer = ! empty($data['customer']) ? $this->resolveCustomer($data['customer']) : null;

        // 4. Order + item
        $order = Order::create([
            'order_number' => $this->nextOrderNumber($now),
            'customer_id' => $customer?->id,
            'customer_name' => $customer?->name,
            'customer_whatsapp' => $customer?->whatsapp,
            'order_type' => $data['order_type'],
            'order_status' => 'confirmed',
            'payment_status' => $isCash ? 'paid' : 'pending',
            'note' => $data['note'] ?? null,
            'subtotal' => $subtotal,
            'discount_total' => 0,
            'total' => $total,
            'created_by' => $actor->id,
        ]);

        $items = $order->items()->createMany($lines);

        // 5. Reservasi stok FIFO + snapshot HPP/resep per baris.
        //    Stok kurang -> ValidationException -> seluruh transaction (order, registry) dibatalkan.
        $modifierIds = collect($lines)
            ->map(fn ($line) => collect($line['modifiers'])->pluck('id')->all())
            ->all();

        $this->stock->reserveForOrder($order, $items, $modifierIds);

        // 6. Payment
        $order->payments()->create([
            'method' => $method,
            'amount' => $total,
            'status' => $isCash ? 'paid' : 'pending',
            'cash_received' => $cash,
            'change_amount' => $isCash ? $cash - $total : null,
            'confirmed_by' => $isCash ? $actor->id : null,
            'paid_at' => $isCash ? $now : null,
        ]);

        // Cash langsung lunas: reservasi menjadi pengurangan stok permanen.
        // QRIS pending: stok tetap ditahan sampai dikonfirmasi atau dibatalkan.
        if ($isCash) {
            $this->stock->consumeOrder($order, $actor);
        }

        $registry->update([
            'status' => 'succeeded',
            'order_id' => $order->id,
            'hold_order_id' => $hold?->id,
        ]);

        if ($hold) {
            $hold->update(['status' => 'converted']);

            Audit::record('hold.converted', $hold, ['status' => 'open'], [
                'status' => 'converted',
                'order_number' => $order->order_number,
            ]);
        }

        Audit::record('order.created', $order, null, [
            'order_number' => $order->order_number,
            'total' => $total,
            'payment_method' => $method,
            'payment_status' => $order->payment_status,
        ]);

        return $order->load('items', 'payments');
    }

    /** @return array{0: array<int, array>, 1: int} [baris item, subtotal] */
    private function priceLines(array $items): array
    {
        $products = Product::with('modifiers')
            ->whereIn('id', collect($items)->pluck('product_id'))
            ->get()
            ->keyBy('id');

        $lines = [];
        $subtotal = 0;

        foreach ($items as $item) {
            $product = $products->get($item['product_id']);

            if (! $product || $product->status !== 'active') {
                throw ValidationException::withMessages([
                    'items' => ($product?->name ?? 'Produk').' sedang tidak tersedia.',
                ]);
            }

            $allowed = $product->modifiers->where('is_active', true)->keyBy('id');

            $modifiers = collect($item['modifier_ids'] ?? [])
                ->unique()
                ->map(function ($id) use ($allowed, $product) {
                    $modifier = $allowed->get($id);

                    if (! $modifier) {
                        throw ValidationException::withMessages([
                            'items' => "Topping tidak valid untuk {$product->name}.",
                        ]);
                    }

                    return [
                        'id' => $modifier->id,
                        'name' => $modifier->name,
                        'price_delta' => $modifier->price_delta,
                    ];
                })
                ->values();

            $unitPrice = $product->base_price + $modifiers->sum('price_delta');

            if ($unitPrice < 0) {
                throw ValidationException::withMessages([
                    'items' => "Harga {$product->name} tidak valid.",
                ]);
            }

            $lineTotal = $unitPrice * $item['quantity'];
            $subtotal += $lineTotal;

            $lines[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => $unitPrice,
                'quantity' => $item['quantity'],
                'modifiers' => $modifiers->all(),
                'line_total' => $lineTotal,
            ];
        }

        return [$lines, $subtotal];
    }

    private function resolveCustomer(array $input): Customer
    {
        $whatsapp = Customer::normalizeWhatsapp($input['whatsapp']);

        if (! $whatsapp) {
            throw ValidationException::withMessages([
                'customer.whatsapp' => 'Nomor WhatsApp tidak valid. Gunakan format 08xx atau 628xx.',
            ]);
        }

        $customer = Customer::withTrashed()->where('whatsapp', $whatsapp)->first();

        if ($customer?->trashed()) {
            $customer->restore();
        }

        return $customer ?? Customer::create([
            'name' => trim($input['name']),
            'whatsapp' => $whatsapp,
        ]);
    }

    /** MLN-20261203-0001. Baris sequence dikunci selama transaction berjalan. */
    private function nextOrderNumber(CarbonInterface $now): string
    {
        $date = $now->toDateString();

        DB::table('order_sequences')->insertOrIgnore([
            'business_date' => $date,
            'last_number' => 0,
        ]);

        $next = DB::table('order_sequences')
            ->where('business_date', $date)
            ->lockForUpdate()
            ->value('last_number') + 1;

        DB::table('order_sequences')
            ->where('business_date', $date)
            ->update(['last_number' => $next]);

        return sprintf('MLN-%s-%04d', $now->format('Ymd'), $next);
    }

    /** Sidik jari isi transaksi, untuk mendeteksi key yang sama dipakai dengan isi berbeda. */
    private function payloadHash(array $data): string
    {
        $payload = Arr::except($data, ['request_key']);

        $payload['items'] = collect($payload['items'])
            ->map(fn ($item) => [
                'p' => (int) $item['product_id'],
                'q' => (int) $item['quantity'],
                'm' => collect($item['modifier_ids'] ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values()
                    ->all(),
            ])
            ->sortBy(fn ($item) => $item['p'].':'.implode(',', $item['m']))
            ->values()
            ->all();

        return hash('sha256', json_encode($payload));
    }
}