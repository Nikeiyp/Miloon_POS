<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Modifier;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ModifierController extends Controller
{
    public function index(): View
    {
        return view('owner.modifiers.index', [
            'modifiers' => Modifier::withCount('products')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('owner.modifiers.form', [
            'modifier' => new Modifier(['is_active' => true, 'price_delta' => 0]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $modifier = Modifier::create($this->validated($request));

        Audit::record('modifier.created', $modifier, null, $modifier->toArray());

        return redirect()->route('owner.modifiers.index')->with('status', 'Topping ditambahkan.');
    }

    public function edit(Modifier $modifier): View
    {
        return view('owner.modifiers.form', compact('modifier'));
    }

    public function update(Request $request, Modifier $modifier): RedirectResponse
    {
        $before = $modifier->toArray();
        $modifier->update($this->validated($request));

        Audit::record('modifier.updated', $modifier, $before, $modifier->fresh()->toArray());

        return redirect()->route('owner.modifiers.index')->with('status', 'Topping diperbarui.');
    }

    public function destroy(Modifier $modifier): RedirectResponse
    {
        Audit::record('modifier.deleted', $modifier, $modifier->toArray());
        $modifier->delete();   // order lama aman: topping disimpan sebagai snapshot di order_items

        return redirect()->route('owner.modifiers.index')->with('status', 'Topping dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'price_delta' => ['required', 'integer', 'min:-1000000', 'max:1000000'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}