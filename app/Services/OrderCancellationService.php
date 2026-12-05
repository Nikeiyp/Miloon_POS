<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\Order;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderCancellationService
{
    public function __construct(private StockService $stock)
    {
    }

    /** Admin mengajukan pembatalan order yang sudah lunas. */
    public function request(User $admin, Order $order, string $reason): Approval
    {
        return DB::transaction(function () use ($admin, $order, $reason) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->order_status, ['completed', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Order yang sudah selesai atau dibatalkan tidak bisa diajukan pembatalan.',
                ]);
            }

            if ($locked->payment_status === 'pending') {
                throw ValidationException::withMessages([
                    'order' => 'Order QRIS yang belum dibayar bisa dibatalkan langsung dari struk, tanpa persetujuan.',
                ]);
            }

            $alreadyPending = Approval::where('type', 'order_cancellation')
                ->where('subject_id', $locked->id)
                ->where('status', 'pending')
                ->exists();

            if ($alreadyPending) {
                throw ValidationException::withMessages([
                    'order' => 'Pengajuan pembatalan untuk order ini masih menunggu keputusan Owner.',
                ]);
            }

            $approval = Approval::create([
                'type' => 'order_cancellation',
                'subject_type' => 'Order',
                'subject_id' => $locked->id,
                'status' => 'pending',
                'requested_by' => $admin->id,
                'reason' => $reason,
                'payload' => [
                    'order_number' => $locked->order_number,
                    'order_status' => $locked->order_status,
                    'payment_status' => $locked->payment_status,
                    'total' => $locked->total,
                ],
            ]);

            Audit::record('approval.requested', $locked, null, ['approval_id' => $approval->id], $reason);

            return $approval;
        });
    }

    /** Owner menyetujui / menolak. Aman dipanggil berulang: keputusan hanya berlaku sekali. */
    public function decide(User $owner, Approval $approval, bool $approve, ?string $note, bool $restock): void
    {
        DB::transaction(function () use ($owner, $approval, $approve, $note, $restock) {
            $locked = Approval::whereKey($approval->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                return;
            }

            $order = Order::whereKey($locked->subject_id)->lockForUpdate()->firstOrFail();

            if ($approve) {
                $this->cancelOrder($owner, $locked, $order, $restock);
            }

            $locked->update([
                'status' => $approve ? 'approved' : 'rejected',
                'decided_by' => $owner->id,
                'decision_note' => $note,
                'decided_at' => now(),
            ]);

            Audit::record(
                $approve ? 'approval.approved' : 'approval.rejected',
                $order,
                null,
                ['approval_id' => $locked->id, 'restocked' => $approve && $restock],
                $note,
            );
        });
    }

    private function cancelOrder(User $owner, Approval $approval, Order $order, bool $restock): void
    {
        if (in_array($order->order_status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'order' => 'Order sudah selesai atau dibatalkan, tidak bisa disetujui lagi. Tolak saja pengajuannya.',
            ]);
        }

        $before = [
            'order_status' => $order->order_status,
            'payment_status' => $order->payment_status,
        ];

        // Status pembayaran tetap: uangnya sudah diterima. Refund diproses terpisah (Step 10).
        $order->update(['order_status' => 'cancelled']);

        // Reservasi yang masih aktif (kalau ada) dilepas
        $this->stock->releaseOrder($order);

        // Bahan hanya dikembalikan ke stok kalau Owner memutuskan begitu
        if ($restock) {
            $this->stock->restoreOrder($order, $owner);
        }

        Audit::record(
            'order.cancelled',
            $order,
            $before,
            ['order_status' => 'cancelled', 'restocked' => $restock],
            $approval->reason,
        );
    }
}