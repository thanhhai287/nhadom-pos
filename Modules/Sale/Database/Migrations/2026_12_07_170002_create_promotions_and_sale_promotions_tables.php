<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('promotions')) {
            Schema::create('promotions', function (Blueprint $table) {
                $table->id();
                $table->string('code', 80)->nullable()->unique();
                $table->string('name');
                $table->string('type', 40);
                $table->json('rules');
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->string('time_from', 10)->nullable();
                $table->string('time_to', 10)->nullable();
                $table->json('days_of_week')->nullable();
                $table->json('customer_group_ids')->nullable();
                $table->integer('usage_limit')->nullable();
                $table->integer('used_count')->default(0);
                $table->boolean('is_stackable')->default(false);
                $table->boolean('auto_apply')->default(true);
                $table->integer('priority')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'auto_apply', 'priority'], 'promotions_active_auto_priority_idx');
            });
        }

        if (!Schema::hasTable('sale_promotions')) {
            Schema::create('sale_promotions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sale_id');
                $table->unsignedBigInteger('promotion_id')->nullable();
                $table->unsignedBigInteger('voucher_id')->nullable();
                $table->string('name');
                $table->string('type', 40);
                $table->bigInteger('discount_amount')->default(0);
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->foreign('sale_id', 'sale_promotions_sale_id_fk')
                    ->references('id')
                    ->on('sales')
                    ->cascadeOnDelete();

                $table->foreign('promotion_id', 'sale_promotions_promotion_id_fk')
                    ->references('id')
                    ->on('promotions')
                    ->nullOnDelete();

                $table->index(['sale_id'], 'sale_promotions_sale_idx');
                $table->index(['voucher_id'], 'sale_promotions_voucher_idx');
            });
        }

        if (Schema::hasTable('sale_details')) {
            Schema::table('sale_details', function (Blueprint $table) {
                if (!Schema::hasColumn('sale_details', 'is_gift')) {
                    $table->boolean('is_gift')->default(false);
                }
                if (!Schema::hasColumn('sale_details', 'promotion_id')) {
                    $table->unsignedBigInteger('promotion_id')->nullable();
                    $table->foreign('promotion_id', 'sale_details_promotion_id_fk')
                        ->references('id')
                        ->on('promotions')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sale_details')) {
            Schema::table('sale_details', function (Blueprint $table) {
                if (Schema::hasColumn('sale_details', 'promotion_id')) {
                    $table->dropForeign('sale_details_promotion_id_fk');
                    $table->dropColumn('promotion_id');
                }
                if (Schema::hasColumn('sale_details', 'is_gift')) {
                    $table->dropColumn('is_gift');
                }
            });
        }

        Schema::dropIfExists('sale_promotions');
        Schema::dropIfExists('promotions');
    }
};
