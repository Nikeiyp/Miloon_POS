@extends('layouts.owner')

@section('title', $heading)

@section('page')
<form method="POST" action="{{ $action }}"
      x-data="{
          rows: @js(old('components', $rows)),
          items: @js($items),
          unit(id) {
              const found = this.items.find((i) => i.id == id);
              return found ? found.base_unit : '';
          },
      }"
      class="max-w-2xl space-y-5 rounded-2xl bg-white p-6 ring-1 ring-slate-200">
    @csrf
    @method('PUT')

    <div>
        <p class="text-sm text-slate-500">{{ $hint }}</p>
        <p class="mt-1 text-xs font-semibold text-brand-600">{{ $versionLabel }}</p>
    </div>

    @if ($errors->any())
        <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <p x-show="rows.length === 0" class="rounded-lg bg-slate-50 px-3 py-4 text-center text-sm text-slate-400">
        Belum ada bahan. Klik "+ Tambah bahan".
    </p>

    <template x-for="(row, i) in rows" :key="i">
        <div class="flex items-end gap-2">
            <div class="flex-1">
                <label class="mb-1 block text-xs font-medium text-slate-500">Bahan</label>
                <select :name="`components[${i}][inventory_item_id]`" x-model="row.inventory_item_id"
                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-brand-500">
                    <option value="">Pilih bahan</option>
                    @foreach ($items as $item)
                        <option value="{{ $item->id }}">{{ $item->name }} ({{ $item->base_unit }})</option>
                    @endforeach
                </select>
            </div>
            <div class="w-28">
                <label class="mb-1 block text-xs font-medium text-slate-500">Jumlah</label>
                <input type="number" min="1" :name="`components[${i}][quantity]`" x-model="row.quantity"
                       class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-brand-500">
            </div>
            <span class="w-8 pb-2 text-xs text-slate-400" x-text="unit(row.inventory_item_id)"></span>
            <button type="button" @click="rows.splice(i, 1)" class="pb-2 text-sm text-red-400">✕</button>
        </div>
    </template>

    <button type="button" @click="rows.push({ inventory_item_id: '', quantity: '' })"
            class="text-sm font-medium text-brand-500">+ Tambah bahan</button>

    <div class="flex gap-2 border-t border-slate-100 pt-4">
        <button type="submit" class="rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">Simpan</button>
        <a href="{{ $backUrl }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-medium hover:bg-slate-50">Batal</a>
    </div>
</form>
@endsection