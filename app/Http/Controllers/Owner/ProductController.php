<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Modifier;
use App\Models\Product;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(): View
    {
        return view('owner.products.index', [
            'products' => Product::with('category')
                ->withCount('modifiers')
                ->orderBy('category_id')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('owner.products.form', $this->formData(new Product(['status' => 'active'])));
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $modifierIds] = $this->validated($request);

        $product = DB::transaction(function () use ($data, $modifierIds) {
            $product = Product::create($data);
            $product->modifiers()->sync($modifierIds);

            return $product;
        });

        Audit::record('product.created', $product, null, $product->toArray());

        return redirect()->route('owner.products.index')->with('status', 'Produk ditambahkan.');
    }

    public function edit(Product $product): View
    {
        return view('owner.products.form', $this->formData($product));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        [$data, $modifierIds] = $this->validated($request, $product);
        $before = $product->toArray();

        DB::transaction(function () use ($product, $data, $modifierIds) {
            $product->update($data);
            $product->modifiers()->sync($modifierIds);
        });

        Audit::record('product.updated', $product, $before, $product->fresh()->toArray());

        return redirect()->route('owner.products.index')->with('status', 'Produk diperbarui.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $hasHistory = DB::table('order_items')->where('product_id', $product->id)->exists()
            || DB::table('recipe_versions')->where('product_id', $product->id)->exists();

        if ($hasHistory) {
            return back()->withErrors([
                'delete' => 'Produk ini sudah punya riwayat (penjualan/resep). Ubah statusnya jadi Nonaktif saja.',
            ]);
        }

        Audit::record('product.deleted', $product, $product->toArray());
        $product->modifiers()->detach();
        $product->delete();

        return redirect()->route('owner.products.index')->with('status', 'Produk dihapus.');
    }

    private function formData(Product $product): array
    {
        return [
            'product' => $product,
            'categories' => Category::orderBy('sort_order')->get(),
            'modifiers' => Modifier::orderBy('name')->get(),
            'selected' => $product->exists ? $product->modifiers()->pluck('modifiers.id')->all() : [],
        ];
    }

    /** @return array{0: array, 1: array} [data produk, id topping] */
    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:150'],
            'sku' => ['nullable', 'string', 'max:40', Rule::unique('products', 'sku')->ignore($product?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'base_price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'status' => ['required', Rule::in(['active', 'inactive', 'unavailable'])],
            'modifier_ids' => ['nullable', 'array'],
            'modifier_ids.*' => ['integer', 'exists:modifiers,id'],
        ]);

        $modifierIds = $data['modifier_ids'] ?? [];
        unset($data['modifier_ids']);

        return [$data, $modifierIds];
    }
}