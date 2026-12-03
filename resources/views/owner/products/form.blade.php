@extends('layouts.owner')

@section('title', $product->exists ? 'Edit Produk' : 'Produk Baru')

@section('page')
<form method="POST"
      action="{{ $product->exists ? route('owner.products.update', $product) : route('owner.products.store') }}"
      class="max-w-2xl space-y-5 rounded-2xl bg-white p-6 ring-1 ring-slate-200">
    @csrf
    @if ($product->exists)
        @method('PUT')
    @endif

    <x-input label="Nama produk" name="name" :value="$product->name" required />

    <div class="grid grid-cols-2 gap-4">
        <div>
            <label for="category_id" class="mb-1 block text-sm font-medium">Kategori</label>
            <select id="category_id" name="category_id" required
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-brand-500">
                <option value="">Pilih kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
            @error('category_id')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="status" class="mb-1 block text-sm font-medium">Status</label>
            <select id="status" name="status" required
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-brand-500">
                @foreach (['active' => 'Aktif', 'inactive' => 'Nonaktif (disembunyikan)', 'unavailable' => 'Tidak tersedia (Sold out)'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('status', $product->status) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('status')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <x-input label="Deskripsi" name="description" :value="$product->description" />

    <div class="grid grid-cols-2 gap-4">
        <x-input label="Harga (Rp)" name="base_price" type="number" min="0" :value="$product->base_price" required
                 hint="Angka saja, tanpa titik. Contoh: 10000" />
        <x-input label="SKU (opsional)" name="sku" :value="$product->sku" />
    </div>

    <div>
        <p class="mb-2 text-sm font-medium">Topping yang tersedia</p>
        <div class="grid grid-cols-2 gap-2">
            @forelse ($modifiers as $modifier)
                <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                    <input type="checkbox" name="modifier_ids[]" value="{{ $modifier->id }}"
                           @checked(in_array($modifier->id, old('modifier_ids', $selected)))
                           class="rounded border-slate-300">
                    {{ $modifier->name }}
                    <span class="ml-auto text-xs text-slate-400">
                        {{ $modifier->price_delta ? '+'.number_format($modifier->price_delta, 0, ',', '.') : 'Free' }}
                    </span>
                </label>
            @empty
                <p class="text-xs text-slate-400">Belum ada topping. Tambahkan dulu di menu Topping.</p>
            @endforelse
        </div>
    </div>

    <div class="flex gap-2 pt-2">
        <button type="submit" class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">Simpan</button>
        <a href="{{ route('owner.products.index') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-medium hover:bg-slate-50">Batal</a>
    </div>
</form>
@endsection