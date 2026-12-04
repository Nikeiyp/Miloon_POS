<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\HoldOrder;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(StockService $stock): View
    {
        $categories = Category::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        // Produk INACTIVE disembunyikan, UNAVAILABLE tampil sebagai "Sold out"
        $models = Product::with(['category', 'modifiers'])
            ->whereIn('status', ['active', 'unavailable'])
            ->whereIn('category_id', $categories->pluck('id'))
            ->orderBy('id')
            ->get();

        $capacity = $stock->productCapacity($models->pluck('id')->all());

        $products = $models
            ->map(function (Product $p) use ($capacity) {
                $left = $capacity[$p->id] ?? null; // null = stok tidak dilacak

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'description' => $p->description,
                    'price' => $p->base_price,
                    'category_id' => $p->category_id,
                    'category' => $p->category->name,
                    'stock_left' => $left,
                    'available' => $p->status === 'active' && ($left === null || $left > 0),
                    'modifiers' => $p->modifiers
                        ->where('is_active', true)
                        ->map(fn ($m) => [
                            'id' => $m->id,
                            'name' => $m->name,
                            'price_delta' => $m->price_delta,
                        ])
                        ->values(),
                ];
            })
            ->values();

        return view('pos.index', [
            'payload' => [
                'user' => ['name' => auth()->user()->name],
                'checkoutUrl' => route('pos.checkout'),
                'holdsUrl' => route('pos.holds.index'),
                'stockUrl' => route('pos.stock'),
                'holdCount' => HoldOrder::active()->count(),
                'categories' => $categories,
                'products' => $products,
            ],
        ]);
    }

    /** Dipanggil berkala oleh POS supaya badge "N left" dan Sold out selalu terbaru. */
    public function stock(StockService $stock): JsonResponse
    {
        $products = Product::whereIn('status', ['active', 'unavailable'])->get(['id', 'status']);
        $capacity = $stock->productCapacity($products->pluck('id')->all());

        return response()->json([
            'products' => $products->map(function (Product $p) use ($capacity) {
                $left = $capacity[$p->id] ?? null;

                return [
                    'id' => $p->id,
                    'stock_left' => $left,
                    'available' => $p->status === 'active' && ($left === null || $left > 0),
                ];
            })->values(),
        ]);
    }
}