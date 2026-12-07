<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_groups') && !Schema::hasColumn('customer_groups', 'auto_upgrade')) {
            Schema::table('customer_groups', function (Blueprint $table) {
                $table->boolean('auto_upgrade')->default(true)->after('min_spend');
            });
        }

        if (Schema::hasTable('settings')) {
            Schema::table('settings', function (Blueprint $table) {
                if (!Schema::hasColumn('settings', 'loyalty_enabled')) {
                    $table->boolean('loyalty_enabled')->default(true);
                }
                if (!Schema::hasColumn('settings', 'loyalty_earn_amount')) {
                    // Stored as BIGINT × 100: default 10,000 VND = 1 point => 1,000,000
                    $table->bigInteger('loyalty_earn_amount')->default(1000000);
                }
                if (!Schema::hasColumn('settings', 'loyalty_point_value')) {
                    // Stored as BIGINT × 100: default 1 point = 1,000 VND => 100,000
                    $table->bigInteger('loyalty_point_value')->default(100000);
                }
                if (!Schema::hasColumn('settings', 'loyalty_allow_on_discounted_orders')) {
                    $table->boolean('loyalty_allow_on_discounted_orders')->default(false);
                }
            });
        }

        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'points')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->integer('points')->default(0);
            });
        }

        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                if (!Schema::hasColumn('sales', 'points_earned')) {
                    $table->integer('points_earned')->default(0);
                }
                if (!Schema::hasColumn('sales', 'points_redeemed')) {
                    $table->integer('points_redeemed')->default(0);
                }
                if (!Schema::hasColumn('sales', 'points_redeemed_amount')) {
                    $table->bigInteger('points_redeemed_amount')->default(0);
                }
            });
        }

        if (!Schema::hasTable('loyalty_transactions')) {
            Schema::create('loyalty_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id');
                $table->string('type', 30);
                $table->integer('points');
                $table->integer('balance_before');
                $table->integer('balance_after');
                $table->string('reference_type')->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->foreign('customer_id', 'loyalty_transactions_customer_id_fk')
                    ->references('id')
                    ->on('customers')
                    ->cascadeOnDelete();

                $table->foreign('user_id', 'loyalty_transactions_user_id_fk')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();

                $table->index(['customer_id', 'type'], 'loyalty_transactions_customer_type_idx');
                $table->index(['reference_type', 'reference_id'], 'loyalty_transactions_reference_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_transactions');

        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                foreach (['points_redeemed_amount', 'points_redeemed', 'points_earned'] as $col) {
                    if (Schema::hasColumn('sales', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'points')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('points');
            });
        }

        if (Schema::hasTable('settings')) {
            Schema::table('settings', function (Blueprint $table) {
                foreach ([
                    'loyalty_allow_on_discounted_orders',
                    'loyalty_point_value',
                    'loyalty_earn_amount',
                    'loyalty_enabled',
                ] as $col) {
                    if (Schema::hasColumn('settings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('customer_groups') && Schema::hasColumn('customer_groups', 'auto_upgrade')) {
            Schema::table('customer_groups', function (Blueprint $table) {
                $table->dropColumn('auto_upgrade');
            });
        }
    }
};
