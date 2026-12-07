<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipments')) {
            return;
        }

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id')->index('shipments_sale_id_idx');
            $table->string('provider', 30)->index('shipments_provider_idx');
            $table->string('tracking_code', 100)->nullable()->unique('shipments_tracking_code_unique');
            $table->string('status', 30)->default('pending')->index('shipments_status_idx');
            $table->bigInteger('shipping_fee')->default(0);
            $table->bigInteger('cod_amount')->default(0);
            $table->string('fee_payer', 20)->default('shop');
            $table->integer('weight_grams')->default(500);
            $table->string('receiver_name');
            $table->string('receiver_phone', 30);
            $table->string('receiver_address', 500);
            $table->text('note')->nullable();
            $table->dateTime('cod_reconciled_at')->nullable();
            $table->unsignedBigInteger('cash_voucher_id')->nullable()->index('shipments_cash_voucher_id_idx');
            $table->unsignedBigInteger('fee_voucher_id')->nullable()->index('shipments_fee_voucher_id_idx');
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->json('status_history')->nullable();
            $table->text('error_message')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->timestamps();

            $table->foreign('sale_id', 'shipments_sale_id_fk')
                ->references('id')
                ->on('sales')
                ->cascadeOnDelete();

            if (Schema::hasTable('cash_vouchers')) {
                $table->foreign('cash_voucher_id', 'shipments_cash_voucher_id_fk')
                    ->references('id')
                    ->on('cash_vouchers')
                    ->nullOnDelete();

                $table->foreign('fee_voucher_id', 'shipments_fee_voucher_id_fk')
                    ->references('id')
                    ->on('cash_vouchers')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
