<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\StockService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function show(Order $order): View
    {
        $this->authorizeOwn($order);

        return view('pos.orders.show', ['order' => $order->load('items', 'payments')]);
    }

    public function confirmQris(Order $order, StockService $stock): RedirectResponse
    {
        $this->authorizeOwn($order);

        DB::transaction(function () use ($order, $stock) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            $payment = $locked->payments()
                ->where('method', 'qris')
                ->lockForUpdate()
                ->latest('id')
                ->first();

            // Hanya pembayaran yang masih PENDING yang bisa dikonfirmasi.
            // Sudah lunas / sudah dibatalkan: tidak ada efek (aman diklik berulang).
            if (! $payment || $payment->status !== 'pending') {
                return;
            }

            $payment->update([
                'status' => 'paid',
                'confirmed_by' => auth()->id(),
                'paid_at' => now(),
            ]);

            $locked->update(['payment_status' => 'paid']);

            // Reservasi stok menjadi pengurangan permanen
            $stock->consumeOrder($locked, auth()->user());

            Audit::record(
                'payment.qris_confirmed',
                $locked,
                ['payment_status' => 'pending'],
                ['payment_status' => 'paid'],
            );
        });

        return back()->with('status', 'Pembayaran QRIS dikonfirmasi.');
    }

    public function cancelPending(Order $order, StockService $stock): RedirectResponse
    {
        $this->authorizeOwn($order);

        DB::transaction(function () use ($order, $stock) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->order_status === 'cancelled') {
                return; // sudah dibatalkan: idempotent
            }

            if ($locked->payment_status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => 'Hanya order dengan pembayaran QRIS pending yang bisa dibatalkan di sini.',
                ]);
            }

            $locked->payments()->where('status', 'pending')->update(['status' => 'failed']);

            $locked->update(['order_status' => 'cancelled', 'payment_status' => 'failed']);

            // Stok yang ditahan dikembalikan
            $stock->releaseOrder($locked);

            Audit::record(
                'order.cancelled',
                $locked,
                ['order_status' => 'confirmed', 'payment_status' => 'pending'],
                ['order_status' => 'cancelled', 'payment_status' => 'failed'],
                'QRIS tidak dibayar',
            );
        });

        return back()->with('status', 'Order dibatalkan dan stok dikembalikan.');
    }

    // SRS: Admin hanya melihat transaksi miliknya sendiri (dilonggarkan di Step 9 untuk info operasional)
    private function authorizeOwn(Order $order): void
    {
        abort_unless($order->created_by === auth()->id(), 403);
    }
}