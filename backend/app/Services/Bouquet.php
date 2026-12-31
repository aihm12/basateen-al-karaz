<?php

namespace App\Services;

use App\Models\ProductVariant;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Bouquet
{
    public const SKU = 'BK-BOUQUET';

    public const SHAPES = ['layers' => 'هرم طبقات', 'spiral' => 'هرم حلزوني', 'tower' => 'برج مشكّل', 'box' => 'بوكس'];

    public const SIZES = ['s' => ['صغير', 4, 150], 'm' => ['وسط', 6, 250], 'l' => ['كبير', 9, 400]];

    private const TOPS = ['none' => 'بدون زينة', 'cherry' => 'كرزة', 'rings' => 'خواتم', 'card' => 'كرت'];

    private const FRUITS = ['strawberry' => 'فراولة', 'raspberry' => 'توت أحمر', 'blackberry' => 'توت أسود', 'blueberry' => 'توت أزرق', 'cherry' => 'كرز', 'gGrape' => 'عنب أخضر', 'rGrape' => 'عنب أحمر', 'bGrape' => 'عنب أسود', 'kiwi' => 'كيوي', 'mango' => 'مانجو', 'pineapple' => 'أناناس', 'watermelon' => 'بطيخ', 'melon' => 'شمام', 'dragon' => 'فاكهة التنين', 'papaya' => 'بابايا', 'orange' => 'برتقال', 'grapefruit' => 'جريب فروت', 'pomegranate' => 'رمان', 'rApple' => 'تفاح أحمر', 'gApple' => 'تفاح أخضر', 'sApple' => 'تفاح سكري', 'coconut' => 'جوز هند'];

    public static function details(ProductVariant $variant, ?array $data): ?array
    {
        if ($variant->product->sku !== self::SKU) {
            if ($data !== null) {
                throw ValidationException::withMessages(['bouquet' => 'اختر منتج الباقات لتخصيص الفواكه.']);
            }

            return null;
        }
        $v = Validator::make($data ?? [], [
            'shape' => ['required', 'string', Rule::in(array_keys(self::SHAPES))],
            'size' => ['required', 'string', Rule::in(array_keys(self::SIZES))],
            'fruits' => 'required|array|list|min:1|max:9',
            'fruits.*' => ['required', 'string', 'distinct:strict', Rule::in(array_keys(self::FRUITS))],
            'top' => ['required', 'string', Rule::in(array_keys(self::TOPS))],
            'card' => 'nullable|string|max:32|required_if:top,card|prohibited_unless:top,card',
            'occasion' => ['nullable', 'string', Rule::in(['ملكة', 'ضيافة', 'زيارة', 'تخرج', 'ميلاد', 'مولود', 'هدية', 'عزيمة'])],
        ])->validate();
        $expected = self::SKU.'-'.$v['shape'].'-'.$v['size'];
        if ($variant->sku !== $expected || count($v['fruits']) > self::SIZES[$v['size']][1]) {
            throw ValidationException::withMessages(['bouquet' => 'تحقق من الشكل والحجم وعدد أصناف الباقة.']);
        }
        $parts = [implode('، ', array_map(fn ($id) => self::FRUITS[$id], $v['fruits'])), self::TOPS[$v['top']]];
        if ($v['top'] === 'card') {
            $parts[] = '«'.$v['card'].'»';
        }
        if (! empty($v['occasion'])) {
            $parts[] = $v['occasion'];
        }
        $v['summary'] = implode(' · ', $parts);

        return $v;
    }
}
