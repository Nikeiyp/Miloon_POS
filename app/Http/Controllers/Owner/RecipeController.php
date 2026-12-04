<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\Modifier;
use App\Models\ModifierComponent;
use App\Models\Product;
use App\Models\RecipeVersion;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RecipeController extends Controller
{
    public function editProduct(Product $product): View
    {
        $current = $this->currentVersion($product);

        $rows = $current
            ? $current->components
                ->map(fn ($c) => [
                    'inventory_item_id' => $c->inventory_item_id,
                    'quantity' => $c->quantity,
                ])
                ->values()
                ->all()
            : [];

        return view('owner.recipes.edit', [
            'heading' => 'Resep: '.$product->name,
            'hint' => 'Takaran untuk 1 porsi. Perubahan membuat versi resep baru; '
                .'order lama tetap memakai versi lamanya.',
            'versionLabel' => $current
                ? 'Versi aktif: v'.$current->version_no
                : 'Belum ada resep, stok produk ini tidak dilacak.',
            'action' => route('owner.products.recipe.update', $product),
            'backUrl' => route('owner.products.index'),
            'rows' => $rows,
            'items' => $this->items(),
        ]);
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $components = $this->components($request);
        $current = $this->currentVersion($product);

        $existing = $current
            ? $current->components->pluck('quantity', 'inventory_item_id')->map(fn ($q) => (int) $q)->all()
            : [];
        $incoming = collect($components)->pluck('quantity', 'inventory_item_id')->all();

        ksort($existing);
        ksort($incoming);

        if ($existing === $incoming) {
            return redirect()->route('owner.products.index')->with('status', 'Resep tidak berubah.');
        }

        DB::transaction(function () use ($request, $product, $components, $current) {
            $next = (int) RecipeVersion::where('product_id', $product->id)->max('version_no') + 1;

            RecipeVersion::where('product_id', $product->id)->update(['is_current' => false]);

            $version = RecipeVersion::create([
                'product_id' => $product->id,
                'version_no' => $next,
                'is_current' => true,
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);

            $version->components()->createMany($components);

            Audit::record(
                'recipe.updated',
                $product,
                ['version' => $current?->version_no],
                ['version' => $next, 'components' => $components],
            );
        });

        return redirect()->route('owner.products.index')->with('status', 'Resep disimpan sebagai versi baru.');
    }

    public function editModifier(Modifier $modifier): View
    {
        $rows = ModifierComponent::where('modifier_id', $modifier->id)
            ->get(['inventory_item_id', 'quantity'])
            ->all();

        return view('owner.recipes.edit', [
            'heading' => 'Bahan topping: '.$modifier->name,
            'hint' => 'Bahan tambahan yang terpakai setiap kali topping ini dipilih (per 1 porsi).',
            'versionLabel' => count($rows) ? count($rows).' bahan terdaftar' : 'Topping ini tidak memakai bahan khusus.',
            'action' => route('owner.modifiers.recipe.update', $modifier),
            'backUrl' => route('owner.modifiers.index'),
            'rows' => $rows,
            'items' => $this->items(),
        ]);
    }

    public function updateModifier(Request $request, Modifier $modifier): RedirectResponse
    {
        $components = $this->components($request);

        DB::transaction(function () use ($modifier, $components) {
            $before = ModifierComponent::where('modifier_id', $modifier->id)
                ->get(['inventory_item_id', 'quantity'])
                ->toArray();

            ModifierComponent::where('modifier_id', $modifier->id)->delete();

            foreach ($components as $component) {
                ModifierComponent::create(['modifier_id' => $modifier->id] + $component);
            }

            Audit::record('modifier_recipe.updated', $modifier, $before, $components);
        });

        return redirect()->route('owner.modifiers.index')->with('status', 'Bahan topping disimpan.');
    }

    private function currentVersion(Product $product): ?RecipeVersion
    {
        return RecipeVersion::where('product_id', $product->id)
            ->where('is_current', true)
            ->with('components')
            ->first();
    }

    private function items()
    {
        return InventoryItem::where('is_active', true)->orderBy('name')->get(['id', 'name', 'base_unit']);
    }

    /** @return array<int, array{inventory_item_id: int, quantity: int}> */
    private function components(Request $request): array
    {
        // Baris kosong (bahan belum dipilih) dibuang dulu supaya tidak memicu error
        $request->merge([
            'components' => collect($request->input('components', []))
                ->filter(fn ($row) => ! empty($row['inventory_item_id']))
                ->values()
                ->all(),
        ]);

        $data = $request->validate([
            'components' => ['present', 'array', 'max:30'],
            'components.*.inventory_item_id' => ['required', 'integer', 'distinct', 'exists:inventory_items,id'],
            'components.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);

        return collect($data['components'])
            ->map(fn ($c) => [
                'inventory_item_id' => (int) $c['inventory_item_id'],
                'quantity' => (int) $c['quantity'],
            ])
            ->all();
    }
}