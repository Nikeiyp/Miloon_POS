@extends('layouts.owner')

@section('title', $item->exists ? 'Edit Bahan' : 'Bahan Baru')

@section('page')
<form method="POST"
      action="{{ $item->exists ? route('owner.inventory.update', $item) : route('owner.inventory.store') }}"
      class="max-w-lg space-y-4 rounded-2xl bg-white p-6 ring-1 ring-slate-200">
    @csrf
    @if ($item->exists)
        @method('PUT')
    @endif

    <x-input label="Nama bahan" name="name" :value="$item->name" required />

    <div class="grid grid-cols-2 gap-4">
        <div>
            <label for="category" class="mb-1 block text-sm font-medium">Kategori</label>
            <select id="category" name="category"
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-brand-500">
                @foreach (['raw_material' => 'Bahan baku', 'packaging' => 'Kemasan', 'finished_good' => 'Barang jadi'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('category', $item->category) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('category')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="base_unit" class="mb-1 block text-sm font-medium">Satuan dasar</label>
            <select id="base_unit" name="base_unit"
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-brand-500">
                @foreach (['pcs' => 'pcs', 'g' => 'gram (g)', 'ml' => 'mililiter (ml)'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('base_unit', $item->base_unit) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('base_unit')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <x-input label="Stok minimum" name="min_stock" type="number" min="0" :value="$item->min_stock" required
             hint="Dalam satuan dasar. Di bawah angka ini bahan ditandai Menipis." />

    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $item->is_active))
               class="rounded border-slate-300">
        Aktif
    </label>

    <div class="flex gap-2 pt-2">
        <button type="submit" class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">Simpan</button>
        <a href="{{ route('owner.inventory.index') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-medium hover:bg-slate-50">Batal</a>
    </div>
</form>
@endsection