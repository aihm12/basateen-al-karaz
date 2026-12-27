<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchProductVariant;
use App\Models\Category;
use App\Models\IntegrationLog;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class OdooSync
{
    public function __construct(private OdooClient $client, private OdooCatalog $catalog, private OdooImages $images) {}

    public function links()
    {
        return DB::table('odoo_product_links')->where('source', $this->client->source())
            ->when(config('odoo.company_id'), fn ($q, $v) => $q->where('company_id', $v))
            ->when(config('odoo.branch_id'), fn ($q, $v) => $q->where('odoo_product_links.branch_id', $v))
            ->when(config('odoo.warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v));
    }

    private function pendingKey(int $branch, int $warehouse): string
    {
        return 'odoo:new:'.$this->client->source().':'.$branch.':'.$warehouse.':'.config('odoo.new_after');
    }

    public function pendingCount(int $branch, int $warehouse): ?int
    {
        return Cache::get($this->pendingKey($branch, $warehouse));
    }

    // Discover new goods without publishing unclassified goods from other company activities.
    private function discover(int $branch, int $warehouse): void
    {
        if (! config('odoo.new_after')) {
            return;
        }
        $key = $this->pendingKey($branch, $warehouse);
        try {
            $page = $this->catalog->preview($branch, $warehouse, newOnly: true);
            Cache::put($key, count($page['items']) + (int) (bool) $page['next'], now()->addMinutes(35));
        } catch (OdooException) {
            // A preview outage must not invalidate a completed price refresh.
            Cache::forget($key);
        }
    }

    public function run(int $branch, int $warehouse, array $additions = [], bool $publish = false, ?int $staff = null): array
    {
        $lock = Cache::lock('odoo:import:'.$this->client->source(), 600);
        if (! $lock->get()) {
            throw new OdooException('هناك مزامنة قيد التنفيذ. انتظر انتهاءها.');
        }
        try {
            $stats = $this->synchronize($branch, $warehouse, $additions, $publish, $staff);
            $this->discover($branch, $warehouse);

            return $stats;
        } finally {
            $lock->release();
        }
    }

    private function synchronize(int $branch, int $warehouse, array $additions, bool $publish, ?int $staff): array
    {
        if (($publish && ! app()->isLocal()) || (config('odoo.branch_id') && config('odoo.branch_id') !== $branch)
            || ! Branch::whereKey($branch)->where('is_active', true)->exists()) {
            throw new OdooException('راجع الفرع وبيئة النشر.');
        }
        $location = collect($this->catalog->warehouses())->firstWhere('id', $warehouse);
        $company = $location['company_id'][0] ?? null;
        if (! $warehouse || ! is_int($company) || $company < 1 || (config('odoo.company_id') && $company !== config('odoo.company_id'))) {
            throw new OdooException('تعذر التحقق من المستودع والشركة.');
        }
        $scope = ['source' => $this->client->source(), 'company_id' => $company, 'warehouse_id' => $warehouse, 'branch_id' => $branch];
        $links = $this->links()->where($scope)->get()->keyBy('remote_id');
        $ids = $additions ? array_keys($additions) : $links->keys()->all();
        if (! $ids) {
            throw new OdooException('لا توجد أصناف مرتبطة بهذا الفرع والمستودع.');
        }
        if ($additions && $this->links()->where('company_id', $company)->whereIn('remote_id', $ids)->exists()) {
            throw new OdooException('أحد الأصناف مرتبط مسبقًا. حدّث الصفحة.');
        }
        $context = ['allowed_company_ids' => [$company], 'warehouse_id' => $warehouse];
        $rows = collect();
        foreach (array_chunk($ids, 100) as $chunk) {
            $page = $this->client->search('product.product', [
                ['company_id', 'in', [false, $company]], ['sale_ok', '=', true], ['active', '=', true], ['id', 'in', $chunk],
            ], ['id', 'display_name', 'product_tmpl_id', 'company_id', 'currency_id', 'uom_id', 'lst_price', 'taxes_id', 'type', 'is_storable', 'free_qty', 'write_date'], count($chunk), $context);
            foreach ($page as $row) {
                if (! in_array($row['id'], $chunk, true) || $rows->has($row['id'])) {
                    throw new OdooException('أعاد Odoo معرّفات غير متوقعة.');
                }
                $rows->put($row['id'], $row);
            }
        }
        $photos = $this->images->fetch($this->client, $rows, $context);
        $rows = $rows->map(fn ($row) => $row + ['photo' => $photos[$row['id']]]);
        $taxes = $rows->pluck('taxes_id')->flatten()->unique()->values()->all();
        $rates = $taxes ? collect($this->client->search('account.tax', [['id', 'in', $taxes], ['company_id', '=', $company]], ['id', 'amount', 'amount_type', 'price_include', 'type_tax_use'], count($taxes), $context))->keyBy('id') : collect();

        $kgCategories = config('odoo.kg_categories');
        if (OdooKeyStore::database()) {
            // A fresh deployment can assign different category IDs from the preview.
            $catalog = json_decode(file_get_contents(database_path('odoo-store.json')), true, flags: JSON_THROW_ON_ERROR);
            $names = array_keys(array_filter($catalog, fn ($section) => $section['kg']));
            $kgCategories = Category::whereIn('name_ar', $names)->pluck('id')->all();
        }

        return DB::transaction(function () use ($rows, $scope, $links, $ids, $additions, $publish, $rates, $staff, $branch, $kgCategories) {
            $stats = ['created' => 0, 'refreshed' => 0, 'paused' => 0, 'tracked' => 0, 'images' => 0, 'image_errors' => 0];
            foreach ($ids as $id) {
                $r = $rows->get($id);
                $link = $links->get($id);
                $choice = $additions[$id] ?? null;
                $tax = $rates->get($r['taxes_id'][0] ?? 0);
                $issue = $this->issue($r, $tax, $scope['company_id'], $link);
                if ($choice) {
                    $reviewed = $choice['reviewed_name'] ?? null;
                    $actual = $r['display_name'] ?? '';
                    $matches = $reviewed === null ? $actual === $choice['name']
                        : ($reviewed === $actual || $reviewed === 'sha256:'.hash('sha256', $actual));
                    if ($issue || ! $matches) {
                        throw new OdooException('توقّف الاستيراد عند الصنف رقم '.$id.'، '.($issue ?: 'تغيّر الاسم. أعد المعاينة.'));
                    }
                    $link = $this->create($scope, $r, $choice, $tax, $publish);
                    $stats['created']++;
                }
                $variant = ProductVariant::whereKey($link->variant_id)->lockForUpdate()->firstOrFail();
                $stock = BranchProductVariant::where('branch_id', $branch)->where('product_variant_id', $variant->id)->lockForUpdate()->firstOrFail();
                if ($issue) {
                    $stock->update(['is_available' => false]);
                    DB::table('odoo_product_links')->where('id', $link->id)->update(['issue' => $issue]);
                    $stats['paused']++;

                    continue;
                }
                if (! $choice) {
                    $stats['refreshed']++;
                }
                $product = Product::whereKey($variant->product_id)->lockForUpdate()->firstOrFail();
                $changes = ['price' => Money::decimal((int) round($r['lst_price'] * 100))];
                $unit = $r['uom_id'][1] ?? '';
                $generic = in_array($unit, ['Units', 'Unit', 'وحدات', 'وحدة'], true);
                if (in_array($unit, ['kg', 'كجم', 'كيلو'], true) || ($generic && in_array($product->category_id, $kgCategories, true))) {
                    // One unit in the company's catalog represents one whole kilo. Retain its real Odoo UoM on quotations.
                    $changes += ['name_ar' => '1 كيلو', 'name_en' => '1 kg', 'weight' => 1, 'weight_unit' => 'kg'];
                } elseif ($generic && $variant->name_ar === '1 كيلو' && $variant->name_en === '1 kg') {
                    $changes += ['name_ar' => 'وحدة', 'name_en' => $unit, 'weight' => null, 'weight_unit' => null];
                }
                $variant->update($changes);
                if ($r['photo'] === false) {
                    $stats['image_errors']++;
                } elseif ($this->images->apply($product, $r['photo'])) {
                    $stats['images']++;
                }
                if ($r['is_storable']) {
                    $stats['tracked']++;
                    // Open online orders have not yet reserved inventory in Odoo (quotations only).
                    $reserved = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
                        ->where('orders.branch_id', $branch)->where('variant_id', $variant->id)
                        ->whereNotIn('orders.status', ['cancelled', 'delivered'])->sum('order_items.quantity');
                    $stock->update(['stock_quantity' => max(0, (int) floor($r['free_qty']) - $reserved)]);
                }
                DB::table('odoo_product_links')->where('id', $link->id)->update([
                    'synced_at' => now(), 'tracked' => $r['is_storable'], 'issue' => null,
                ]);
            }
            IntegrationLog::create(['provider' => 'odoo', 'direction' => 'in', 'action' => $additions ? 'import' : 'refresh',
                'request' => $scope + ['staff_id' => $staff], 'response' => $stats, 'status' => ($stats['paused'] || $stats['image_errors']) ? 'review' : 'success', 'attempts' => 1]);

            return $stats;
        }, 3);
    }

    private function issue(?array $r, ?array $tax, int $company, ?object $link): ?string
    {
        if (! $r || $r['type'] !== 'consu' || ($r['company_id'] !== false && ($r['company_id'][0] ?? null) !== $company)) {
            return 'السلعة غير متاحة في الشركة.';
        }
        if (trim($r['display_name']) === '' || mb_strlen($r['display_name']) > 255 || empty($r['product_tmpl_id'][0]) || empty($r['uom_id'][0])) {
            return 'راجع اسم السلعة ووحدتها.';
        }
        if ($link && ($link->remote_name !== $r['display_name'] || $link->template_id !== $r['product_tmpl_id'][0] || $link->unit_id !== $r['uom_id'][0])) {
            return 'تغيّر اسم الصنف أو هويته أو وحدة بيعه.';
        }
        if (($r['currency_id'][1] ?? null) !== 'SAR' || ! is_numeric($r['lst_price']) || $r['lst_price'] <= 0 || $r['lst_price'] > 999999.99 || abs(round($r['lst_price'], 2) - $r['lst_price']) > 0.000001) {
            return 'راجع العملة وسعر البيع.';
        }
        if (count($r['taxes_id']) !== 1 || ! $tax || $tax['type_tax_use'] !== 'sale' || $tax['amount_type'] !== 'percent' || ! $tax['price_include'] || (float) $tax['amount'] !== 15.0 || ($link && $link->tax_id !== $tax['id'])) {
            return 'تحتاج ضريبة البيع لمراجعة. يدعم الربط الحالي سعرًا شاملًا لضريبة 15٪.';
        }
        if (! is_bool($r['is_storable']) || ($link?->tracked && ! $r['is_storable']) || ($r['is_storable'] && (! is_numeric($r['free_qty']) || $r['free_qty'] > 1000000))) {
            return 'راجع إعداد تتبّع المخزون.';
        }

        return null;
    }

    private function create(array $scope, array $r, array $choice, array $tax, bool $publish): object
    {
        $category = Category::whereKey($choice['category'])->where('is_active', true)->first();
        if (! $category) {
            throw new OdooException('اختر قسمًا نشطًا للمنتج.');
        }
        $sku = 'OD-'.substr($scope['source'], 0, 10).'-'.$scope['company_id'].'-'.$r['id'];
        $label = match ($r['uom_id'][1]) {
            'Units','Unit','وحدات','وحدة' => 'وحدة',default => $r['uom_id'][1]
        };
        $product = Product::create(['category_id' => $category->id, 'sku' => $sku, 'name_ar' => $r['display_name'], 'name_en' => $r['display_name'],
            'is_active' => $publish, 'tax_rate' => $tax['amount'], 'main_image' => $choice['image'] ?? null]);
        $variant = $product->variants()->create(['sku' => $sku, 'name_ar' => $label, 'name_en' => $r['uom_id'][1],
            'price' => $r['lst_price'], 'is_default' => true, 'is_active' => true]);
        BranchProductVariant::create(['branch_id' => $scope['branch_id'], 'product_variant_id' => $variant->id, 'is_available' => true, 'stock_quantity' => null]);
        $id = DB::table('odoo_product_links')->insertGetId($scope + ['remote_id' => $r['id'], 'variant_id' => $variant->id,
            'remote_name' => $r['display_name'], 'template_id' => $r['product_tmpl_id'][0], 'unit_id' => $r['uom_id'][0],
            'tax_id' => $tax['id'], 'tracked' => $r['is_storable'], 'synced_at' => now()]);

        return (object) ['id' => $id, 'variant_id' => $variant->id];
    }
}
