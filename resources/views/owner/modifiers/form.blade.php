@extends('layouts.owner')

@section('title', $modifier->exists ? 'Edit Topping' : 'Topping Baru')

@section('page')
<form method="POST"
      action="{{ $modifier->exists ? route('owner.modifiers.update', $modifier) : route('owner.modifiers.store') }}"
      class="max-w-lg space-y-4 rounded-2xl bg-white p-6 ring-1 ring-slate-200">
    @csrf
    @if ($modifier->exists)
        @method('PUT')
    @endif

    <x-input label="Nama topping" name="name" :value="$modifier->name" required />
    <x-input label="Harga tambahan (Rp)" name="price_delta" type="number" :value="$modifier->price_delta" required
             hint="Angka saja, tanpa titik. Isi 0 kalau gratis." />

    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $modifier->is_active))
               class="rounded border-slate-300">
        Aktif (bisa dipilih di POS)
    </label>

    <div class="flex gap-2 pt-2">
        <button type="submit" class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">Simpan</button>
        <a href="{{ route('owner.modifiers.index') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-medium hover:bg-slate-50">Batal</a>
    </div>
</form>
@endsection