<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchProductVariant;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

final class OdooCatalog
{
    public function __construct(private OdooClient $client) {}

    public function warehouseOptions(): array
    {
        try {
            $locations = $this->warehouses();
            if ($locations) {
                return ['warehouses' => $locations, 'notice' => null];
            }
            throw new OdooException('لم يعثر Odoo على مستودع متاح.', 404);
        } catch (OdooException $e) {
            if (config('odoo.warehouse_id') || ! in_array($e->getCode(), [403, 404], true)) {
                throw $e;
            }

            return ['warehouses' => [], 'notice' => $e->getMessage().' يمكنك معاينة الأصناف والأسعار دون المخزون.'];
        }
    }

    public function warehouses(): array
    {
        $company = config('odoo.company_id');
        $domain = $company > 0 ? [['company_id', '=', $company]] : [];
        if (config('odoo.warehouse_id') > 0) {
            $domain[] = ['id', '=', config('odoo.warehouse_id')];
        }

        return $this->client->search('stock.warehouse', $domain, ['id', 'name', 'company_id'], 100,
            $company > 0 ? ['allowed_company_ids' => [$company]] : []);
    }

    public function preview(int $branch, int $warehouse, int $after = 0, bool $newOnly = false): array
    {
        if ((config('odoo.branch_id') && config('odoo.branch_id') !== $branch) || ! Branch::whereKey($branch)->where('is_active', true)->exists()) {
            throw new OdooException('اختر فرعًا متاحًا للربط.');
        }
        $company = config('odoo.company_id');
        $location = ['id' => 0, 'name' => 'الأصناف والأسعار فقط'];
        $fields = ['id', 'display_name', 'default_code', 'lst_price', 'currency_id', 'uom_id', 'type'];
        if ($warehouse !== 0 || config('odoo.warehouse_id')) {
            $location = collect($this->warehouses())->firstWhere('id', $warehouse);
            $company = $location['company_id'][0] ?? null;
            if (! is_int($company) || $company < 1 || (config('odoo.company_id') && $company !== config('odoo.company_id'))) {
                throw new OdooException('المستودع غير متاح للشركة المختارة.');
            }
            $fields = [...$fields, 'free_qty', 'is_storable'];
        }
        $domain = [['sale_ok', '=', true], ['active', '=', true]];
        $context = [];
        if ($company) {
            $context['allowed_company_ids'] = [$company];
            $domain[] = ['company_id', 'in', [false, $company]];
        }
        if ($warehouse) {
            $context['warehouse_id'] = $warehouse;
        }
        if ($newOnly && $warehouse) {
            $after = max($after, config('odoo.new_after'));
            $known = DB::table('odoo_product_links')->where('source', $this->client->source())
                ->where('company_id', $company)->where('remote_id', '>', $after)->pluck('remote_id')->all();
            $domain[] = ['type', '=', 'consu'];
            if ($known) {
                $domain[] = ['id', 'not in', $known];
            }
        }
        $rows = $this->client->search('product.product', [...$domain, ['id', '>', $after]], $fields, 51, $context);
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        $codes = collect($rows)->pluck('default_code')->filter(fn ($v) => is_string($v) && trim($v) !== '')->uniqueStrict()->values()->all();
        $linked = $warehouse ? DB::table('odoo_product_links')->where('source', $this->client->source())->where('company_id', $company)
            ->where('branch_id', $branch)->where('warehouse_id', $warehouse)->whereIn('remote_id', array_column($rows, 'id'))->get()->keyBy('remote_id') : collect();
        $variants = ProductVariant::with('product')->whereIn('sku', $codes)->orWhereIn('id', $linked->pluck('variant_id'))->get()->keyBy('sku');
        $byId = $variants->keyBy('id');
        $stock = BranchProductVariant::where('branch_id', $branch)->whereIn('product_variant_id', $variants->modelKeys())->get()->keyBy('product_variant_id');
        // Check duplicates across pages, using only references received from Odoo.
        $references = $codes ? $this->client->search('product.product', [...$domain, ['default_code', 'in', $codes]], ['id', 'default_code'], 101, $context) : [];
        $byCode = collect($references)->groupBy('default_code');
        $items = [];
        foreach ($rows as $row) {
            $sku = is_string($row['default_code']) ? $row['default_code'] : '';
            $matches = $byCode->get($sku, collect());
            $valid = $sku !== '' && count($references) < 101 && $matches->count() === 1 && $matches->first()['id'] === $row['id'];
            $link = $linked->get($row['id']);
            $variant = $link ? $byId->get($link->variant_id) : ($valid ? $variants->get($sku) : null);
            $local = $variant ? $stock->get($variant->id) : null;
            $items[] = [
                'id' => $row['id'], 'sku' => $sku, 'name' => $row['display_name'],
                'linked' => (bool) $link,
                'price' => $row['lst_price'], 'currency' => $row['currency_id'][1] ?? '—',
                'free' => $warehouse && $row['is_storable'] ? $row['free_qty'] : null, 'unit' => $row['uom_id'][1] ?? '—',
                'type' => match ($row['type']) {
                    'consu' => 'سلعة', 'service' => 'خدمة', 'combo' => 'مجموعة', default => 'أخرى',
                },
                'local_name' => $variant ? $variant->product->name_ar.' · '.$variant->name_ar : null,
                'local_price' => $variant?->price, 'local_stock' => $local?->stock_quantity,
                'status' => match (true) {
                    $link !== null => $link->issue ?: 'مرتبط بالمعرّف',
                    trim($sku) === '' => 'بدون رمز',
                    ! $valid => 'رمز مكرر أو غير مؤكد',
                    ! $variant => 'غير موجود في المتجر',
                    ! $local => 'غير مربوط بالفرع',
                    default => 'تطابق الرمز',
                },
            ];
        }

        return ['items' => $items, 'next' => $more ? end($rows)['id'] : null, 'location' => $location, 'newOnly' => $newOnly];
    }
}
