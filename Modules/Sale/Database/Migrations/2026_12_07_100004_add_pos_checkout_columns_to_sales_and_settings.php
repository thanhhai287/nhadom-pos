<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sales', 'client_uuid')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->uuid('client_uuid')->nullable()->unique()->after('reference');
            });
        }

        if (!Schema::hasColumn('sale_details', 'note')) {
            Schema::table('sale_details', function (Blueprint $table) {
                $table->text('note')->nullable()->after('product_tax_amount');
            });
        }

        if (!Schema::hasColumn('settings', 'allow_negative_stock')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->boolean('allow_negative_stock')->default(true)->after('company_address');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales', 'client_uuid')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropUnique(['client_uuid']);
                $table->dropColumn('client_uuid');
            });
        }

        if (Schema::hasColumn('sale_details', 'note')) {
            Schema::table('sale_details', function (Blueprint $table) {
                $table->dropColumn('note');
            });
        }

        if (Schema::hasColumn('settings', 'allow_negative_stock')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('allow_negative_stock');
            });
        }
    }
};
