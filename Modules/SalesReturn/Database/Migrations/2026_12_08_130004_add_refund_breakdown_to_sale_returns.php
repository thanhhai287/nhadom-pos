<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How an invoice-linked sale return was settled with the customer:
 * - due_reduction_amount: part of the return value that reduced the original sale's remaining debt (×100)
 * - points_restored / points_restored_amount: loyalty points given back (count, and value ×100)
 * The cash/bank part is the sum of the return's sale_return_payments.
 * Existing rows default to 0 (they were settled fully in cash/bank or via the old "Debt Credit" path).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_returns', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_returns', 'due_reduction_amount')) {
                $table->bigInteger('due_reduction_amount')->default(0)->after('due_amount');
            }
            if (!Schema::hasColumn('sale_returns', 'points_restored')) {
                $table->integer('points_restored')->default(0)->after('due_reduction_amount');
            }
            if (!Schema::hasColumn('sale_returns', 'points_restored_amount')) {
                $table->bigInteger('points_restored_amount')->default(0)->after('points_restored');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sale_returns', function (Blueprint $table) {
            foreach (['points_restored_amount', 'points_restored', 'due_reduction_amount'] as $column) {
                if (Schema::hasColumn('sale_returns', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
