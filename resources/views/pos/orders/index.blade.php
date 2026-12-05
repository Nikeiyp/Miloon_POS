@extends('layouts.app')

@section('title', 'Pesanan — MILOON')

@section('content')
@php
    $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
    $labels = \App\Services\OrderWorkflow::STATUS_LABELS;
    $actions = \App\Services\OrderWorkflow::ACTION_LABELS;
    $typeLabels = ['dine_in' => 'Dine in', 'takeaway' => 'Takeaway', 'whatsapp_pickup' => 'WA Pickup'];
    $columnTone = [
        'confirmed' => 'border-slate-300',
        'preparing' => 'border-amber-400',
        'ready' => 'border-emerald-400',
        'picked_up' => 'border-sky-400',
    ];
@endphp

<x-topbar />

<main class="mx-auto max-w-7xl space-y-6 p-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Pesanan</h1>
            <p class="text-xs text-slate-500">Halaman ini menyegarkan diri otomatis tiap 20 detik.</p>
        </div>
        <a href="{{ route('pos.index') }}"
           class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-medium hover:bg-slate-50">
            ← Kembali ke POS
        </a>
    </div>

    @if (session('status'))
        <div class="rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-4 lg:grid-cols-4">
        @foreach ($columns as $status => $orders)
            <section class="rounded-2xl border-t-4 bg-slate-100/60 p-3 {{ $columnTone[$status] }}">
                <div class="mb-3 flex items-center justify-between px-1">
                    <h2 class="text-sm font-bold">{{ $labels[$status] }}</h2>
                    <span class="rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-500">{{ $orders->count() }}</span>
                </div>

                <div class="space-y-3">
                    @forelse ($orders as $o)
                        @php
                            $next = \App\Services\OrderWorkflow::next($o);
                            $waiting = in_array($o->id, $pendingCancel, true);
                        @endphp
                        <article class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
                            <div class="flex items-start justify-between gap-2">
                                <a href="{{ route('pos.orders.show', $o) }}" class="text-sm font-bold hover:text-brand-600">
                                    {{ $o->order_number }}
                                </a>
                                <span class="text-[11px] text-slate-400">{{ $o->created_at->format('H:i') }}</span>
                            </div>

                            <div class="mt-1 flex flex-wrap gap-1 text-[10px] font-semibold">
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-slate-600">{{ $typeLabels[$o->order_type] ?? $o->order_type }}</span>
                                @if ($o->payment_status === 'pending')
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-700">QRIS pending</span>
                                @else
                                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-emerald-600">Lunas</span>
                                @endif
                            </div>

                            @if ($o->customer_name)
                                <p class="mt-2 text-xs text-slate-500">{{ $o->customer_name }} · {{ $o->customer_whatsapp }}</p>
                            @endif

                            <ul class="mt-2 space-y-1 text-xs">
                                @foreach ($o->items as $item)
                                    <li>
                                        <span class="font-semibold">{{ $item->quantity }}×</span> {{ $item->product_name }}
                                        @if ($item->modifiers)
                                            <span class="text-slate-400">({{ collect($item->modifiers)->pluck('name')->implode(', ') }})</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>

                            @if ($o->note)
                                <p class="mt-2 rounded-lg bg-amber-50 px-2 py-1 text-[11px] text-amber-700">{{ $o->note }}</p>
                            @endif

                            <div class="mt-3 space-y-2">
                                @if ($waiting)
                                    <p class="rounded-lg bg-amber-50 px-2 py-1.5 text-[11px] font-medium text-amber-700">
                                        Pembatalan menunggu keputusan Owner
                                    </p>
                                @elseif ($o->payment_status === 'pending')
                                    <a href="{{ route('pos.orders.show', $o) }}"
                                       class="block rounded-lg border border-amber-300 py-1.5 text-center text-xs font-semibold text-amber-700">
                                        Buka struk untuk konfirmasi QRIS
                                    </a>
                                @elseif ($next)
                                    <form method="POST" action="{{ route('pos.orders.advance', $o) }}">
                                        @csrf
                                        <input type="hidden" name="from" value="{{ $o->order_status }}">
                                        <button type="submit"
                                                class="w-full rounded-lg bg-brand-500 py-2 text-xs font-bold text-white hover:bg-brand-600">
                                            {{ $actions[$next] ?? 'Lanjut' }}
                                        </button>
                                    </form>
                                @endif

                                @if (! $waiting && $o->payment_status === 'paid')
                                    <details class="text-xs">
                                        <summary class="cursor-pointer text-slate-400 hover:text-red-500">Ajukan pembatalan</summary>
                                        <form method="POST" action="{{ route('pos.orders.cancel-request', $o) }}" class="mt-2 space-y-2">
                                            @csrf
                                            <textarea name="reason" rows="2" required minlength="5" maxlength="255"
                                                      placeholder="Alasan pembatalan (wajib)"
                                                      class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs"></textarea>
                                            <button type="submit"
                                                    class="w-full rounded-lg border border-red-200 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">
                                                Kirim ke Owner
                                            </button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        </article>
                    @empty
                        <p class="py-6 text-center text-xs text-slate-400">Kosong</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>

    <section>
        <h2 class="mb-2 text-sm font-bold">Selesai / dibatalkan hari ini</h2>
        <div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-slate-200">
            <table class="w-full text-left text-xs">
                <tbody class="divide-y divide-slate-100">
                    @forelse ($recent as $o)
                        <tr>
                            <td class="px-4 py-2 font-medium">
                                <a href="{{ route('pos.orders.show', $o) }}" class="hover:text-brand-600">{{ $o->order_number }}</a>
                            </td>
                            <td class="px-4 py-2 text-slate-500">{{ $typeLabels[$o->order_type] ?? $o->order_type }}</td>
                            <td class="px-4 py-2 text-right">{{ $rp($o->total) }}</td>
                            <td class="px-4 py-2">
                                <span class="rounded-full px-2 py-0.5 font-semibold {{ $o->order_status === 'cancelled' ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $labels[$o->order_status] }}
                                </span>
                            </td>
                            <td class="px-4 py-2 text-slate-400">{{ $o->updated_at->format('H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td class="px-4 py-6 text-center text-slate-400">Belum ada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</main>

<script>
    // Segarkan otomatis, kecuali ada form pembatalan yang sedang dibuka (supaya ketikan tidak hilang)
    setInterval(() => {
        if (!document.querySelector('details[open]')) location.reload();
    }, 20000);
</script>
@endsection