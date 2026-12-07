<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sale_details', 'cost_price')) {
            Schema::table('sale_details', function (Blueprint $table) {
                $table->bigInteger('cost_price')->default(0)->after('unit_price');
            });

            // Safe backfill for pre-existing sale_details from current product_cost * unit_ratio
            if (Schema::hasTable('products')) {
                $hasUnitRatio = Schema::hasColumn('sale_details', 'unit_ratio');
                if ($hasUnitRatio) {
                    DB::statement('
                        UPDATE sale_details sd
                        INNER JOIN products p ON p.id = sd.product_id
                        SET sd.cost_price = COALESCE(p.product_cost, 0) * GREATEST(1, COALESCE(sd.unit_ratio, 1))
                        WHERE sd.cost_price = 0
                    ');
                } else {
                    DB::statement('
                        UPDATE sale_details sd
                        INNER JOIN products p ON p.id = sd.product_id
                        SET sd.cost_price = COALESCE(p.product_cost, 0)
                        WHERE sd.cost_price = 0
                    ');
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sale_details', 'cost_price')) {
            Schema::table('sale_details', function (Blueprint $table) {
                $table->dropColumn('cost_price');
            });
        }
    }
};
