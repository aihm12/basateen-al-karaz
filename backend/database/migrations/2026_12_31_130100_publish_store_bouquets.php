<?php

use Database\Seeders\BouquetSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Install only in an existing store, never import demo data.
        if (DB::table('branches')->where('is_active', true)->exists()) {
            (new BouquetSeeder)->run();
        }
    }

    public function down(): void
    {
        // Historical order lines and references to variants must survive rollback.
        DB::table('products')->where('sku', 'BK-BOUQUET')->update(['is_active' => false]);
    }
};
