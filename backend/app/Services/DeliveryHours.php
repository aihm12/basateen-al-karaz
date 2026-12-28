<?php

namespace App\Services;

final class DeliveryHours
{
    public const CLOSED = 'التوصيل مغلق الآن. نبدأ استقبال طلبات التوصيل الساعة ٧ صباحًا بتوقيت السعودية.';

    public static function status(): array
    {
        $now = now('Asia/Riyadh');
        $open = $now->hour >= 7 || $now->hour < 1;
        $change = $now->copy()->setTime($open ? 1 : 7, 0);
        if ($change <= $now) {
            $change->addDay();
        }

        return [
            'open' => $open,
            'seconds_to_change' => $change->timestamp - $now->timestamp,
            'timezone' => 'Asia/Riyadh',
            'daily' => '07:00-01:00',
        ];
    }
}
