<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'is_online')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('is_online')
                    ->default(false)
                    ->after('product_is_discount')
                    ->index('products_is_online_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'is_online')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex('products_is_online_idx');
                $table->dropColumn('is_online');
            });
        }
    }
};
