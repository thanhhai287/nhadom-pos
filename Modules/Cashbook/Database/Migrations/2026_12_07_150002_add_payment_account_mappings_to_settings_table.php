<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->unsignedBigInteger('cash_account_cash_id')->nullable()->after('costing_method');
            $table->unsignedBigInteger('cash_account_bank_transfer_id')->nullable()->after('cash_account_cash_id');
            $table->unsignedBigInteger('cash_account_card_id')->nullable()->after('cash_account_bank_transfer_id');
            $table->unsignedBigInteger('cash_account_ewallet_id')->nullable()->after('cash_account_card_id');

            $table->foreign('cash_account_cash_id', 'settings_ca_cash_fk')
                ->references('id')->on('cash_accounts')->nullOnDelete();
            $table->foreign('cash_account_bank_transfer_id', 'settings_ca_bank_fk')
                ->references('id')->on('cash_accounts')->nullOnDelete();
            $table->foreign('cash_account_card_id', 'settings_ca_card_fk')
                ->references('id')->on('cash_accounts')->nullOnDelete();
            $table->foreign('cash_account_ewallet_id', 'settings_ca_ewallet_fk')
                ->references('id')->on('cash_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropForeign('settings_ca_cash_fk');
            $table->dropForeign('settings_ca_bank_fk');
            $table->dropForeign('settings_ca_card_fk');
            $table->dropForeign('settings_ca_ewallet_fk');

            $table->dropColumn([
                'cash_account_cash_id',
                'cash_account_bank_transfer_id',
                'cash_account_card_id',
                'cash_account_ewallet_id',
            ]);
        });
    }
};
