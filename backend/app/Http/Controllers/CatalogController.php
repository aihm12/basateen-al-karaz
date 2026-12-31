<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Services\DeliveryHours;
use App\Services\Bouquet;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories()
    {
        return response()->json(['data' => Category::where('is_active', true)
            ->whereHas('products', fn ($query) => $query->where('is_active', true)
                ->when(!request()->is('store-api/*'), fn ($q) => $q->where('sku', '!=', Bouquet::SKU)))
            ->orderBy('sort_order')->get()]);
    }

    private function productsQuery()
    {
        return Product::where('is_active', true)
            ->when(!request()->is('store-api/*'), fn ($q) => $q->where('sku', '!=', Bouquet::SKU))
            ->whereHas('category', fn ($q) => $q->where('is_active', true))->with(['category', 'images', 'variants' => fn ($q) => $q->where('is_active', true), 'optionGroups.values' => fn ($q) => $q->where('is_active', true)]);
    }

    public function products(Request $r)
    {
        $d = $r->validate(['category_id' => 'nullable|integer|exists:categories,id', 'search' => 'nullable|string|max:100', 'per_page' => 'nullable|integer|min:1|max:50']);

        return $this->productsQuery()->when($d['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))->when($d['search'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('name_ar', 'like', '%'.$term.'%')->orWhere('name_en', 'like', '%'.$term.'%')))->orderBy('id')->paginate($d['per_page'] ?? 20);
    }

    public function product(int $id)
    {
        return response()->json(['data' => $this->productsQuery()->findOrFail($id)]);
    }

    public function branches()
    {
        $hours = DeliveryHours::status();
        $branches = Branch::where('is_active', true)
            ->with(['deliveryZones' => fn ($q) => $q->where('is_active', true)])->get();
        foreach ($branches as $branch) {
            $branch->immediate_delivery = $hours;
            if ($branch->delivery_pricing) {
                $branch->setRelation('deliveryZones', collect());
            }
        }

        return response()->json(['data' => $branches])->header('Cache-Control', 'no-store');
    }

    public function slots()
    {
        // Legacy builds must not offer appointments the store no longer accepts.
        return response()->json(['data' => [], 'message' => 'التوصيل فوري. استخدم النسخة المحدّثة لطلب التوصيل.']);
    }
}
