<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory history (stock card, stocktake lines, write-off lines) must never be wiped by deleting a product.
 * Switch their product_id foreign keys from CASCADE to RESTRICT.
 *
 * product_units / product_variants / price_list_items keep CASCADE: ProductController refuses to delete a
 * product that has any transaction history, so those rows only belong to a never-used product.
 */
return new class extends Migration
{
    /**
     * @var array<int, string>
     */
    private array $historyTables = ['stock_movements', 'stocktake_items', 'stock_write_off_items'];

    public function up(): void
    {
        foreach ($this->historyTables as $tableName) {
            $this->rebuildProductForeignKey($tableName, 'restrict');
        }
    }

    public function down(): void
    {
        foreach ($this->historyTables as $tableName) {
            $this->rebuildProductForeignKey($tableName, 'cascade');
        }
    }

    private function rebuildProductForeignKey(string $tableName, string $onDelete): void
    {
        if (!Schema::hasTable($tableName) || !Schema::hasColumn($tableName, 'product_id')) {
            return;
        }

        $constraintNames = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', $tableName)
            ->where('COLUMN_NAME', 'product_id')
            ->where('REFERENCED_TABLE_NAME', 'products')
            ->pluck('CONSTRAINT_NAME')
            ->unique()
            ->values()
            ->all();

        Schema::table($tableName, function (Blueprint $table) use ($constraintNames, $tableName, $onDelete) {
            foreach ($constraintNames as $name) {
                $table->dropForeign($name);
            }

            $foreign = $table->foreign('product_id', $tableName . '_product_id_foreign')
                ->references('id')
                ->on('products');

            if ($onDelete === 'restrict') {
                $foreign->restrictOnDelete();
            } else {
                $foreign->cascadeOnDelete();
            }
        });
    }
};
