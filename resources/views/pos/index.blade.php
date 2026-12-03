@extends('layouts.app')

@section('title', 'POS — MILOON')

@section('content')
<div x-data="pos(@js($payload))"
     @keydown.escape.window="picker.open = false"
     class="flex h-screen overflow-hidden">

    {{-- ============ KIRI: katalog ============ --}}
    <section class="flex min-w-0 flex-1 flex-col overflow-y-auto">
        <header class="flex h-16 shrink-0 items-center justify-between border-b border-slate-200 bg-white px-6">
            <div>
                <p class="text-base font-extrabold leading-none tracking-tight text-brand-500">MILOON</p>
                <p class="text-[10px] font-medium uppercase tracking-wider text-slate-400">by Arasha</p>
            </div>

            <div class="flex items-center gap-4" x-data="{ menu: false }">
                <span class="text-sm font-medium tabular-nums" x-text="clock"></span>
                <div class="relative">
                    <button type="button" @click="menu = !menu" @click.outside="menu = false"
                            class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-900 text-sm font-semibold text-white"
                            x-text="user.name.charAt(0).toUpperCase()"></button>
                    <div x-show="menu" x-cloak
                         class="absolute right-0 top-11 z-20 w-44 rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                        <p class="px-3 py-2 text-xs text-slate-500" x-text="user.name + ' · Admin'"></p>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-slate-50">Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <div class="space-y-5 p-6">
            <div class="flex items-end justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight" x-text="greeting"></h1>
                    <p class="text-xs text-slate-500" x-text="dateLabel"></p>
                </div>
                <button type="button" disabled title="Dibangun di Step 7"
                        class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-medium opacity-60">
                    Open orders
                </button>
            </div>

            {{-- search --}}
            <div class="relative">
                <svg class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor"
                     stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" x-model="search" placeholder="Search products"
                       class="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-10 pr-3 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20">
            </div>

            {{-- chip kategori --}}
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="activeCategory = null"
                        :class="activeCategory === null ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 ring-1 ring-slate-200'"
                        class="flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium">
                    All items
                    <span class="rounded-full bg-brand-500 px-1.5 text-[11px] text-white" x-text="products.length"></span>
                </button>

                <template x-for="c in categories" :key="c.id">
                    <button type="button" @click="activeCategory = c.id"
                            :class="activeCategory === c.id ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 ring-1 ring-slate-200'"
                            class="flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium">
                        <span x-text="c.name"></span>
                        <span class="rounded-full bg-slate-100 px-1.5 text-[11px] text-slate-500" x-text="countIn(c.id)"></span>
                    </button>
                </template>
            </div>

            {{-- grid produk --}}
            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                <template x-for="p in filtered" :key="p.id">
                    <button type="button" @click="tap(p)" :disabled="!p.available"
                            :class="p.available ? 'hover:ring-brand-500 active:scale-[0.99]' : 'opacity-50'"
                            class="flex min-h-[132px] flex-col rounded-xl bg-white p-3 text-left shadow-sm ring-1 ring-slate-100 transition">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-sm font-semibold leading-tight" x-text="p.name"></p>
                            <p class="text-sm font-bold" x-text="k(p.price)"></p>
                        </div>
                        <p class="mt-1 line-clamp-2 text-[11px] text-slate-500" x-text="p.description"></p>
                        <p class="text-[10px] text-slate-400" x-text="p.category"></p>

                        <div class="mt-auto flex items-end justify-between pt-3">
                            <span x-show="!p.available"
                                  class="rounded-full bg-slate-700 px-2 py-0.5 text-[10px] font-semibold text-white">Sold out</span>
                            <span x-show="p.available"></span>
                            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-white text-lg leading-none ring-1 ring-slate-200">+</span>
                        </div>
                    </button>
                </template>
            </div>

            <p x-show="filtered.length === 0" class="py-10 text-center text-sm text-slate-400">Produk tidak ditemukan.</p>
        </div>
    </section>

    {{-- ============ KANAN: current order ============ --}}
    <aside class="flex w-[380px] shrink-0 flex-col border-l border-slate-200 bg-white">
        <div class="flex items-start justify-between p-5 pb-3">
            <div>
                <div class="flex items-center gap-2">
                    <h2 class="text-lg font-bold">Current order</h2>
                    <span class="rounded-full bg-brand-500 px-2 py-0.5 text-[10px] font-bold uppercase text-white"
                          x-text="itemCount + (itemCount === 1 ? ' item' : ' items')"></span>
                </div>
                <p class="text-[11px] text-slate-400"
                   x-text="'New order · ' + (orderType === 'dine_in' ? 'Dine in' : 'Takeaway')"></p>
            </div>
            <button type="button" @click="clearCart()" x-show="cart.length"
                    class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-500 hover:bg-slate-50">
                Clear
            </button>
        </div>

        {{-- dine in / takeaway --}}
        <div class="px-5">
            <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm font-medium">
                <button type="button" @click="orderType = 'dine_in'"
                        :class="orderType === 'dine_in' ? 'bg-white shadow-sm' : 'text-slate-500'"
                        class="rounded-lg py-2">Dine in</button>
                <button type="button" @click="orderType = 'takeaway'"
                        :class="orderType === 'takeaway' ? 'bg-white shadow-sm' : 'text-slate-500'"
                        class="rounded-lg py-2">Takeaway</button>
            </div>
        </div>

        {{-- catatan order --}}
        <div class="px-5 pt-3">
            <button type="button" x-show="!editingNote && !note"
                    @click="editingNote = true; $nextTick(() => $refs.note.focus())"
                    class="text-xs font-medium text-brand-500">+ Add order note</button>

            <div x-show="!editingNote && note"
                 class="flex items-center justify-between gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700">
                <span x-text="note"></span>
                <button type="button" class="font-semibold"
                        @click="editingNote = true; $nextTick(() => $refs.note.focus())">Edit</button>
            </div>

            <input type="text" x-show="editingNote" x-ref="note" x-model="note" maxlength="255"
                   placeholder="Catatan, mis. alergi kacang"
                   @keydown.enter.prevent="editingNote = false" @blur="editingNote = false"
                   class="w-full rounded-lg border border-slate-200 px-3 py-2 text-xs outline-none focus:border-brand-500">
        </div>

        {{-- daftar item --}}
        <div class="mt-3 flex-1 overflow-y-auto px-5">
            <p x-show="cart.length === 0" class="py-16 text-center text-sm text-slate-400">
                Belum ada item. Pilih produk di kiri.
            </p>

            <template x-for="line in cart" :key="line.key">
                <div class="flex gap-3 border-b border-slate-100 py-3">
                    <div class="flex w-7 shrink-0 flex-col items-center self-start overflow-hidden rounded-md bg-slate-100 text-xs font-semibold">
                        <button type="button" @click="inc(line)" class="w-full py-1 text-slate-500 hover:bg-slate-200">▲</button>
                        <span class="py-0.5" x-text="line.qty"></span>
                        <button type="button" @click="dec(line)" class="w-full py-1 text-slate-500 hover:bg-slate-200">▼</button>
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold" x-text="line.name"></p>
                        <p x-show="line.modifiers.length" class="text-[11px] text-slate-500"
                           x-text="line.modifiers.map(m => m.name).join(' · ')"></p>
                        <div class="mt-1 flex gap-3 text-[10px] font-semibold uppercase tracking-wide">
                            <button type="button" x-show="hasModifiers(line)" @click="editLine(line)" class="text-brand-500">Edit</button>
                            <button type="button" @click="remove(line)" class="text-red-400">Remove</button>
                        </div>
                    </div>

                    <p class="text-sm font-bold" x-text="k(lineTotal(line))"></p>
                </div>
            </template>
        </div>

        {{-- total --}}
        <div class="space-y-2 border-t border-slate-100 p-5">
            <div class="flex justify-between text-xs text-slate-500">
                <span>Subtotal</span>
                <span class="font-semibold text-slate-900" x-text="rp(subtotal)"></span>
            </div>
            <div class="flex items-end justify-between">
                <span class="text-sm font-bold">Total</span>
                <span class="text-3xl font-light tracking-tight" x-text="rp(total)"></span>
            </div>
        </div>

        {{-- pembayaran + aksi --}}
        <div class="border-t border-slate-100 p-5 pt-3">
            <div class="mb-3 flex gap-4 text-[10px] font-semibold uppercase tracking-wider">
                <button type="button" @click="payment = 'cash'"
                        :class="payment === 'cash' ? 'text-brand-500' : 'text-slate-400'">Cash</button>
                <button type="button" @click="payment = 'qris'"
                        :class="payment === 'qris' ? 'text-brand-500' : 'text-slate-400'">QRIS</button>
            </div>

            <div class="grid grid-cols-[1fr_2fr] gap-3">
                <button type="button" @click="hold()" :disabled="cart.length === 0"
                        class="rounded-xl border-2 border-slate-900 py-3 text-sm font-bold disabled:opacity-40">Hold</button>
                <button type="button" @click="charge()" :disabled="cart.length === 0"
                        class="flex items-center justify-between rounded-xl bg-brand-500 px-4 py-3 text-sm font-bold text-white hover:bg-brand-600 disabled:opacity-40">
                    <span>Charge</span>
                    <span x-text="rp(total)"></span>
                </button>
            </div>
        </div>
    </aside>

    {{-- ============ modal pilih topping ============ --}}
    <div x-show="picker.open" x-cloak @click.self="picker.open = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
        <div class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl">
            <h3 class="text-base font-bold" x-text="picker.product?.name"></h3>
            <p class="mb-3 text-xs text-slate-500">Pilih topping</p>

            <div class="space-y-2">
                <template x-for="m in (picker.product?.modifiers ?? [])" :key="m.id">
                    <label class="flex cursor-pointer items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <span class="flex items-center gap-2">
                            <input type="checkbox" class="rounded border-slate-300"
                                   :checked="picker.selected.includes(m.id)" @change="togglePick(m.id)">
                            <span x-text="m.name"></span>
                        </span>
                        <span class="text-xs text-slate-500" x-text="m.price_delta ? '+' + rp(m.price_delta) : 'Free'"></span>
                    </label>
                </template>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-2">
                <button type="button" @click="picker.open = false"
                        class="rounded-xl border border-slate-200 py-2.5 text-sm font-medium hover:bg-slate-50">Batal</button>
                <button type="button" @click="confirmPicker()"
                        class="rounded-xl bg-brand-500 py-2.5 text-sm font-semibold text-white hover:bg-brand-600"
                        x-text="picker.editingKey ? 'Simpan' : 'Tambah · ' + rp((picker.product?.price ?? 0) + pickerExtra)"></button>
            </div>
        </div>
    </div>
</div>
@endsection