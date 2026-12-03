<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function show(Order $order): View
    {
        $this->authorizeOwn($order);

        return view('pos.orders.show', ['order' => $order->load('items', 'payments')]);
    }

    public function confirmQris(Order $order): RedirectResponse
    {
        $this->authorizeOwn($order);

        DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            $payment = $order->payments()
                ->where('method', 'qris')
                ->lockForUpdate()
                ->latest('id')
                ->first();

            // Sudah lunas / bukan order QRIS: tidak ada efek (aman kalau diklik dua kali)
            if (! $payment || $payment->status === 'paid') {
                return;
            }

            $payment->update([
                'status' => 'paid',
                'confirmed_by' => auth()->id(),
                'paid_at' => now(),
            ]);

            $order->update(['payment_status' => 'paid']);

            Audit::record('payment.qris_confirmed', $order, ['payment_status' => 'pending'], ['payment_status' => 'paid']);
        });

        return back()->with('status', 'Pembayaran QRIS dikonfirmasi.');
    }

    // SRS: Admin hanya melihat transaksi miliknya sendiri (dilonggarkan di Step 9 untuk info operasional)
    private function authorizeOwn(Order $order): void
    {
        abort_unless($order->created_by === auth()->id(), 403);
    }
}