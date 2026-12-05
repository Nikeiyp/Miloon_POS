<?php

namespace App\Services;

use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\ModifierComponent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RecipeComponent;
use App\Models\RecipeVersion;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockService
{
    /** Penerimaan barang: membentuk batch baru di RESERVE. */
    public function receive(User $actor, InventoryItem $item, int $quantity, int $totalCost): InventoryBatch
    {
        return DB::transaction(function () use ($actor, $item, $quantity, $totalCost) {
            $batch = InventoryBatch::create([
                'batch_code' => 'tmp-'.Str::random(20),
                'inventory_item_id' => $item->id,
                'received_at' => now(),
                'accepted_qty' => $quantity,
                'reserve_qty' => $quantity,
                'active_qty' => 0,
                'held_qty' => 0,
                'cost_total' => $totalCost,
                'status' => 'usable',
                'created_by' => $actor->id,
            ]);

            $batch->update(['batch_code' => sprintf('B-%05d', $batch->id)]);

            StockMovement::create([
                'inventory_item_id' => $item->id,
                'batch_id' => $batch->id,
                'type' => 'receipt',
                'to_location' => 'RESERVE',
                'quantity' => $quantity,
                'value' => $totalCost,
                'source_type' => 'receipt',
                'user_id' => $actor->id,
            ]);

            Audit::record('stock.received', $batch, null, [
                'item' => $item->name,
                'quantity' => $quantity,
                'cost_total' => $totalCost,
            ]);

            return $batch;
        });
    }

    /**
     * Transfer RESERVE -> ACTIVE, batch tertua dulu.
     * Aturan SRS: hanya boleh saat stok ACTIVE habis.
     */
    public function transfer(User $actor, InventoryItem $item, int $quantity): void
    {
        DB::transaction(function () use ($actor, $item, $quantity) {
            $batches = InventoryBatch::where('inventory_item_id', $item->id)
                ->where('status', 'usable')
                ->orderBy('received_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($batches->sum('active_qty') > 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Transfer {$item->name} hanya boleh saat stok Active habis.",
                ]);
            }

            if ($batches->sum('reserve_qty') < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => "Stok Reserve {$item->name} tidak cukup.",
                ]);
            }

            $left = $quantity;

            foreach ($batches as $batch) {
                if ($left === 0) {
                    break;
                }

                $move = min($left, $batch->reserve_qty);

                if ($move === 0) {
                    continue;
                }

                $batch->update([
                    'reserve_qty' => $batch->reserve_qty - $move,
                    'active_qty' => $batch->active_qty + $move,
                ]);

                StockMovement::create([
                    'inventory_item_id' => $item->id,
                    'batch_id' => $batch->id,
                    'type' => 'transfer',
                    'from_location' => 'RESERVE',
                    'to_location' => 'ACTIVE',
                    'quantity' => $move,
                    'value' => $this->valueOf($batch, $move),
                    'source_type' => 'manual',
                    'user_id' => $actor->id,
                ]);

                $left -= $move;
            }

            Audit::record('stock.transferred', $item, null, ['quantity' => $quantity]);
        });
    }

    /**
     * Posisi stok per bahan.
     * available = active - held (yang benar-benar bisa dijual sekarang).
     *
     * @param  array<int, int>  $itemIds
     * @return array<int, array{reserve: int, active: int, held: int, available: int, total: int}>
     */
    public function levels(array $itemIds): array
    {
        $rows = InventoryBatch::query()
            ->whereIn('inventory_item_id', $itemIds)
            ->where('status', 'usable')
            ->selectRaw('inventory_item_id, SUM(reserve_qty) AS reserve, SUM(active_qty) AS active, SUM(held_qty) AS held')
            ->groupBy('inventory_item_id')
            ->get()
            ->keyBy('inventory_item_id');

        $levels = [];

        foreach ($itemIds as $id) {
            $row = $rows->get($id);
            $reserve = (int) ($row?->reserve ?? 0);
            $active = (int) ($row?->active ?? 0);
            $held = (int) ($row?->held ?? 0);

            $levels[$id] = [
                'reserve' => $reserve,
                'active' => $active,
                'held' => $held,
                'available' => $active - $held,
                'total' => $reserve + $active,
            ];
        }

        return $levels;
    }

    /**
     * Berapa porsi tiap produk yang masih bisa dibuat dari stok Active yang tersedia.
     * null = produk tanpa resep (stoknya tidak dilacak).
     *
     * @param  array<int, int>  $productIds
     * @return array<int, int|null>
     */
    public function productCapacity(array $productIds): array
    {
        $components = RecipeComponent::query()
            ->join('recipe_versions', 'recipe_versions.id', '=', 'recipe_components.recipe_version_id')
            ->where('recipe_versions.is_current', true)
            ->whereIn('recipe_versions.product_id', $productIds)
            ->get([
                'recipe_versions.product_id',
                'recipe_components.inventory_item_id',
                'recipe_components.quantity',
            ]);

        $levels = $this->levels($components->pluck('inventory_item_id')->unique()->values()->all());

        $capacity = array_fill_keys($productIds, null);

        foreach ($components->groupBy('product_id') as $productId => $rows) {
            $capacity[$productId] = $rows
                ->map(function ($row) use ($levels) {
                    $available = max(0, $levels[$row->inventory_item_id]['available']);

                    return intdiv($available, max(1, (int) $row->quantity));
                })
                ->min();
        }

        return $capacity;
    }

    /**
     * Reservasi stok FIFO untuk seluruh baris order. Dipanggil DI DALAM transaction checkout.
     * Mengisi hpp_snapshot dan recipe_version_id tiap baris.
     * Stok kurang -> ValidationException (seluruh order batal).
     *
     * @param  Collection<int, OrderItem>  $orderItems
     * @param  array<int, array<int, int>>  $modifierIds  id topping per baris (index sama dengan $orderItems)
     */
    public function reserveForOrder(Order $order, Collection $orderItems, array $modifierIds): void
    {
        $orderItems = $orderItems->values();
        $plans = [];

        foreach ($orderItems as $i => $orderItem) {
            $plans[$i] = $this->requirements(
                (int) $orderItem->product_id,
                $modifierIds[$i] ?? [],
                (int) $orderItem->quantity,
            );
        }

        // Kunci semua batch terkait dalam urutan tetap (mencegah deadlock antar order)
        $itemIds = collect($plans)
            ->flatMap(fn ($plan) => array_keys($plan))
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($itemIds) {
            InventoryBatch::whereIn('inventory_item_id', $itemIds)
                ->orderBy('inventory_item_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }

        foreach ($orderItems as $i => $orderItem) {
            $cost = 0;

            foreach ($plans[$i] as $itemId => $quantity) {
                $cost += $this->allocate($order, $orderItem, (int) $itemId, $quantity);
            }

            $orderItem->update([
                'hpp_snapshot' => $cost,
                'recipe_version_id' => RecipeVersion::where('product_id', $orderItem->product_id)
                    ->where('is_current', true)
                    ->value('id'),
            ]);
        }
    }

    /** Pembayaran lunas: reservasi aktif berubah jadi pengurangan permanen. Aman dipanggil berulang. */
    public function consumeOrder(Order $order, ?User $actor = null): void
    {
        [$reservations, $batches] = $this->lockedReservations($order);

        foreach ($reservations as $reservation) {
            $batch = $batches[$reservation->batch_id];

            $batch->update([
                'active_qty' => $batch->active_qty - $reservation->quantity,
                'held_qty' => $batch->held_qty - $reservation->quantity,
            ]);

            $reservation->update(['status' => 'consumed']);

            StockMovement::create([
                'inventory_item_id' => $reservation->inventory_item_id,
                'batch_id' => $reservation->batch_id,
                'type' => 'consume',
                'from_location' => 'ACTIVE',
                'quantity' => $reservation->quantity,
                'value' => $reservation->cost,
                'source_type' => 'order_item',
                'source_id' => $reservation->order_item_id,
                'user_id' => $actor?->id,
            ]);
        }
    }

    /** Order batal / gagal bayar: lepas reservasi, stok kembali tersedia. Aman dipanggil berulang. */
    public function releaseOrder(Order $order): void
    {
        [$reservations, $batches] = $this->lockedReservations($order);

        foreach ($reservations as $reservation) {
            $batch = $batches[$reservation->batch_id];

            $batch->update(['held_qty' => $batch->held_qty - $reservation->quantity]);
            $reservation->update(['status' => 'released']);
        }
    }

        /**
     * Pembatalan yang disetujui Owner: bahan yang sudah terpakai dikembalikan ke ACTIVE
     * (koreksi lewat movement baru, riwayat konsumsi asli tidak dihapus). Aman dipanggil berulang.
     */
    public function restoreOrder(Order $order, ?User $actor = null): void
    {
        $reservations = StockReservation::where('order_id', $order->id)
            ->where('status', 'consumed')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($reservations->isEmpty()) {
            return;
        }

        $batches = InventoryBatch::whereIn('id', $reservations->pluck('batch_id')->unique())
            ->orderBy('inventory_item_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($reservations as $reservation) {
            $batch = $batches[$reservation->batch_id];

            $batch->update(['active_qty' => $batch->active_qty + $reservation->quantity]);
            $reservation->update(['status' => 'reversed']);

            StockMovement::create([
                'inventory_item_id' => $reservation->inventory_item_id,
                'batch_id' => $reservation->batch_id,
                'type' => 'adjustment',
                'to_location' => 'ACTIVE',
                'quantity' => $reservation->quantity,
                'value' => $reservation->cost,
                'source_type' => 'order_item',
                'source_id' => $reservation->order_item_id,
                'user_id' => $actor?->id,
                'note' => 'Pembatalan order '.$order->order_number,
            ]);
        }
    }

    /** Nilai Rupiah untuk sebagian batch (dibulatkan ke terdekat). */
    public function valueOf(InventoryBatch $batch, int $quantity): int
    {
        if ($batch->accepted_qty === 0) {
            return 0;
        }

        $half = intdiv($batch->accepted_qty, 2);

        return intdiv($batch->cost_total * $quantity + $half, $batch->accepted_qty);
    }

    /**
     * Kebutuhan bahan satu baris order: resep produk (versi aktif) + bahan topping.
     *
     * @return array<int, int> [inventory_item_id => jumlah]
     */
    private function requirements(int $productId, array $modifierIds, int $quantity): array
    {
        $needs = [];

        $version = RecipeVersion::where('product_id', $productId)
            ->where('is_current', true)
            ->with('components')
            ->first();

        foreach ($version?->components ?? [] as $component) {
            $needs[$component->inventory_item_id] =
                ($needs[$component->inventory_item_id] ?? 0) + $component->quantity * $quantity;
        }

        if ($modifierIds) {
            foreach (ModifierComponent::whereIn('modifier_id', $modifierIds)->get() as $component) {
                $needs[$component->inventory_item_id] =
                    ($needs[$component->inventory_item_id] ?? 0) + $component->quantity * $quantity;
            }
        }

        ksort($needs);

        return $needs;
    }

    /** Ambil stok Active dari batch tertua dulu; kembalikan total HPP bagian ini. */
    private function allocate(Order $order, OrderItem $orderItem, int $itemId, int $quantity): int
    {
        $batches = InventoryBatch::where('inventory_item_id', $itemId)
            ->where('status', 'usable')
            ->whereColumn('active_qty', '>', 'held_qty')
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $left = $quantity;
        $cost = 0;

        foreach ($batches as $batch) {
            if ($left === 0) {
                break;
            }

            $take = min($left, $batch->active_qty - $batch->held_qty);

            $batch->update(['held_qty' => $batch->held_qty + $take]);

            $reservationCost = $this->valueOf($batch, $take);

            StockReservation::create([
                'order_id' => $order->id,
                'order_item_id' => $orderItem->id,
                'inventory_item_id' => $itemId,
                'batch_id' => $batch->id,
                'quantity' => $take,
                'cost' => $reservationCost,
                'status' => 'active',
            ]);

            $cost += $reservationCost;
            $left -= $take;
        }

        if ($left > 0) {
            $name = InventoryItem::whereKey($itemId)->value('name');

            $reserve = (int) InventoryBatch::where('inventory_item_id', $itemId)
                ->where('status', 'usable')
                ->sum('reserve_qty');

            $hint = $reserve > 0 ? ' Stok di Reserve masih ada, transfer ke Active dulu.' : '';

            throw ValidationException::withMessages([
                'items' => "Stok {$name} tidak cukup untuk {$orderItem->product_name}.{$hint}",
            ]);
        }

        return $cost;
    }

    /** @return array{0: Collection, 1: Collection} [reservasi aktif, batch terkunci (keyBy id)] */
    private function lockedReservations(Order $order): array
    {
        $reservations = StockReservation::where('order_id', $order->id)
            ->where('status', 'active')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($reservations->isEmpty()) {
            return [$reservations, collect()];
        }

        $batches = InventoryBatch::whereIn('id', $reservations->pluck('batch_id')->unique())
            ->orderBy('inventory_item_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        return [$reservations, $batches];
    }
}