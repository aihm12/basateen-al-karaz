<?php

namespace App\Console\Commands;

use App\Services\OdooException;
use App\Services\OdooKeyRotation;
use Illuminate\Console\Command;

final class OdooRotateKey extends Command
{
    protected $signature = 'odoo:rotate-key {--initialize : Issue the first managed key now, leaving the manual key valid}';

    protected $description = 'Verify and renew the encrypted Odoo key seven days before expiry';

    public function handle(OdooKeyRotation $rotation): int
    {
        try {
            $result = $rotation->run($this->option('initialize'));
            $status = OdooKeyRotation::status();
            $this->info($result.' | expires '.$status['expires'].' | renewal '.$status['due'].' (Asia/Riyadh)');

            return self::SUCCESS;
        } catch (OdooException $error) {
            $this->error($error->getMessage().' ('.$error->getCode().')');

            return self::FAILURE;
        }
    }
}
