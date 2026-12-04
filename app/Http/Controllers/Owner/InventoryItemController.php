<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\ModifierComponent;
use App\Models\RecipeComponent;
use App\Services\StockService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryItemController extends Controller
{
    public function index(StockService $stock): View
    {
        $items = InventoryItem::orderBy('name')->get();

        return view('owner.inventory.index', [
            'items' => $items,
            'levels' => $stock->levels($items->pluck('id')->all()),
        ]);
    }

    public function create(): View
    {
        return view('owner.inventory.form', [
            'item' => new InventoryItem([
                'category' => 'raw_material',
                'base_unit' => 'pcs',
                'min_stock' => 0,
                'is_active' => true,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $item = InventoryItem::create($this->validated($request));

        Audit::record('inventory_item.created', $item, null, $item->toArray());

        return redirect()->route('owner.inventory.index')->with('status', 'Bahan ditambahkan.');
    }

    public function edit(InventoryItem $item): View
    {
        return view('owner.inventory.form', compact('item'));
    }

    public function update(Request $request, InventoryItem $item): RedirectResponse
    {
        $data = $this->validated($request, $item);

        if ($item->batches()->exists() && $data['base_unit'] !== $item->base_unit) {
            throw ValidationException::withMessages([
                'base_unit' => 'Satuan tidak bisa diubah karena bahan ini sudah punya batch stok.',
            ]);
        }

        $before = $item->toArray();
        $item->update($data);

        Audit::record('inventory_item.updated', $item, $before, $item->fresh()->toArray());

        return redirect()->route('owner.inventory.index')->with('status', 'Bahan diperbarui.');
    }

    public function destroy(InventoryItem $item): RedirectResponse
    {
        $inUse = $item->batches()->exists()
            || RecipeComponent::where('inventory_item_id', $item->id)->exists()
            || ModifierComponent::where('inventory_item_id', $item->id)->exists();

        if ($inUse) {
            return back()->withErrors([
                'delete' => 'Bahan ini sudah punya stok atau dipakai di resep. Nonaktifkan saja.',
            ]);
        }

        Audit::record('inventory_item.deleted', $item, $item->toArray());
        $item->delete();

        return redirect()->route('owner.inventory.index')->with('status', 'Bahan dihapus.');
    }

    private function validated(Request $request, ?InventoryItem $item = null): array
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:150',
                Rule::unique('inventory_items', 'name')->ignore($item?->id),
            ],
            'category' => ['required', Rule::in(['raw_material', 'packaging', 'finished_good'])],
            'base_unit' => ['required', Rule::in(['pcs', 'g', 'ml'])],
            'min_stock' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}