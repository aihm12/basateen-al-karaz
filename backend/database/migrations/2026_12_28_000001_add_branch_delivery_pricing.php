<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', fn (Blueprint $table) => $table->json('delivery_pricing')->nullable());
        DB::table('branches')->where('id', 1)->whereNull('latitude')->whereNull('longitude')
            ->where('name', 'like', '%بساتين الكرز%')->update([
                'latitude' => 24.801834, 'longitude' => 46.5929671,
                'address' => 'حي الملقا، الرياض',
                'delivery_pricing' => json_encode([
                    'free_km' => 2, 'near_km' => 5, 'near_fee' => 7,
                    'far_km' => 10, 'far_fee' => 12, 'extra_fee' => 1,
                    'minimum' => 50, 'free_above' => 150, 'max_km' => null,
                ]),
            ]);
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('delivery_pricing'));
    }
};
