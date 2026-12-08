<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data fix for products.product_discount_amount.
 *
 * Before T03 the column existed on production databases WITHOUT a migration, as INT holding whole VND
 * (no mutator). T03 introduced a set/get mutator that stores ×100, but its migration (2026_12_07_100002)
 * skipped the column when it already existed, so legacy rows were never converted and are now read as /100.
 *
 * Detection: a column created by the T03 migration is BIGINT. Any other type (INT, DECIMAL, ...) is the
 * legacy raw-VND column -> widen to BIGINT, then multiply the stored values by 100.
 * Idempotent: once the column is BIGINT this migration does nothing (fresh installs / dev DB are no-ops).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('products') || !Schema::hasColumn('products', 'product_discount_amount')) {
            return;
        }

        $dataType = strtolower((string) DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', 'products')
            ->where('COLUMN_NAME', 'product_discount_amount')
            ->value('DATA_TYPE'));

        if ($dataType === '' || $dataType === 'bigint') {
            return;
        }

        // Crash-safe conversion (each step can be re-run; only the final single ALTER switches layouts):
        // 1) add a BIGINT staging column, 2) fill it with ROUND(raw VND) × 100,
        // 3) drop the legacy column and rename the staging column in ONE ALTER statement (atomic in MySQL 8).
        // If the run stops before step 3, the legacy column is still non-BIGINT and the next run starts over.
        $tmp = 'product_discount_amount_cents_tmp';
        if (!Schema::hasColumn('products', $tmp)) {
            DB::statement("ALTER TABLE products ADD COLUMN {$tmp} BIGINT NOT NULL DEFAULT 0 AFTER product_discount_amount");
        }
        DB::statement("UPDATE products SET {$tmp} = ROUND(COALESCE(product_discount_amount, 0)) * 100");
        DB::statement("ALTER TABLE products DROP COLUMN product_discount_amount, RENAME COLUMN {$tmp} TO product_discount_amount");
    }

    public function down(): void
    {
        // Irreversible data fix: the legacy INT/raw-VND layout is not restored (the application only
        // understands the ×100 BIGINT layout since T03).
    }
};
