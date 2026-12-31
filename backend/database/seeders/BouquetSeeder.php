<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\BranchProductVariant;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Bouquet;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BouquetSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $category = Category::firstOrCreate(['name_ar' => 'تقاطيع الفواكه'], [
                'name_en' => 'Fruit cuts', 'sort_order' => 4, 'image' => '/images/catalog/fruit-box.png',
            ]);
            $product = Product::firstOrCreate(['sku' => Bouquet::SKU], [
                'category_id' => $category->id, 'name_ar' => 'باقة فواكه حسب اختيارك', 'name_en' => 'Custom fruit bouquet',
                'description_ar' => 'اختر الشكل والحجم والفواكه وزيّن باقتك.', 'main_image' => '/images/catalog/fruit-box.png',
                'tax_rate' => 15,
            ]);
            $branches = Branch::where('is_active', true)->pluck('id');
            foreach (Bouquet::SHAPES as $shape => $title) {
                foreach (Bouquet::SIZES as $size => [$label, $limit, $price]) {
                    $variant = ProductVariant::firstOrCreate(['sku' => Bouquet::SKU.'-'.$shape.'-'.$size], [
                        'product_id' => $product->id, 'name_ar' => $title.' · '.$label,
                        'name_en' => $shape.' '.$size, 'price' => $price,
                        'is_default' => $shape === 'layers' && $size === 's',
                    ]);
                    foreach ($branches as $branch) {
                        BranchProductVariant::firstOrCreate(['branch_id' => $branch, 'product_variant_id' => $variant->id]);
                    }
                }
            }
        });
    }
}
