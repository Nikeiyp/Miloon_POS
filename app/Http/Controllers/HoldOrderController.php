<?php

namespace App\Http\Controllers;

use App\Models\HoldOrder;
use App\Services\CartResolver;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class HoldOrderController extends Controller
{
    private const MAX_OPEN = 20;
    private const TTL_HOURS = 12;

    public function __construct(private CartResolver $resolver)
    {
    }

    public function index(): JsonResponse
    {
        // Tandai hold yang sudah lewat masa berlakunya
        HoldOrder::where('status', 'open')->where('expires_at', '<=', now())->update(['status' => 'expired']);

        $holds = HoldOrder::active()
            ->with('creator:id,name')
            ->oldest()
            ->get()
            ->map(function (HoldOrder $hold) {
                $resolved = $this->resolver->resolve($hold->cart['items']);
                $customer = $hold->cart['customer'] ?? null;

                return [
                    'id' => $hold->id,
                    'number' => $hold->hold_number,
                    'order_type' => $hold->order_type,
                    'note' => $hold->note,
                    'customer' => $customer ? $customer['name'].' · '.$customer['whatsapp'] : null,
                    'item_count' => collect($resolved['lines'])->sum('qty'),
                    'total' => $resolved['total'],
                    'created_at' => $hold->created_at->toIso8601String(),
                    'created_by' => $hold->creator->name,
                ];
            })
            ->values();

        return response()->json(['holds' => $holds]);
    }

    public function show(HoldOrder $hold): JsonResponse
    {
        abort_unless($hold->isActive(), 409, 'Hold order ini sudah tidak aktif.');

        $resolved = $this->resolver->resolve($hold->cart['items']);

        return response()->json([
            'hold' => [
                'id' => $hold->id,
                'number' => $hold->hold_number,
                'order_type' => $hold->order_type,
                'note' => $hold->note,
                'customer' => $hold->cart['customer'] ?? null,
            ],
            'lines' => $resolved['lines'],
            'warnings' => $resolved['warnings'],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        abort_if(
            HoldOrder::active()->count() >= self::MAX_OPEN,
            422,
            'Terlalu banyak hold order aktif (maks. '.self::MAX_OPEN.'). Selesaikan atau buang salah satu dulu.'
        );

        $hold = DB::transaction(function () use ($data, $request) {
            $hold = HoldOrder::create([
                'hold_number' => 'tmp-'.Str::random(20),
                'created_by' => $request->user()->id,
                'order_type' => $data['order_type'],
                'note' => $data['note'] ?? null,
                'cart' => $this->cartPayload($data),
                'status' => 'open',
                'expires_at' => now()->addHours(self::TTL_HOURS),
            ]);

            $hold->update(['hold_number' => sprintf('HLD-%05d', $hold->id)]);

            return $hold;
        });

        Audit::record('hold.created', $hold, null, ['hold_number' => $hold->hold_number]);

        return response()->json([
            'hold' => ['id' => $hold->id, 'number' => $hold->hold_number],
            'open_count' => HoldOrder::active()->count(),
        ], 201);
    }

    public function update(Request $request, HoldOrder $hold): JsonResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($hold, $data) {
            $locked = HoldOrder::whereKey($hold->id)->lockForUpdate()->firstOrFail();

            abort_unless($locked->isActive(), 409, 'Hold order ini sudah tidak aktif.');

            $locked->update([
                'order_type' => $data['order_type'],
                'note' => $data['note'] ?? null,
                'cart' => $this->cartPayload($data),
                'expires_at' => now()->addHours(self::TTL_HOURS),
            ]);
        });

        return response()->json([
            'hold' => ['id' => $hold->id, 'number' => $hold->hold_number],
            'open_count' => HoldOrder::active()->count(),
        ]);
    }

    public function destroy(HoldOrder $hold): JsonResponse
    {
        DB::transaction(function () use ($hold) {
            $locked = HoldOrder::whereKey($hold->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'open') {
                return; // sudah dibuang / dikonversi: aman dipanggil berulang
            }

            $locked->update(['status' => 'discarded']);

            Audit::record('hold.discarded', $locked, ['status' => 'open'], ['status' => 'discarded']);
        });

        return response()->json(['open_count' => HoldOrder::active()->count()]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'order_type' => ['required', Rule::in(['dine_in', 'takeaway', 'whatsapp_pickup'])],
            'note' => ['nullable', 'string', 'max:255'],
            'customer' => ['nullable', 'array'],
            'customer.name' => ['required_with:customer', 'string', 'max:100'],
            'customer.whatsapp' => ['required_with:customer', 'string', 'max:25'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.modifier_ids' => ['nullable', 'array'],
            'items.*.modifier_ids.*' => ['integer'],
        ]);
    }

    /** Yang disimpan hanya id + qty + topping, TANPA harga. */
    private function cartPayload(array $data): array
    {
        return [
            'items' => collect($data['items'])->map(fn ($item) => [
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) $item['quantity'],
                'modifier_ids' => collect($item['modifier_ids'] ?? [])->map(fn ($id) => (int) $id)->values()->all(),
            ])->all(),
            'customer' => $data['customer'] ?? null,
        ];
    }
}