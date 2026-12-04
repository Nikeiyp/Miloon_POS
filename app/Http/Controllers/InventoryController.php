<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(StockService $stock): View
    {
        $items = InventoryItem::where('is_active', true)->orderBy('name')->get();

        return view('pos.inventory.index', [
            'items' => $items,
            'levels' => $stock->levels($items->pluck('id')->all()),
            'movements' => StockMovement::with(['item:id,name,base_unit', 'user:id,name'])
                ->latest('id')
                ->limit(30)
                ->get(),
        ]);
    }

    public function receive(Request $request, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'inventory_item_id' => ['required', 'exists:inventory_items,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
            'total_cost' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);

        $item = InventoryItem::findOrFail($data['inventory_item_id']);
        $batch = $stock->receive($request->user(), $item, (int) $data['quantity'], (int) $data['total_cost']);

        return back()->with('status', "Batch {$batch->batch_code} ({$item->name}) diterima di Reserve.");
    }

    public function transfer(Request $request, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'inventory_item_id' => ['required', 'exists:inventory_items,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
        ]);

        $item = InventoryItem::findOrFail($data['inventory_item_id']);
        $stock->transfer($request->user(), $item, (int) $data['quantity']);

        return back()->with('status', "{$item->name}: stok dipindah dari Reserve ke Active.");
    }
}