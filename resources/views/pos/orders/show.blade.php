@extends('layouts.app')

@section('title', 'Struk '.$order->order_number)

@section('content')
@php
    $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
    $payment = $order->payments->first();
    $typeLabel = ['dine_in' => 'Dine in', 'takeaway' => 'Takeaway'][$order->order_type] ?? $order->order_type;
    $paymentLabel = [
        'paid' => 'Lunas',
        'pending' => 'Menunggu konfirmasi',
        'failed' => 'Dibatalkan',
    ][$order->payment_status] ?? $order->payment_status;
    $cancelled = $order->order_status === 'cancelled';
@endphp

<main class="mx-auto flex min-h-screen max-w-md flex-col justify-center p-6">
    @if (session('status'))
        <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-700 print:hidden">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 print:hidden">{{ $errors->first() }}</div>
    @endif

    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <div class="text-center">
            <p class="text-lg font-extrabold tracking-tight text-brand-500">MILOON</p>
            <p class="text-[10px] uppercase tracking-wider text-slate-400">by Arasha</p>
            <p class="mt-3 text-sm font-semibold">{{ $order->order_number }}</p>
            <p class="text-xs text-slate-500">{{ $order->created_at->format('d M Y, H:i') }}</p>
            @if ($cancelled)
                <p class="mt-2 inline-block rounded-full bg-red-50 px-3 py-1 text-xs font-bold uppercase text-red-600">Dibatalkan</p>
            @endif
        </div>

        <dl class="mt-4 space-y-1 border-y border-dashed border-slate-200 py-3 text-xs text-slate-500">
            <div class="flex justify-between"><dt>Tipe</dt><dd class="font-medium text-slate-700">{{ $typeLabel }}</dd></div>
            @if ($order->customer_name)
                <div class="flex justify-between"><dt>Customer</dt><dd class="font-medium text-slate-700">{{ $order->customer_name }} · {{ $order->customer_whatsapp }}</dd></div>
            @endif
            @if ($order->note)
                <div class="flex justify-between gap-4"><dt>Catatan</dt><dd class="text-right font-medium text-slate-700">{{ $order->note }}</dd></div>
            @endif
        </dl>

        <div class="divide-y divide-slate-100">
            @foreach ($order->items as $item)
                <div class="flex justify-between gap-4 py-2 text-sm">
                    <div>
                        <p class="font-medium">{{ $item->quantity }}× {{ $item->product_name }}</p>
                        @if ($item->modifiers)
                            <p class="text-xs text-slate-500">{{ collect($item->modifiers)->pluck('name')->implode(' · ') }}</p>
                        @endif
                    </div>
                    <p class="font-medium">{{ $rp($item->line_total) }}</p>
                </div>
            @endforeach
        </div>

        <div class="mt-3 space-y-1 border-t border-dashed border-slate-200 pt-3 text-sm">
            <div class="flex justify-between text-slate-500"><span>Subtotal</span><span>{{ $rp($order->subtotal) }}</span></div>
            @if ($order->discount_total > 0)
                <div class="flex justify-between text-slate-500"><span>Diskon</span><span>-{{ $rp($order->discount_total) }}</span></div>
            @endif
            <div class="flex justify-between text-base font-bold"><span>Total</span><span>{{ $rp($order->total) }}</span></div>

            <div class="flex justify-between pt-2 text-xs text-slate-500">
                <span>Pembayaran</span>
                <span class="font-medium text-slate-700">{{ strtoupper($payment->method) }} · {{ $paymentLabel }}</span>
            </div>
            @if ($payment->method === 'cash')
                <div class="flex justify-between text-xs text-slate-500"><span>Diterima</span><span>{{ $rp($payment->cash_received) }}</span></div>
                <div class="flex justify-between text-xs text-slate-500"><span>Kembalian</span><span>{{ $rp($payment->change_amount) }}</span></div>
            @endif
        </div>
    </div>

    <div class="mt-4 space-y-2 print:hidden">
        @if ($order->payment_status === 'pending')
            <form method="POST" action="{{ route('pos.orders.confirm-qris', $order) }}"
                  onsubmit="return confirm('Pastikan dana QRIS sudah masuk. Lanjutkan?')">
                @csrf
                <button type="submit" class="w-full rounded-xl bg-emerald-600 py-3 text-sm font-semibold text-white hover:bg-emerald-700">
                    Konfirmasi pembayaran QRIS diterima
                </button>
            </form>

            <form method="POST" action="{{ route('pos.orders.cancel', $order) }}"
                  onsubmit="return confirm('Batalkan order ini? Stok yang ditahan akan dikembalikan.')">
                @csrf
                <button type="submit" class="w-full rounded-xl border border-red-200 py-2.5 text-sm font-medium text-red-600 hover:bg-red-50">
                    Batalkan order (QRIS tidak dibayar)
                </button>
            </form>
        @endif

        <div class="grid grid-cols-2 gap-2">
            <button type="button" onclick="window.print()"
                    class="rounded-xl border border-slate-200 bg-white py-2.5 text-sm font-medium hover:bg-slate-50">Cetak</button>
            <a href="{{ route('pos.index') }}"
               class="rounded-xl bg-brand-500 py-2.5 text-center text-sm font-semibold text-white hover:bg-brand-600">Kembali ke POS</a>
        </div>
    </div>
</main>
@endsection