<?php

namespace App\Services;

use App\Models\Branch;
use Illuminate\Validation\ValidationException;

final class RiyadhDelivery
{
    public static function district(float $lat, float $lng): ?string
    {
        static $districts;
        $districts ??= json_decode(file_get_contents(resource_path('riyadh/districts.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($districts as $district) {
            [$south, $west, $north, $east] = $district['box'];
            if ($lat < $south || $lat > $north || $lng < $west || $lng > $east) {
                continue;
            }
            // Even/odd containment supports separate islands and interior holes.
            $inside = false;
            foreach ($district['rings'] as $ring) {
                [$y, $x] = $ring[count($ring) - 1];
                foreach ($ring as [$ny, $nx]) {
                    if (($y > $lat) !== ($ny > $lat) && $lng < $x + ($nx - $x) * ($lat - $y) / ($ny - $y)) {
                        $inside = ! $inside;
                    }
                    [$y, $x] = [$ny, $nx];
                }
            }
            if ($inside) {
                return $district['name'];
            }
        }

        return null;
    }

    public static function meters(float $lat, float $lng, float $toLat, float $toLng): float
    {
        $a = sin(deg2rad($toLat - $lat) / 2) ** 2
            + cos(deg2rad($lat)) * cos(deg2rad($toLat)) * sin(deg2rad($toLng - $lng) / 2) ** 2;

        return 12742000 * asin(min(1, sqrt($a)));
    }

    public static function fee(array $p, float $meters, ?int $net = null): int
    {
        if ($p['max_km'] !== null && $meters > $p['max_km'] * 1000) {
            throw ValidationException::withMessages(['address_id' => 'العنوان خارج نطاق الفرع. يمكنك اختيار الاستلام من الفرع.']);
        }
        if ($net !== null && $net < Money::cents($p['minimum'])) {
            throw ValidationException::withMessages(['cart' => 'الحد الأدنى للتوصيل بعد الخصم '.$p['minimum'].' ر.س.']);
        }
        if ($meters <= $p['free_km'] * 1000 || ($net !== null && $p['free_above'] !== null && $net >= Money::cents($p['free_above']))) {
            return 0;
        }
        if ($meters <= $p['near_km'] * 1000) {
            return Money::cents($p['near_fee']);
        }
        $extra = max(0, (int) ceil(($meters - $p['far_km'] * 1000) / 1000));

        return Money::cents($p['far_fee']) + $extra * Money::cents($p['extra_fee']);
    }

    public static function locate(Branch $branch, mixed $lat, mixed $lng, ?int $net = null): array
    {
        if ($lat === null || $lng === null) {
            throw ValidationException::withMessages(['address_id' => 'أضف عنوانًا جديدًا وحدد موقعه على الخريطة لحساب التوصيل.']);
        }
        if ($branch->latitude === null || $branch->longitude === null || ! $branch->delivery_pricing) {
            throw ValidationException::withMessages(['branch_id' => 'تعذر حساب المسافة لهذا الفرع.']);
        }
        $lat = round((float) $lat, 7);
        $lng = round((float) $lng, 7);
        $district = self::district($lat, $lng);
        if ($district === null) {
            throw ValidationException::withMessages(['address_id' => 'الموقع خارج أحياء الرياض المشمولة. اختر موقعًا آخر أو استلم من الفرع.']);
        }
        $meters = self::meters($branch->latitude, $branch->longitude, $lat, $lng);
        $fee = self::fee($branch->delivery_pricing, $meters, $net);

        return ['district' => $district, 'distance_m' => (int) ceil($meters), 'delivery_fee' => Money::decimal($fee)];
    }
}
