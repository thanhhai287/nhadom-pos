<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vouchers')) {
            Schema::create('vouchers', function (Blueprint $table) {
                $table->id();
                $table->string('code', 80)->unique();
                $table->string('name');
                $table->string('discount_type', 20);
                // BIGINT × 100 when discount_type = 'amount', or integer 1..100 when discount_type = 'percent'
                $table->bigInteger('discount_value');
                $table->bigInteger('max_discount_amount')->nullable();
                $table->bigInteger('min_order_amount')->default(0);
                $table->integer('usage_limit_total')->nullable();
                $table->integer('usage_limit_per_customer')->nullable();
                $table->integer('used_count')->default(0);
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->boolean('is_stackable')->default(true);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'ends_at'], 'vouchers_active_ends_idx');
            });
        }

        if (!Schema::hasTable('voucher_usages')) {
            Schema::create('voucher_usages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('voucher_id');
                $table->unsignedBigInteger('sale_id');
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->bigInteger('discount_amount')->default(0);
                $table->dateTime('used_at');

                $table->foreign('voucher_id', 'voucher_usages_voucher_id_fk')
                    ->references('id')
                    ->on('vouchers')
                    ->cascadeOnDelete();

                $table->foreign('sale_id', 'voucher_usages_sale_id_fk')
                    ->references('id')
                    ->on('sales')
                    ->cascadeOnDelete();

                $table->foreign('customer_id', 'voucher_usages_customer_id_fk')
                    ->references('id')
                    ->on('customers')
                    ->nullOnDelete();

                $table->index(['voucher_id', 'customer_id'], 'voucher_usages_voucher_customer_idx');
                $table->index(['sale_id'], 'voucher_usages_sale_idx');
            });
        }

        if (Schema::hasTable('sale_promotions') && Schema::hasColumn('sale_promotions', 'voucher_id')) {
            Schema::table('sale_promotions', function (Blueprint $table) {
                $table->foreign('voucher_id', 'sale_promotions_voucher_id_fk')
                    ->references('id')
                    ->on('vouchers')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sale_promotions') && Schema::hasColumn('sale_promotions', 'voucher_id')) {
            Schema::table('sale_promotions', function (Blueprint $table) {
                $table->dropForeign('sale_promotions_voucher_id_fk');
            });
        }

        Schema::dropIfExists('voucher_usages');
        Schema::dropIfExists('vouchers');
    }
};
