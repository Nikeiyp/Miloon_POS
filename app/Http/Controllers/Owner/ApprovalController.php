<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Order;
use App\Services\OrderCancellationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function index(): View
    {
        $pending = Approval::with('requester:id,name')
            ->where('type', 'order_cancellation')
            ->where('status', 'pending')
            ->oldest()
            ->get();

        $history = Approval::with(['requester:id,name', 'decider:id,name'])
            ->where('type', 'order_cancellation')
            ->where('status', '!=', 'pending')
            ->latest('decided_at')
            ->limit(20)
            ->get();

        $orders = Order::with('items')
            ->whereIn('id', $pending->pluck('subject_id')->merge($history->pluck('subject_id')))
            ->get()
            ->keyBy('id');

        return view('owner.approvals.index', compact('pending', 'history', 'orders'));
    }

    public function decide(
        Request $request,
        Approval $approval,
        OrderCancellationService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:255', 'required_if:decision,reject'],
            'restock' => ['nullable', 'boolean'],
        ]);

        $approve = $data['decision'] === 'approve';

        $service->decide(
            $request->user(),
            $approval,
            $approve,
            $data['note'] ?? null,
            $request->boolean('restock'),
        );

        return back()->with('status', $approve ? 'Pembatalan disetujui.' : 'Pengajuan ditolak.');
    }
}