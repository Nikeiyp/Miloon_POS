<?php

namespace App\Services;

use App\Models\Product;

/**
 * Mengubah isi hold (product_id + qty + topping) menjadi baris keranjang dengan harga TERKINI.
 * Item yang sudah tidak bisa dijual dibuang dan dilaporkan lewat 'warnings'.
 */
class CartResolver
{
    /** @return array{lines: array<int, array>, warnings: array<int, string>, total: int} */
    public function resolve(array $items): array
    {
        $products = Product::with('modifiers')
            ->whereIn('id', collect($items)->pluck('product_id'))
            ->get()
            ->keyBy('id');

        $lines = [];
        $warnings = [];
        $total = 0;

        foreach ($items as $item) {
            $product = $products->get($item['product_id']);

            if (! $product || $product->status !== 'active') {
                $warnings[] = ($product?->name ?? 'Produk #'.$item['product_id']).' tidak tersedia lagi, dihapus dari order.';

                continue;
            }

            $allowed = $product->modifiers->where('is_active', true)->keyBy('id');
            $wanted = collect($item['modifier_ids'] ?? [])->unique();

            $modifiers = $wanted
                ->map(fn ($id) => $allowed->get($id))
                ->filter()
                ->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'price_delta' => $m->price_delta])
                ->values();

            if ($modifiers->count() !== $wanted->count()) {
                $warnings[] = "Topping untuk {$product->name} disesuaikan karena ada yang sudah tidak tersedia.";
            }

            $unitPrice = max(0, $product->base_price + $modifiers->sum('price_delta'));
            $total += $unitPrice * $item['quantity'];

            $lines[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'price' => $product->base_price,
                'modifiers' => $modifiers->all(),
                'qty' => (int) $item['quantity'],
            ];
        }

        return ['lines' => $lines, 'warnings' => $warnings, 'total' => $total];
    }
}