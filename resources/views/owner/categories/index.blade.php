@extends('layouts.owner')

@section('title', 'Kategori')

@section('actions')
    <a href="{{ route('owner.categories.create') }}"
       class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">+ Kategori</a>
@endsection

@section('page')
<div class="overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200">
    <table class="w-full text-left text-sm">
        <thead class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-400">
            <tr>
                <th class="px-4 py-3">Nama</th>
                <th class="px-4 py-3">Urutan</th>
                <th class="px-4 py-3">Produk</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($categories as $category)
                <tr>
                    <td class="px-4 py-3 font-medium">{{ $category->name }}</td>
                    <td class="px-4 py-3 text-slate-500">{{ $category->sort_order }}</td>
                    <td class="px-4 py-3 text-slate-500">{{ $category->products_count }}</td>
                    <td class="px-4 py-3">
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $category->is_active ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-500' }}">
                            {{ $category->is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('owner.categories.edit', $category) }}" class="font-medium text-brand-500">Edit</a>
                        <form method="POST" action="{{ route('owner.categories.destroy', $category) }}"
                              class="ml-3 inline" onsubmit="return confirm('Hapus kategori ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="font-medium text-red-500">Hapus</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-10 text-center text-slate-400">Belum ada kategori.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection