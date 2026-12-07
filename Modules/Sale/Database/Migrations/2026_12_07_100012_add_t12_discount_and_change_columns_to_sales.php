<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sales', 'change_amount')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->bigInteger('change_amount')->default(0)->after('due_amount');
            });
        }

        Schema::table('sale_details', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_details', 'line_discount_type')) {
                $table->string('line_discount_type', 20)->nullable()->after('product_discount_type');
            }
            if (!Schema::hasColumn('sale_details', 'line_discount_percentage')) {
                $table->integer('line_discount_percentage')->default(0)->after('line_discount_type');
            }
            if (!Schema::hasColumn('sale_details', 'line_discount_amount')) {
                $table->bigInteger('line_discount_amount')->default(0)->after('line_discount_percentage');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales', 'change_amount')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropColumn('change_amount');
            });
        }

        $dropDetailCols = array_values(array_filter([
            Schema::hasColumn('sale_details', 'line_discount_amount') ? 'line_discount_amount' : null,
            Schema::hasColumn('sale_details', 'line_discount_percentage') ? 'line_discount_percentage' : null,
            Schema::hasColumn('sale_details', 'line_discount_type') ? 'line_discount_type' : null,
        ]));

        if (!empty($dropDetailCols)) {
            Schema::table('sale_details', function (Blueprint $table) use ($dropDetailCols) {
                $table->dropColumn($dropDetailCols);
            });
        }
    }
};
