<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'product_barcode')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('product_barcode')->nullable()->after('product_code');
                $table->index('product_barcode', 'products_product_barcode_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'product_barcode')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex('products_product_barcode_index');
                $table->dropColumn('product_barcode');
            });
        }
    }
};
