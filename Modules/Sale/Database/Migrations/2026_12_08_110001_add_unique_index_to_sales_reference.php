<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * sales.reference is now derived from the inserted id (Sale::created hook), so it is unique by
 * construction. Enforce it in the database — but only when the existing data has no duplicates
 * (older MAX(id)+1 references may have collided under concurrency). If duplicates exist, the index
 * is skipped and a warning is logged; no data is modified.
 */
return new class extends Migration
{
    private const INDEX = 'sales_reference_unique';

    public function up(): void
    {
        if (!Schema::hasTable('sales') || $this->indexExists()) {
            return;
        }

        $duplicateCount = DB::table('sales')
            ->select('reference')
            ->groupBy('reference')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($duplicateCount > 0) {
            Log::warning('Skipped unique index on sales.reference: duplicate references exist.', [
                'duplicate_references' => $duplicateCount,
            ]);

            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->unique('reference', self::INDEX);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('sales') || !$this->indexExists()) {
            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique(self::INDEX);
        });
    }

    private function indexExists(): bool
    {
        return collect(Schema::getIndexes('sales'))
            ->contains(static fn (array $index): bool => $index['name'] === self::INDEX);
    }
};
