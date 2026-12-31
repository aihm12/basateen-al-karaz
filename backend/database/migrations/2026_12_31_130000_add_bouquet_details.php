<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['cart_items', 'order_items'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('bouquet')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['cart_items', 'order_items'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('bouquet'));
        }
    }
};
