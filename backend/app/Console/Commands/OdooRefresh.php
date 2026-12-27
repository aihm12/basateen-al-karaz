<?php

namespace App\Console\Commands;

use App\Services\OdooException;
use App\Services\OdooSync;
use Illuminate\Console\Command;

class OdooRefresh extends Command
{
    protected $signature = 'odoo:refresh';

    protected $description = 'Update prices, images, selling units and tracked stock of linked items';

    public function handle(OdooSync $sync): int
    {
        $groups = $sync->links()->select('branch_id', 'warehouse_id')->distinct()->get();
        if ($groups->isEmpty()) {
            $this->error('لا توجد أصناف مرتبطة بالنظام المحدد.');

            return self::FAILURE;
        }
        $failed = false;
        foreach ($groups as $group) {
            try {
                $stats = $sync->run($group->branch_id, $group->warehouse_id);
                $this->line(json_encode($stats));
                $failed = $failed || $stats['paused'] > 0 || $stats['image_errors'] > 0;
            } catch (OdooException $e) {
                $this->error($e->getMessage());
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
