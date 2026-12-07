<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sales')) {
            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'channel')) {
                $table->string('channel', 30)
                    ->default('pos')
                    ->after('reference')
                    ->index('sales_channel_idx');
            }

            if (!Schema::hasColumn('sales', 'public_order_token')) {
                $table->string('public_order_token', 64)
                    ->nullable()
                    ->after('channel')
                    ->unique('sales_public_order_token_unique');
            }

            if (!Schema::hasColumn('sales', 'shipping_receiver_name')) {
                $table->string('shipping_receiver_name')
                    ->nullable()
                    ->after('note');
            }

            if (!Schema::hasColumn('sales', 'shipping_receiver_phone')) {
                $table->string('shipping_receiver_phone', 30)
                    ->nullable()
                    ->after('shipping_receiver_name');
            }

            if (!Schema::hasColumn('sales', 'shipping_province_code')) {
                $table->string('shipping_province_code', 20)
                    ->nullable()
                    ->after('shipping_receiver_phone')
                    ->index('sales_shipping_province_code_idx');
            }

            if (!Schema::hasColumn('sales', 'shipping_ward_code')) {
                $table->string('shipping_ward_code', 20)
                    ->nullable()
                    ->after('shipping_province_code')
                    ->index('sales_shipping_ward_code_idx');
            }

            if (!Schema::hasColumn('sales', 'shipping_address_detail')) {
                $table->string('shipping_address_detail', 500)
                    ->nullable()
                    ->after('shipping_ward_code');
            }

            if (!Schema::hasColumn('sales', 'stock_deducted_at')) {
                $table->dateTime('stock_deducted_at')
                    ->nullable()
                    ->after('shipping_address_detail');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('sales')) {
            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            if (Schema::hasColumn('sales', 'stock_deducted_at')) {
                $table->dropColumn('stock_deducted_at');
            }
            if (Schema::hasColumn('sales', 'shipping_address_detail')) {
                $table->dropColumn('shipping_address_detail');
            }
            if (Schema::hasColumn('sales', 'shipping_ward_code')) {
                $table->dropIndex('sales_shipping_ward_code_idx');
                $table->dropColumn('shipping_ward_code');
            }
            if (Schema::hasColumn('sales', 'shipping_province_code')) {
                $table->dropIndex('sales_shipping_province_code_idx');
                $table->dropColumn('shipping_province_code');
            }
            if (Schema::hasColumn('sales', 'shipping_receiver_phone')) {
                $table->dropColumn('shipping_receiver_phone');
            }
            if (Schema::hasColumn('sales', 'shipping_receiver_name')) {
                $table->dropColumn('shipping_receiver_name');
            }
            if (Schema::hasColumn('sales', 'public_order_token')) {
                $table->dropUnique('sales_public_order_token_unique');
                $table->dropColumn('public_order_token');
            }
            if (Schema::hasColumn('sales', 'channel')) {
                $table->dropIndex('sales_channel_idx');
                $table->dropColumn('channel');
            }
        });
    }
};
