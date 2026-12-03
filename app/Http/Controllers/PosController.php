<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\HoldOrder;
use App\Models\Product;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(): View
    {
        $categories = Category::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        // Produk INACTIVE disembunyikan, UNAVAILABLE tampil sebagai "Sold out"
        $products = Product::with(['category', 'modifiers'])
            ->whereIn('status', ['active', 'unavailable'])
            ->whereIn('category_id', $categories->pluck('id'))
            ->orderBy('id')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'description' => $p->description,
                'price' => $p->base_price,
                'category_id' => $p->category_id,
                'category' => $p->category->name,
                'available' => $p->status === 'active',
                'modifiers' => $p->modifiers
                    ->where('is_active', true)
                    ->map(fn ($m) => [
                        'id' => $m->id,
                        'name' => $m->name,
                        'price_delta' => $m->price_delta,
                    ])
                    ->values(),
            ])
            ->values();

        return view('pos.index', [
            'payload' => [
                'user' => ['name' => auth()->user()->name],
                'checkoutUrl' => route('pos.checkout'),
                'holdsUrl' => route('pos.holds.index'),
                'holdCount' => HoldOrder::active()->count(),
                'categories' => $categories,
                'products' => $products,
            ],
        ]);
    }
}