<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            if (!Schema::hasColumn('settings', 'vietqr_enabled')) {
                $table->boolean('vietqr_enabled')->default(true)->after('allow_negative_stock');
            }
            if (!Schema::hasColumn('settings', 'bank_bin')) {
                $table->string('bank_bin', 20)->nullable()->after('vietqr_enabled');
            }
            if (!Schema::hasColumn('settings', 'bank_short_name')) {
                $table->string('bank_short_name', 100)->nullable()->after('bank_bin');
            }
            if (!Schema::hasColumn('settings', 'bank_account_no')) {
                $table->string('bank_account_no', 50)->nullable()->after('bank_short_name');
            }
            if (!Schema::hasColumn('settings', 'bank_account_name')) {
                $table->string('bank_account_name', 150)->nullable()->after('bank_account_no');
            }
            if (!Schema::hasColumn('settings', 'vietqr_template')) {
                $table->string('vietqr_template', 30)->default('compact2')->after('bank_account_name');
            }
        });
    }

    public function down(): void
    {
        $cols = array_values(array_filter([
            Schema::hasColumn('settings', 'vietqr_template') ? 'vietqr_template' : null,
            Schema::hasColumn('settings', 'bank_account_name') ? 'bank_account_name' : null,
            Schema::hasColumn('settings', 'bank_account_no') ? 'bank_account_no' : null,
            Schema::hasColumn('settings', 'bank_short_name') ? 'bank_short_name' : null,
            Schema::hasColumn('settings', 'bank_bin') ? 'bank_bin' : null,
            Schema::hasColumn('settings', 'vietqr_enabled') ? 'vietqr_enabled' : null,
        ]));

        if (!empty($cols)) {
            Schema::table('settings', function (Blueprint $table) use ($cols) {
                $table->dropColumn($cols);
            });
        }
    }
};
