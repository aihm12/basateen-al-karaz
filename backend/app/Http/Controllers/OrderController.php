<?php

namespace App\Http\Controllers;

use App\Services\OrderService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $r)
    {
        return $r->user()->orders()->with('items.options')->latest()->paginate(20);
    }

    public function show(Request $r, int $id)
    {
        return response()->json(['data' => $r->user()->orders()->with('items.options', 'payments', 'delivery')->findOrFail($id)]);
    }

    public function quote(Request $r, OrderService $service)
    {
        $data = $r->validate(['address_id' => 'required|integer', 'coupon_code' => 'nullable|string|max:50']);

        return response()->json(['data' => $service->deliveryQuote($r->user(), $data)]);
    }

    public function store(Request $r, OrderService $service)
    {
        $d = $r->validate(['expected_fee' => 'sometimes|string|decimal:2', 'expected_total' => 'sometimes|string|decimal:2', 'delivery_type' => 'required|in:pickup,delivery', 'payment_method' => 'required|in:cash,moyasar', 'address_id' => 'required_if:delivery_type,delivery|prohibited_if:delivery_type,pickup|integer', 'delivery_date' => 'prohibited', 'delivery_slot_id' => 'prohibited', 'coupon_code' => 'nullable|string|max:50', 'customer_notes' => 'nullable|string|max:1000'], [
            'delivery_date.prohibited' => 'التوصيل فوري الآن. حدّث الصفحة أو التطبيق للطلب دون موعد.',
            'delivery_slot_id.prohibited' => 'التوصيل فوري الآن. حدّث الصفحة أو التطبيق للطلب دون موعد.',
        ]);
        $key = $r->header('Idempotency-Key');
        validator(['key' => $key], ['key' => 'required|string|min:8|max:80|regex:/^[a-zA-Z0-9_-]+$/'])->validate();
        $order = $service->checkout($r->user(), $d, $key);

        return response()->json(['data' => $order->load('items.options', 'payments', 'delivery')], 201);
    }
}
