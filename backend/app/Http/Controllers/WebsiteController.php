<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class WebsiteController extends Controller
{
    public function shop(): Response
    {
        $path = public_path('app/index.html');
        abort_unless(is_file($path), 503, 'نسخة المتجر قيد التجهيز. يرجى المحاولة لاحقًا.');

        return response(file_get_contents($path))->header('Cache-Control', 'no-store');
    }

    public function session(Request $request): JsonResponse
    {
        $user = Auth::guard('web')->user();
        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $user = null;
        }

        return response()->json(['user' => $user, 'csrf_token' => csrf_token()]);
    }

    public function paymentReturn(Request $request): Response
    {
        $orderId = filter_var($request->query('order'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return response()->view('payment-return', ['orderId' => $orderId ?: null])
            ->header('Cache-Control', 'no-store');
    }
}
