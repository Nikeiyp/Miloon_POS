@extends('layouts.app')

@section('title', 'Struk '.$order->order_number)

@section('content')
@php
    use App\Services\OrderWorkflow;

    $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
    $payment = $order->payments->first();
    $typeLabel = ['dine_in' => 'Dine in', 'takeaway' => 'Takeaway', 'whatsapp_pickup' => 'WA Pickup'][$order->order_type]
        ?? $order->order_type;
    $paymentLabel = [
        'paid' => 'Lunas',
        'pending' => 'Menunggu konfirmasi',
        'failed' => 'Dibatalkan',
    ][$order->payment_status] ?? $order->payment_status;

    $statusLabels = OrderWorkflow::STATUS_LABELS;
    $statusTone = [
        'confirmed' => 'bg-slate-100 text-slate-600',
        'preparing' => 'bg-amber-100 text-amber-700',
        'ready' => 'bg-emerald-100 text-emerald-700',
        'picked_up' => 'bg-sky-100 text-sky-700',
        'completed' => 'bg-slate-900 text-white',
        'cancelled' => 'bg-red-50 text-red-600',
    ];
    $cancelled = $order->order_status === 'cancelled';
    $next = OrderWorkflow::next($order);
    $actionLabel = $next ? (OrderWorkflow::ACTION_LABELS[$next] ?? 'Lanjut') : null;
    $closed = in_array($order->order_status, ['completed', 'cancelled'], true);

    $eventLabel = function ($e) use ($statusLabels) {
        $after = json_decode($e->after ?? '[]', true) ?: [];

        return match ($e->action) {
            'order.created' => 'Order dibuat',
            'order.status_changed' => 'Status: '.($statusLabels[$after['order_status'] ?? ''] ?? '-'),
            'payment.qris_confirmed' => 'Pembayaran QRIS dikonfirmasi',
            'approval.requested' => 'Pembatalan diajukan, menunggu Owner',
            'approval.approved' => 'Pembatalan disetujui Owner',
            'approval.rejected' => 'Pengajuan pembatalan ditolak Owner',
            'order.cancelled' => 'Order dibatalkan',
            default => $e->action,
        };
    };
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
            <p class="mt-2 inline-block rounded-full px-3 py-1 text-xs font-bold uppercase {{ $statusTone[$order->order_status] ?? '' }}">
                {{ $statusLabels[$order->order_status] ?? $order->order_status }}
            </p>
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

    {{-- timeline --}}
    <div class="mt-4 rounded-2xl bg-white p-4 text-xs shadow-sm ring-1 ring-slate-200 print:hidden">
        <p class="mb-2 text-[11px] font-bold uppercase tracking-wide text-slate-400">Riwayat</p>
        <ol class="space-y-2">
            @foreach ($events as $e)
                <li class="flex gap-3">
                    <span class="w-10 shrink-0 text-slate-400">{{ \Carbon\Carbon::parse($e->created_at)->format('H:i') }}</span>
                    <div>
                        <p class="font-medium text-slate-700">{{ $eventLabel($e) }}</p>
                        <p class="text-slate-400">
                            {{ $e->actor ?? 'Sistem' }}@if ($e->reason) · {{ $e->reason }}@endif
                        </p>
                    </div>
                </li>
            @endforeach
        </ol>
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
        @elseif ($pendingCancel)
            <div class="rounded-xl bg-amber-50 px-4 py-3 text-xs text-amber-700">
                <p class="font-semibold">Pembatalan menunggu keputusan Owner</p>
                <p class="mt-1">Alasan: {{ $pendingCancel->reason }}</p>
            </div>
        @elseif ($next)
            <form method="POST" action="{{ route('pos.orders.advance', $order) }}">
                @csrf
                <input type="hidden" name="from" value="{{ $order->order_status }}">
                <button type="submit" class="w-full rounded-xl bg-brand-500 py-3 text-sm font-semibold text-white hover:bg-brand-600">
                    {{ $actionLabel }}
                </button>
            </form>
        @endif

        @if (! $closed && ! $pendingCancel && $order->payment_status === 'paid')
            <details class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
                <summary class="cursor-pointer font-medium text-slate-500">Ajukan pembatalan ke Owner</summary>
                <form method="POST" action="{{ route('pos.orders.cancel-request', $order) }}" class="mt-3 space-y-2">
                    @csrf
                    <textarea name="reason" rows="2" required minlength="5" maxlength="255"
                              placeholder="Alasan pembatalan (wajib)"
                              class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></textarea>
                    <button type="submit"
                            class="w-full rounded-lg border border-red-200 py-2 text-sm font-semibold text-red-600 hover:bg-red-50">
                        Kirim pengajuan
                    </button>
                </form>
            </details>
        @endif

        <div class="grid grid-cols-3 gap-2">
            <button type="button" onclick="window.print()"
                    class="rounded-xl border border-slate-200 bg-white py-2.5 text-sm font-medium hover:bg-slate-50">Cetak</button>
            <a href="{{ route('pos.orders.index') }}"
               class="rounded-xl border border-slate-200 bg-white py-2.5 text-center text-sm font-medium hover:bg-slate-50">Pesanan</a>
            <a href="{{ route('pos.index') }}"
               class="rounded-xl bg-brand-500 py-2.5 text-center text-sm font-semibold text-white hover:bg-brand-600">POS</a>
        </div>
    </div>
</main>
@endsection