<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * bank_transactions.external_id was globally unique, but transaction ids are only unique per bank/webhook
 * provider (SePay, Casso, PayOS... each have their own id space). Replace it with a composite unique index
 * on (provider, external_id). Safe on a populated table: rows that are unique on external_id are
 * necessarily unique on (provider, external_id), and the composite index is created before the old one is dropped.
 */
return new class extends Migration
{
    private const OLD_INDEX = 'bank_transactions_external_id_unique';
    private const NEW_INDEX = 'bank_transactions_provider_external_id_unique';

    public function up(): void
    {
        if (!Schema::hasTable('bank_transactions')) {
            return;
        }

        if (!Schema::hasIndex('bank_transactions', self::NEW_INDEX)) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                $table->unique(['provider', 'external_id'], self::NEW_INDEX);
            });
        }

        if (Schema::hasIndex('bank_transactions', self::OLD_INDEX)) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                $table->dropUnique(self::OLD_INDEX);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('bank_transactions')) {
            return;
        }

        // NOTE: re-adding the global unique index fails if two providers share an external_id.
        if (!Schema::hasIndex('bank_transactions', self::OLD_INDEX)) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                $table->unique('external_id', self::OLD_INDEX);
            });
        }

        if (Schema::hasIndex('bank_transactions', self::NEW_INDEX)) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                $table->dropUnique(self::NEW_INDEX);
            });
        }
    }
};
