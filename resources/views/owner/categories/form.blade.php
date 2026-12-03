@extends('layouts.owner')

@section('title', $category->exists ? 'Edit Kategori' : 'Kategori Baru')

@section('page')
<form method="POST"
      action="{{ $category->exists ? route('owner.categories.update', $category) : route('owner.categories.store') }}"
      class="max-w-lg space-y-4 rounded-2xl bg-white p-6 ring-1 ring-slate-200">
    @csrf
    @if ($category->exists)
        @method('PUT')
    @endif

    <x-input label="Nama kategori" name="name" :value="$category->name" required />
    <x-input label="Urutan tampil" name="sort_order" type="number" min="0" :value="$category->sort_order" />

    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category->is_active))
               class="rounded border-slate-300">
        Aktif (tampil di POS)
    </label>

    <div class="flex gap-2 pt-2">
        <button type="submit" class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">Simpan</button>
        <a href="{{ route('owner.categories.index') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-medium hover:bg-slate-50">Batal</a>
    </div>
</form>
@endsection