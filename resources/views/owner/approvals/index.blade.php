@extends('layouts.owner')

@section('title', 'Persetujuan')

@section('page')
@php
    use App\Services\OrderWorkflow;

    $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
    $labels = OrderWorkflow::STATUS_LABELS;
@endphp

<p class="mb-4 text-xs text-slate-500">
    Pengajuan pembatalan order yang sudah lunas. Menyetujui hanya membatalkan order; refund uang diproses terpisah.
</p>

<div class="space-y-4">
    @forelse ($pending as $approval)
        @php
            $order = $orders[$approval->subject_id] ?? null;
        @endphp
        @if ($order)
            <form method="POST" action="{{ route('owner.approvals.decide', $approval) }}"
                  class="rounded-2xl bg-white p-5 ring-1 ring-slate-200">
                @csrf

                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-bold">{{ $order->order_number }}</p>
                        <p class="text-xs text-slate-500">
                            Diajukan {{ $approval->requester->name }} · {{ $approval->created_at->format('d M, H:i') }}
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm font-bold">{{ $rp($order->total) }}</p>
                        <p class="text-xs text-slate-500">
                            {{ $labels[$order->order_status] ?? $order->order_status }} · Lunas
                        </p>
                    </div>
                </div>

                <ul class="mt-3 space-y-0.5 text-xs text-slate-600">
                    @foreach ($order->items as $item)
                        <li>{{ $item->quantity }}× {{ $item->product_name }}</li>
                    @endforeach
                </ul>

                <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                    <span class="font-semibold">Alasan:</span> {{ $approval->reason }}
                </p>

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <input type="text" name="note" maxlength="255" placeholder="Catatan keputusan (wajib jika menolak)"
                           class="rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-brand-500">

                    <label class="flex items-start gap-2 text-xs text-slate-600">
                        <input type="checkbox" name="restock" value="1" class="mt-0.5 rounded border-slate-300"
                               @checked($order->order_status === 'confirmed')>
                        <span>
                            Kembalikan bahan ke stok Active
                            <span class="block text-slate-400">Centang jika barang belum diproses / dibuat.</span>
                        </span>
                    </label>
                </div>

                <div class="mt-4 flex gap-2">
                    <button type="submit" name="decision" value="approve"
                            onclick="return confirm('Setujui pembatalan order ini?')"
                            class="rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">
                        Setujui pembatalan
                    </button>
                    <button type="submit" name="decision" value="reject"
                            class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-medium hover:bg-slate-50">
                        Tolak
                    </button>
                </div>
            </form>
        @endif
    @empty
        <div class="rounded-2xl bg-white px-6 py-12 text-center text-sm text-slate-400 ring-1 ring-slate-200">
            Tidak ada pengajuan yang menunggu.
        </div>
    @endforelse
</div>

<h2 class="mb-2 mt-8 text-sm font-bold">Riwayat keputusan</h2>
<div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-slate-200">
    <table class="w-full text-left text-xs">
        <thead class="border-b border-slate-100 uppercase tracking-wide text-slate-400">
            <tr>
                <th class="px-4 py-2">Order</th>
                <th class="px-4 py-2">Diajukan</th>
                <th class="px-4 py-2">Alasan</th>
                <th class="px-4 py-2">Keputusan</th>
                <th class="px-4 py-2">Oleh</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($history as $approval)
                <tr>
                    <td class="px-4 py-2 font-medium">{{ $orders[$approval->subject_id]->order_number ?? '#'.$approval->subject_id }}</td>
                    <td class="px-4 py-2 text-slate-500">{{ $approval->requester->name }}</td>
                    <td class="px-4 py-2 text-slate-500">{{ $approval->reason }}</td>
                    <td class="px-4 py-2">
                        <span class="rounded-full px-2 py-0.5 font-semibold {{ $approval->status === 'approved' ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-600' }}">
                            {{ $approval->status === 'approved' ? 'Disetujui' : 'Ditolak' }}
                        </span>
                        @if ($approval->decision_note)
                            <span class="text-slate-400">· {{ $approval->decision_note }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-2 text-slate-500">{{ $approval->decider?->name }} · {{ $approval->decided_at?->format('d M, H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada keputusan.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection