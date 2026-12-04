@extends('layouts.owner')

@section('title', 'Topping')

@section('actions')
    <a href="{{ route('owner.modifiers.create') }}"
       class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">+ Topping</a>
    
@endsection

@section('page')
<div class="overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200">
    <table class="w-full text-left text-sm">
        <thead class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-400">
            <tr>
                <th class="px-4 py-3">Nama</th>
                <th class="px-4 py-3">Harga tambahan</th>
                <th class="px-4 py-3">Dipakai di</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($modifiers as $modifier)
                <tr>
                    <td class="px-4 py-3 font-medium">{{ $modifier->name }}</td>
                    <td class="px-4 py-3">
                        {{ $modifier->price_delta ? 'Rp'.number_format($modifier->price_delta, 0, ',', '.') : 'Free' }}
                    </td>
                    <td class="px-4 py-3 text-slate-500">{{ $modifier->products_count }} produk</td>
                    <td class="px-4 py-3">
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $modifier->is_active ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-500' }}">
                            {{ $modifier->is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('owner.modifiers.edit', $modifier) }}" class="font-medium text-brand-500">Edit</a>
                        <a href="{{ route('owner.modifiers.recipe', $modifier) }}" class="ml-3 font-medium text-slate-500 hover:text-brand-600">Bahan</a>
                        <form method="POST" action="{{ route('owner.modifiers.destroy', $modifier) }}"
                              class="ml-3 inline" onsubmit="return confirm('Hapus topping ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="font-medium text-red-500">Hapus</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-10 text-center text-slate-400">Belum ada topping.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection