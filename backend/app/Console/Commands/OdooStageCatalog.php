<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Category;
use App\Services\OdooClient;
use App\Services\OdooException;
use App\Services\OdooSync;
use Illuminate\Console\Command;

final class OdooStageCatalog extends Command
{
    protected $signature = 'odoo:stage-catalog {--apply : Import reviewed goods as inactive drafts}';

    protected $description = 'Preview or stage the reviewed Basateen assortment without copying local IDs, orders or customer data';

    public function handle(OdooClient $client, OdooSync $sync): int
    {
        $branch = config('odoo.branch_id');
        if (! $client->configured() || $client->source() !== hash('sha256', "https://najmsuhaill.odoo.com\n")
            || config('odoo.company_id') !== 1 || config('odoo.warehouse_id') !== 1 || config('odoo.quote_user_id') !== 6
            || ! $branch || ! Branch::whereKey($branch)->where('is_active', true)->exists()) {
            $this->error('راجع الاتصال وحساب الربط والفرع والشركة والمستودع.');

            return self::FAILURE;
        }
        $catalog = json_decode(file_get_contents(database_path('odoo-store.json')), true, flags: JSON_THROW_ON_ERROR);
        $links = $sync->links()->get()->keyBy('remote_id');
        $todo = [];
        $seen = [];
        $sections = [];
        foreach ($catalog as $name => $section) {
            $matches = Category::where('name_ar', $name)->get();
            if ($matches->count() > 1 || ($matches->isNotEmpty() && ! $matches->first()->is_active)) {
                $this->error('راجع القسم المكرر أو الموقوف قبل الاستيراد: '.$name);

                return self::FAILURE;
            }
            $sections[$name] = $matches->first()?->id;
            foreach ($section['products'] as $id => $label) {
                if (! is_int($id) || $id < 1 || isset($seen[$id]) || ! is_string($label) || trim($label) === ''
                    || ($links->has($id) && ! self::matches($label, $links[$id]->remote_name))) {
                    $this->error('راجع تطابق الأصناف قبل الاستيراد.');

                    return self::FAILURE;
                }
                $seen[$id] = true;
                if (! $links->has($id)) {
                    $todo[$id] = ['name' => $label, 'category' => $name];
                }
            }
        }
        $this->info('Reviewed: '.count($seen).' | Missing: '.count($todo).' | New sections: '.count(array_filter($sections, fn ($id) => ! $id)));
        if (! $this->option('apply') || ! $todo) {
            return self::SUCCESS;
        }

        try {
            $client->verifyQuoteUser();
            foreach ($sections as $name => $id) {
                if (! $id) {
                    $sections[$name] = Category::firstOrCreate(['name_ar' => $name], [
                        'name_en' => $catalog[$name]['english'], 'sort_order' => $catalog[$name]['position'], 'is_active' => true,
                    ])->id;
                }
            }
            $additions = array_map(fn ($item) => ['reviewed_name' => $item['name'], 'category' => $sections[$item['category']]], $todo);
            $stats = $sync->run($branch, 1, $additions, publish: false);
            $this->line(json_encode($stats));

            return $stats['image_errors'] ? self::FAILURE : self::SUCCESS;
        } catch (OdooException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private static function matches(string $reviewed, string $actual): bool
    {
        return $reviewed === $actual || $reviewed === 'sha256:'.hash('sha256', $actual);
    }
}
