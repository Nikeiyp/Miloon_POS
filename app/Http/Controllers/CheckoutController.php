<?php

namespace App\Http\Controllers;

use App\Services\CheckoutService;
use App\Models\HoldOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CheckoutController extends Controller
{
    public function store(Request $request, CheckoutService $checkout): JsonResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'hold_id' => ['nullable', 'integer'],
            'order_type' => ['required', Rule::in(['dine_in', 'takeaway', 'whatsapp_pickup'])],
            'payment_method' => ['required', Rule::in(['cash', 'qris'])],
            'cash_received' => [
                'nullable', 'integer', 'min:0', 'max:100000000',
                Rule::requiredIf(fn () => $request->input('payment_method') === 'cash'),
            ],
            'note' => ['nullable', 'string', 'max:255'],
            'customer' => [
                'nullable', 'array',
                Rule::requiredIf(fn () => $request->input('order_type') === 'whatsapp_pickup'),
            ],
            'customer.name' => ['required_with:customer', 'string', 'max:100'],
            'customer.whatsapp' => ['required_with:customer', 'string', 'max:25'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.modifier_ids' => ['nullable', 'array'],
            'items.*.modifier_ids.*' => ['integer'],
        ]);

        ['order' => $order, 'duplicate' => $duplicate] = $checkout->checkout($request->user(), $data);

        $payment = $order->payments->first();

        return response()->json([
            'duplicate' => $duplicate,
            'open_holds' => HoldOrder::active()->count(),
            'order' => [
                'id' => $order->id,
                'number' => $order->order_number,
                'total' => $order->total,
                'payment_status' => $order->payment_status,
                'payment_method' => $payment->method,
                'cash_received' => $payment->cash_received,
                'change' => $payment->change_amount,
            ],
            'receipt_url' => route('pos.orders.show', $order),
        ], $duplicate ? 200 : 201);
    }
}