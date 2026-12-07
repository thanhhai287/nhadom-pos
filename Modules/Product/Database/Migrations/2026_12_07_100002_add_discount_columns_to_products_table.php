<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'product_is_discount')) {
            Schema::table('products', function (Blueprint $table) {
                $table->tinyInteger('product_is_discount')->default(0)->after('product_price');
            });
        }

        if (!Schema::hasColumn('products', 'product_discount_percentage')) {
            Schema::table('products', function (Blueprint $table) {
                $table->integer('product_discount_percentage')->default(0)->after('product_is_discount');
            });
        }

        if (!Schema::hasColumn('products', 'product_discount_amount')) {
            Schema::table('products', function (Blueprint $table) {
                $table->bigInteger('product_discount_amount')->default(0)->after('product_discount_percentage');
            });
        }
    }

    public function down(): void
    {
        $columnsToDrop = [];

        foreach (['product_is_discount', 'product_discount_percentage', 'product_discount_amount'] as $column) {
            if (Schema::hasColumn('products', $column)) {
                $columnsToDrop[] = $column;
            }
        }

        if (!empty($columnsToDrop)) {
            Schema::table('products', function (Blueprint $table) use ($columnsToDrop) {
                $table->dropColumn($columnsToDrop);
            });
        }
    }
};
