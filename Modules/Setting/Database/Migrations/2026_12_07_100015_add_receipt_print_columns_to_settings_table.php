<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            if (!Schema::hasColumn('settings', 'receipt_paper_size')) {
                $table->string('receipt_paper_size', 10)->default('k80')->after('vietqr_template');
            }
            if (!Schema::hasColumn('settings', 'receipt_show_logo')) {
                $table->boolean('receipt_show_logo')->default(true)->after('receipt_paper_size');
            }
            if (!Schema::hasColumn('settings', 'receipt_show_address')) {
                $table->boolean('receipt_show_address')->default(true)->after('receipt_show_logo');
            }
            if (!Schema::hasColumn('settings', 'receipt_show_phone')) {
                $table->boolean('receipt_show_phone')->default(true)->after('receipt_show_address');
            }
            if (!Schema::hasColumn('settings', 'receipt_show_qr')) {
                $table->boolean('receipt_show_qr')->default(true)->after('receipt_show_phone');
            }
            if (!Schema::hasColumn('settings', 'receipt_auto_print')) {
                $table->boolean('receipt_auto_print')->default(false)->after('receipt_show_qr');
            }
            if (!Schema::hasColumn('settings', 'receipt_thank_you_message')) {
                $table->string('receipt_thank_you_message', 255)
                    ->nullable()
                    ->default('Cảm ơn quý khách và hẹn gặp lại!')
                    ->after('receipt_auto_print');
            }
        });
    }

    public function down(): void
    {
        $cols = array_values(array_filter([
            Schema::hasColumn('settings', 'receipt_thank_you_message') ? 'receipt_thank_you_message' : null,
            Schema::hasColumn('settings', 'receipt_auto_print') ? 'receipt_auto_print' : null,
            Schema::hasColumn('settings', 'receipt_show_qr') ? 'receipt_show_qr' : null,
            Schema::hasColumn('settings', 'receipt_show_phone') ? 'receipt_show_phone' : null,
            Schema::hasColumn('settings', 'receipt_show_address') ? 'receipt_show_address' : null,
            Schema::hasColumn('settings', 'receipt_show_logo') ? 'receipt_show_logo' : null,
            Schema::hasColumn('settings', 'receipt_paper_size') ? 'receipt_paper_size' : null,
        ]));

        if (!empty($cols)) {
            Schema::table('settings', function (Blueprint $table) use ($cols) {
                $table->dropColumn($cols);
            });
        }
    }
};
