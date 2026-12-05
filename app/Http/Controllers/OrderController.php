<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\Order;
use App\Services\OrderCancellationService;
use App\Services\OrderWorkflow;
use App\Services\StockService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    /** Papan order: semua order yang masih berjalan, dikelompokkan per status. */
    public function index(): View
    {
        $statuses = ['confirmed', 'preparing', 'ready', 'picked_up'];

        $orders = Order::with(['items', 'creator:id,name'])
            ->whereIn('order_status', $statuses)
            ->oldest()
            ->get();

        return view('pos.orders.index', [
            'columns' => collect($statuses)->mapWithKeys(
                fn ($status) => [$status => $orders->where('order_status', $status)->values()]
            ),
            'pendingCancel' => Approval::where('type', 'order_cancellation')
                ->where('status', 'pending')
                ->pluck('subject_id')
                ->all(),
            'recent' => Order::whereIn('order_status', ['completed', 'cancelled'])
                ->where('updated_at', '>=', today())
                ->latest('updated_at')
                ->limit(15)
                ->get(),
        ]);
    }

    public function show(Order $order): View
    {
        $order->load('items', 'payments');

        $events = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->where('audit_logs.entity_type', 'Order')
            ->where('audit_logs.entity_id', $order->id)
            ->orderBy('audit_logs.id')
            ->get([
                'audit_logs.action',
                'audit_logs.after',
                'audit_logs.reason',
                'audit_logs.created_at',
                'users.name as actor',
            ]);

        return view('pos.orders.show', [
            'order' => $order,
            'events' => $events,
            'pendingCancel' => Approval::where('type', 'order_cancellation')
                ->where('subject_id', $order->id)
                ->where('status', 'pending')
                ->first(),
        ]);
    }

    public function advance(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', 'string', 'max:30']]);

        $updated = $workflow->advance($request->user(), $order, $data['from']);

        $label = OrderWorkflow::STATUS_LABELS[$updated->order_status] ?? $updated->order_status;

        return back()->with('status', "{$updated->order_number}: status jadi {$label}.");
    }

    public function requestCancel(
        Request $request,
        Order $order,
        OrderCancellationService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $service->request($request->user(), $order, $data['reason']);

        return back()->with('status', 'Pengajuan pembatalan dikirim ke Owner.');
    }

    public function confirmQris(Order $order, StockService $stock): RedirectResponse
    {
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

    /** Batalkan order QRIS yang BELUM dibayar (tanpa persetujuan: belum ada uang masuk). */
    public function cancelPending(Order $order, StockService $stock): RedirectResponse
    {
        DB::transaction(function () use ($order, $stock) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->order_status === 'cancelled') {
                return; // sudah dibatalkan: idempotent
            }

            if ($locked->payment_status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => 'Order yang sudah dibayar dibatalkan lewat pengajuan ke Owner.',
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
}