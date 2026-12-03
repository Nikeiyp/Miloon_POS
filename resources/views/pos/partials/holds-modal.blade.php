{{-- ============ modal Open orders (hold) ============ --}}
<div x-show="holdsOpen" x-cloak @click.self="holdsOpen = false"
     class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
    <div class="flex max-h-[80vh] w-full max-w-lg flex-col rounded-2xl bg-white shadow-xl">
        <div class="flex items-start justify-between border-b border-slate-100 p-5">
            <div>
                <h3 class="text-base font-bold">Open orders</h3>
                <p class="text-xs text-slate-500">
                    Order yang di-hold. Belum dihitung sebagai penjualan dan belum memotong stok.
                </p>
            </div>
            <button type="button" @click="holdsOpen = false" class="text-slate-400 hover:text-slate-600">✕</button>
        </div>

        <div class="flex-1 overflow-y-auto p-5">
            <p x-show="holdsError" class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-600" x-text="holdsError"></p>
            <p x-show="holdsLoading" class="py-10 text-center text-sm text-slate-400">Memuat…</p>
            <p x-show="!holdsLoading && holds.length === 0 && !holdsError"
               class="py-10 text-center text-sm text-slate-400">Tidak ada order yang di-hold.</p>

            <div class="space-y-3">
                <template x-for="h in holds" :key="h.id">
                    <div class="rounded-xl border border-slate-200 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold" x-text="h.number"></p>
                                <p class="text-xs text-slate-500" x-text="holdMeta(h)"></p>
                            </div>
                            <p class="text-sm font-bold" x-text="rp(h.total)"></p>
                        </div>

                        <p x-show="h.customer" class="mt-1 text-xs text-slate-500" x-text="h.customer"></p>
                        <p x-show="h.note" class="mt-2 rounded-lg bg-amber-50 px-2 py-1 text-xs text-amber-700" x-text="h.note"></p>

                        <div class="mt-3 grid grid-cols-[2fr_1fr] gap-2">
                            <button type="button" @click="resume(h)" :disabled="busy"
                                    class="rounded-lg bg-brand-500 py-2 text-sm font-semibold text-white hover:bg-brand-600 disabled:opacity-40">
                                Resume
                            </button>
                            <button type="button" @click="discardHold(h)" :disabled="busy"
                                    class="rounded-lg border border-slate-200 py-2 text-sm font-medium text-red-500 hover:bg-red-50 disabled:opacity-40">
                                Buang
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>

{{-- toast --}}
<div x-show="toastText" x-cloak x-transition
     class="fixed bottom-6 left-1/2 z-[70] -translate-x-1/2 rounded-full bg-slate-900 px-4 py-2 text-sm font-medium text-white shadow-lg"
     x-text="toastText"></div>