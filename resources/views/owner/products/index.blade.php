@extends('layouts.owner')

@section('title', 'Produk')

@section('actions')
    <a href="{{ route('owner.products.create') }}"
       class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">+ Produk</a>

@endsection

@section('page')
@php
    $badges = [
        'active' => ['Aktif', 'bg-emerald-50 text-emerald-600'],
        'inactive' => ['Nonaktif', 'bg-slate-100 text-slate-500'],
        'unavailable' => ['Tidak tersedia', 'bg-amber-50 text-amber-600'],
    ];
@endphp
<div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-slate-200">
    <table class="w-full text-left text-sm">
        <thead class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-400">
            <tr>
                <th class="px-4 py-3">Produk</th>
                <th class="px-4 py-3">Kategori</th>
                <th class="px-4 py-3">Harga</th>
                <th class="px-4 py-3">Topping</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($products as $product)
                @php [$badgeLabel, $badgeClass] = $badges[$product->status]; @endphp
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-medium">{{ $product->name }}</p>
                        <p class="text-xs text-slate-400">{{ $product->description }}</p>
                    </td>
                    <td class="px-4 py-3 text-slate-500">{{ $product->category->name }}</td>
                    <td class="px-4 py-3 font-medium">Rp{{ number_format($product->base_price, 0, ',', '.') }}</td>
                    <td class="px-4 py-3 text-slate-500">{{ $product->modifiers_count }}</td>
                    <td class="px-4 py-3">
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $badgeClass }}">{{ $badgeLabel }}</span>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">
                        <a href="{{ route('owner.products.edit', $product) }}" class="font-medium text-brand-500">Edit</a>
                        <a href="{{ route('owner.products.recipe', $product) }}" class="ml-3 font-medium text-slate-500 hover:text-brand-600">Resep</a>
                        <form method="POST" action="{{ route('owner.products.destroy', $product) }}"
                              class="ml-3 inline" onsubmit="return confirm('Hapus produk ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="font-medium text-red-500">Hapus</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-10 text-center text-slate-400">Belum ada produk.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection