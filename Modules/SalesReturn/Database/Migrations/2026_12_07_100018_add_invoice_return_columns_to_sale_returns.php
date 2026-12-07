<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_returns', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_returns', 'sale_id')) {
                $table->unsignedBigInteger('sale_id')->nullable()->index()->after('reference');
                $table->foreign('sale_id')->references('id')->on('sales')->nullOnDelete();
            }
            if (!Schema::hasColumn('sale_returns', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable()->index()->after('customer_id');
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('sale_returns', 'cash_shift_id')) {
                $table->unsignedBigInteger('cash_shift_id')->nullable()->index()->after('user_id');
                $table->foreign('cash_shift_id')->references('id')->on('cash_shifts')->nullOnDelete();
            }
            if (!Schema::hasColumn('sale_returns', 'refund_method')) {
                $table->string('refund_method', 40)->nullable()->after('payment_method');
            }
            if (!Schema::hasColumn('sale_returns', 'reason')) {
                $table->text('reason')->nullable()->after('note');
            }
        });

        if (!Schema::hasColumn('sale_return_details', 'sale_detail_id')) {
            Schema::table('sale_return_details', function (Blueprint $table) {
                $table->unsignedBigInteger('sale_detail_id')->nullable()->index()->after('sale_return_id');
                $table->foreign('sale_detail_id')->references('id')->on('sale_details')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sale_return_details', 'sale_detail_id')) {
            Schema::table('sale_return_details', function (Blueprint $table) {
                $table->dropForeign(['sale_detail_id']);
                $table->dropIndex(['sale_detail_id']);
                $table->dropColumn('sale_detail_id');
            });
        }

        Schema::table('sale_returns', function (Blueprint $table) {
            foreach (['cash_shift_id', 'user_id', 'sale_id'] as $fkCol) {
                if (Schema::hasColumn('sale_returns', $fkCol)) {
                    $table->dropForeign([$fkCol]);
                    $table->dropIndex([$fkCol]);
                    $table->dropColumn($fkCol);
                }
            }

            $otherCols = array_values(array_filter([
                Schema::hasColumn('sale_returns', 'reason') ? 'reason' : null,
                Schema::hasColumn('sale_returns', 'refund_method') ? 'refund_method' : null,
            ]));
            if (!empty($otherCols)) {
                $table->dropColumn($otherCols);
            }
        });
    }
};
