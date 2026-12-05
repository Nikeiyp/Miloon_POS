<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\Order;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderWorkflow
{
    private const WALK_IN = ['confirmed', 'preparing', 'ready', 'completed'];

    /** Urutan status normal tiap jenis order (sesuai SRS 5.3). */
    private const FLOWS = [
        'dine_in' => self::WALK_IN,
        'takeaway' => self::WALK_IN,
        'whatsapp_pickup' => ['confirmed', 'preparing', 'ready', 'picked_up', 'completed'],
    ];

    public const STATUS_LABELS = [
        'confirmed' => 'Dikonfirmasi',
        'preparing' => 'Diproses',
        'ready' => 'Siap',
        'picked_up' => 'Sudah diambil',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    public const ACTION_LABELS = [
        'preparing' => 'Mulai proses',
        'ready' => 'Tandai siap',
        'picked_up' => 'Sudah diambil',
        'completed' => 'Selesaikan',
    ];

    /** Status berikutnya, atau null kalau order sudah selesai / dibatalkan. */
    public static function next(Order $order): ?string
    {
        $flow = self::FLOWS[$order->order_type] ?? self::WALK_IN;
        $index = array_search($order->order_status, $flow, true);

        if ($index === false) {
            return null;
        }

        return $flow[$index + 1] ?? null;
    }

    /**
     * Majukan satu langkah. $from = status yang dilihat user di layar:
     * kalau sudah berubah (double-click / kasir lain), ditolak supaya tidak loncat dua langkah.
     */
    public function advance(User $actor, Order $order, string $from): Order
    {
        return DB::transaction(function () use ($actor, $order, $from) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->order_status !== $from) {
                throw ValidationException::withMessages([
                    'order' => 'Status order sudah berubah. Muat ulang halaman.',
                ]);
            }

            $next = self::next($locked);

            if ($next === null) {
                throw ValidationException::withMessages([
                    'order' => 'Order ini tidak bisa dilanjutkan lagi.',
                ]);
            }

            if ($locked->payment_status === 'pending') {
                throw ValidationException::withMessages([
                    'order' => 'Konfirmasi pembayaran QRIS dulu sebelum order diproses.',
                ]);
            }

            $hasPendingCancellation = Approval::where('type', 'order_cancellation')
                ->where('subject_id', $locked->id)
                ->where('status', 'pending')
                ->exists();

            if ($hasPendingCancellation) {
                throw ValidationException::withMessages([
                    'order' => 'Ada pengajuan pembatalan yang menunggu keputusan Owner.',
                ]);
            }

            $changes = ['order_status' => $next];

            if ($next === 'completed') {
                $changes['completed_at'] = now();
            }

            $locked->update($changes);

            Audit::record('order.status_changed', $locked, ['order_status' => $from], ['order_status' => $next]);

            return $locked;
        });
    }
}