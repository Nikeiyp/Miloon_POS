@extends('layouts.owner')

@section('title', 'Inventory')

@section('actions')
    <a href="{{ route('owner.inventory.create') }}"
       class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">+ Bahan</a>
@endsection

@section('page')
@php
    $categoryLabels = [
        'raw_material' => 'Bahan baku',
        'packaging' => 'Kemasan',
        'finished_good' => 'Barang jadi',
    ];
    $num = fn ($n) => number_format($n, 0, ',', '.');
@endphp

<p class="mb-3 text-xs text-slate-500">
    Reserve = gudang, Active = area kerja. Penerimaan barang dan transfer dilakukan Admin dari halaman Inventory di POS.
</p>

<div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-slate-200">
    <table class="w-full text-left text-sm">
        <thead class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-400">
            <tr>
                <th class="px-4 py-3">Bahan</th>
                <th class="px-4 py-3">Kategori</th>
                <th class="px-4 py-3 text-right">Reserve</th>
                <th class="px-4 py-3 text-right">Active</th>
                <th class="px-4 py-3 text-right">Total</th>
                <th class="px-4 py-3 text-right">Min</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($items as $item)
                @php
                    $lv = $levels[$item->id];

                    if (! $item->is_active) {
                        $badge = ['Nonaktif', 'bg-slate-100 text-slate-500'];
                    } elseif ($lv['total'] === 0) {
                        $badge = ['Habis', 'bg-red-50 text-red-600'];
                    } elseif ($lv['active'] === 0) {
                        $badge = ['Perlu transfer', 'bg-amber-50 text-amber-600'];
                    } elseif ($lv['total'] <= $item->min_stock) {
                        $badge = ['Menipis', 'bg-amber-50 text-amber-600'];
                    } else {
                        $badge = ['Aman', 'bg-emerald-50 text-emerald-600'];
                    }
                @endphp
                <tr>
                    <td class="px-4 py-3 font-medium">{{ $item->name }}</td>
                    <td class="px-4 py-3 text-slate-500">{{ $categoryLabels[$item->category] ?? $item->category }}</td>
                    <td class="px-4 py-3 text-right">{{ $num($lv['reserve']) }} {{ $item->base_unit }}</td>
                    <td class="px-4 py-3 text-right">{{ $num($lv['active']) }} {{ $item->base_unit }}</td>
                    <td class="px-4 py-3 text-right font-semibold">{{ $num($lv['total']) }} {{ $item->base_unit }}</td>
                    <td class="px-4 py-3 text-right text-slate-500">{{ $num($item->min_stock) }}</td>
                    <td class="px-4 py-3">
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $badge[1] }}">{{ $badge[0] }}</span>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">
                        <a href="{{ route('owner.inventory.edit', $item) }}" class="font-medium text-brand-500">Edit</a>
                        <form method="POST" action="{{ route('owner.inventory.destroy', $item) }}"
                              class="ml-3 inline" onsubmit="return confirm('Hapus bahan ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="font-medium text-red-500">Hapus</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-10 text-center text-slate-400">Belum ada bahan.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection