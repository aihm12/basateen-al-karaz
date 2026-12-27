<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odoo_product_links', function (Blueprint $t) {
            $t->id();
            $t->string('source', 64);
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('remote_id');
            $t->unsignedBigInteger('template_id');
            $t->unsignedBigInteger('unit_id');
            $t->unsignedBigInteger('tax_id');
            $t->string('remote_name');
            $t->foreignId('variant_id')->unique()->constrained('product_variants')->restrictOnDelete();
            $t->boolean('tracked');
            $t->string('issue')->nullable();
            $t->timestamp('synced_at');
            $t->unique(['source', 'company_id', 'remote_id'], 'odoo_unique_product');
        });
        Schema::create('odoo_quotations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $t->string('source', 64);
            $t->string('reference')->unique();
            $t->string('status');
            $t->unsignedBigInteger('remote_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odoo_quotations');
        Schema::dropIfExists('odoo_product_links');
    }
};
