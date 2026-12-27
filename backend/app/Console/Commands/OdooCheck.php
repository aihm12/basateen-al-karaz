<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Services\OdooCatalog;
use App\Services\OdooClient;
use App\Services\OdooException;
use Illuminate\Console\Command;

class OdooCheck extends Command
{
    protected $signature = 'odoo:check {--catalog : Check read permissions for products, prices and stock}';

    protected $description = 'Check Odoo JSON-2 credentials without writing any data';

    public function handle(OdooClient $client): int
    {
        try {
            $client->check();
            $this->info('نجح الاتصال بنظام Odoo. لم يتم تعديل أي بيانات.');
            if ($this->option('catalog')) {
                $this->line('فحص المستودعات');
                $catalog = new OdooCatalog($client);
                $options = $catalog->warehouseOptions();
                $locations = $options['warehouses'];
                if ($options['notice']) {
                    $this->warn($options['notice']);
                } else {
                    $this->line('عدد المستودعات: '.count($locations));
                }
                $branch = Branch::where('is_active', true)->when(config('odoo.branch_id'), fn ($q, $id) => $q->whereKey($id))->limit(2)->get();
                if (count($locations) <= 1 && $branch->count() === 1) {
                    $this->line('فحص الأصناف والأسعار ومعاينة المطابقة');
                    $preview = $catalog->preview($branch->first()->id, $locations[0]['id'] ?? 0);
                    $this->line('أصناف في صفحة المعاينة: '.count($preview['items']));
                    foreach (['type', 'status'] as $field) {
                        foreach (collect($preview['items'])->countBy($field) as $label => $count) {
                            $this->line($label.' = '.$count);
                        }
                    }
                    $this->line('سعر أكبر من صفر: '.collect($preview['items'])->where('price', '>', 0)->count());
                } else {
                    $this->warn('اختر فرعًا ومستودعًا من لوحة الإدارة لإكمال المعاينة.');
                }
            }

            return self::SUCCESS;
        } catch (OdooException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
