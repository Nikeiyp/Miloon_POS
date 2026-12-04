@extends('layouts.app')

@section('title', 'Inventory — MILOON')

@section('content')
@php
    $num = fn ($n) => number_format($n, 0, ',', '.');
    $typeLabels = [
        'receipt' => 'Terima barang',
        'transfer' => 'Transfer',
        'consume' => 'Terpakai',
        'adjustment' => 'Penyesuaian',
    ];
@endphp

<x-topbar />

<main class="mx-auto max-w-6xl space-y-6 p-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold tracking-tight">Inventory</h1>
        <a href="{{ route('pos.index') }}"
           class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-medium hover:bg-slate-50">
            ← Kembali ke POS
        </a>
    </div>

    @if (session('status'))
        <div class="rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    {{-- terima barang --}}
    <form method="POST" action="{{ route('pos.inventory.receive') }}"
          class="grid gap-3 rounded-2xl bg-white p-5 ring-1 ring-slate-200 sm:grid-cols-4">
        @csrf
        <div class="sm:col-span-2">
            <label for="recv_item" class="mb-1 block text-xs font-medium text-slate-500">Bahan</label>
            <select id="recv_item" name="inventory_item_id" required
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                <option value="">Pilih bahan</option>
                @foreach ($items as $item)
                    <option value="{{ $item->id }}" @selected(old('inventory_item_id') == $item->id)>
                        {{ $item->name }} ({{ $item->base_unit }})
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="recv_qty" class="mb-1 block text-xs font-medium text-slate-500">Jumlah diterima</label>
            <input id="recv_qty" name="quantity" type="number" min="1" required value="{{ old('quantity') }}"
                   class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
        </div>
        <div>
            <label for="recv_cost" class="mb-1 block text-xs font-medium text-slate-500">Total harga (Rp)</label>
            <input id="recv_cost" name="total_cost" type="number" min="0" required value="{{ old('total_cost') }}"
                   class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-4">
            <button type="submit"
                    class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">
                Terima ke Reserve
            </button>
        </div>
    </form>

    {{-- posisi stok --}}
    <div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-slate-200">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-400">
                <tr>
                    <th class="px-4 py-3">Bahan</th>
                    <th class="px-4 py-3 text-right">Reserve</th>
                    <th class="px-4 py-3 text-right">Active</th>
                    <th class="px-4 py-3 text-right">Ditahan order</th>
                    <th class="px-4 py-3 text-right">Tersedia</th>
                    <th class="px-4 py-3">Transfer Reserve → Active</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($items as $item)
                    @php
                        $lv = $levels[$item->id];
                        $locked = $lv['active'] > 0;
                        $empty = $lv['reserve'] === 0;
                    @endphp
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium">{{ $item->name }}</p>
                            @if ($lv['active'] === 0 && $lv['reserve'] > 0)
                                <p class="text-xs font-medium text-amber-600">Active habis, segera transfer dari Reserve</p>
                            @elseif ($lv['total'] === 0)
                                <p class="text-xs font-medium text-red-500">Habis</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">{{ $num($lv['reserve']) }} {{ $item->base_unit }}</td>
                        <td class="px-4 py-3 text-right">{{ $num($lv['active']) }} {{ $item->base_unit }}</td>
                        <td class="px-4 py-3 text-right text-slate-500">{{ $num($lv['held']) }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $num($lv['available']) }} {{ $item->base_unit }}</td>
                        <td class="px-4 py-3">
                            @if ($empty)
                                <span class="text-xs text-slate-400">Reserve kosong</span>
                            @elseif ($locked)
                                <span class="text-xs text-slate-400">Terkunci, Active masih ada</span>
                            @else
                                <form method="POST" action="{{ route('pos.inventory.transfer') }}" class="flex items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="inventory_item_id" value="{{ $item->id }}">
                                    <input type="number" name="quantity" min="1" max="{{ $lv['reserve'] }}"
                                           value="{{ $lv['reserve'] }}" required
                                           class="w-28 rounded-lg border border-slate-200 px-2 py-1.5 text-sm">
                                    <button type="submit"
                                            class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50">
                                        Transfer
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-slate-400">Belum ada bahan. Owner perlu menambahkannya dulu.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- ledger --}}
    <div>
        <h2 class="mb-2 text-sm font-bold">Pergerakan stok terakhir</h2>
        <div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-slate-200">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-100 uppercase tracking-wide text-slate-400">
                    <tr>
                        <th class="px-4 py-2">Waktu</th>
                        <th class="px-4 py-2">Bahan</th>
                        <th class="px-4 py-2">Tipe</th>
                        <th class="px-4 py-2 text-right">Jumlah</th>
                        <th class="px-4 py-2">Lokasi</th>
                        <th class="px-4 py-2">Oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($movements as $m)
                        <tr>
                            <td class="px-4 py-2 text-slate-500">{{ $m->created_at->format('d M, H:i') }}</td>
                            <td class="px-4 py-2 font-medium">{{ $m->item->name }}</td>
                            <td class="px-4 py-2">{{ $typeLabels[$m->type] ?? $m->type }}</td>
                            <td class="px-4 py-2 text-right">{{ $num($m->quantity) }} {{ $m->item->base_unit }}</td>
                            <td class="px-4 py-2 text-slate-500">{{ $m->from_location ?? '—' }} → {{ $m->to_location ?? '—' }}</td>
                            <td class="px-4 py-2 text-slate-500">{{ $m->user?->name ?? 'Sistem' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Belum ada pergerakan stok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</main>
@endsection