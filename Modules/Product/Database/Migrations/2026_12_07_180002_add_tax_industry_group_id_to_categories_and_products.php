<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('categories') && !Schema::hasColumn('categories', 'tax_industry_group_id')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->unsignedBigInteger('tax_industry_group_id')->nullable()->after('category_name');
                $table->foreign('tax_industry_group_id')
                    ->references('id')
                    ->on('tax_industry_groups')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'tax_industry_group_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->unsignedBigInteger('tax_industry_group_id')->nullable()->after('category_id');
                $table->foreign('tax_industry_group_id')
                    ->references('id')
                    ->on('tax_industry_groups')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'tax_industry_group_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropForeign(['tax_industry_group_id']);
                $table->dropColumn('tax_industry_group_id');
            });
        }

        if (Schema::hasTable('categories') && Schema::hasColumn('categories', 'tax_industry_group_id')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropForeign(['tax_industry_group_id']);
                $table->dropColumn('tax_industry_group_id');
            });
        }
    }
};
