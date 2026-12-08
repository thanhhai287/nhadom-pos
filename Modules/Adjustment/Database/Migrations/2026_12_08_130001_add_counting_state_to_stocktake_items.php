<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Track whether each stocktake line was explicitly counted, when, and the system quantity at that moment.
 *
 * Balancing applies ONLY counted lines, as a delta:
 *   new_qty = current_qty + (counted_quantity - counted_system_quantity)
 * so sales/purchases between counting and balancing are preserved and uncounted (prefilled) lines are skipped.
 *
 * Backfill for existing data (safe defaults):
 * - Balanced/cancelled stocktakes: every line is marked counted (they were already applied / are locked history),
 *   counted_system_quantity = system_quantity.
 * - Draft stocktakes: a line is marked counted only when there is clear evidence of counting:
 *   counted_quantity differs from the prefilled system_quantity_initial AND is > 0
 *   (a 0 may be an untouched "count from zero" prefill). All other draft lines stay uncounted and must be
 *   re-confirmed by staff before balancing, so stale prefilled numbers can never overwrite stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('stocktake_items')) {
            return;
        }

        Schema::table('stocktake_items', function (Blueprint $table) {
            if (!Schema::hasColumn('stocktake_items', 'is_counted')) {
                $table->boolean('is_counted')->default(false)->after('counted_quantity');
            }
            if (!Schema::hasColumn('stocktake_items', 'counted_at')) {
                $table->dateTime('counted_at')->nullable()->after('is_counted');
            }
            if (!Schema::hasColumn('stocktake_items', 'counted_system_quantity')) {
                $table->integer('counted_system_quantity')->nullable()->after('counted_at');
            }
        });

        DB::table('stocktake_items')
            ->join('stocktakes', 'stocktakes.id', '=', 'stocktake_items.stocktake_id')
            ->where('stocktakes.status', '!=', 'draft')
            ->update([
                'stocktake_items.is_counted' => true,
                'stocktake_items.counted_at' => DB::raw('COALESCE(stocktakes.balanced_at, stocktakes.cancelled_at, stocktake_items.updated_at)'),
                'stocktake_items.counted_system_quantity' => DB::raw('stocktake_items.system_quantity'),
            ]);

        DB::table('stocktake_items')
            ->join('stocktakes', 'stocktakes.id', '=', 'stocktake_items.stocktake_id')
            ->where('stocktakes.status', 'draft')
            ->where('stocktake_items.counted_quantity', '>', 0)
            ->whereColumn('stocktake_items.counted_quantity', '!=', 'stocktake_items.system_quantity_initial')
            ->update([
                'stocktake_items.is_counted' => true,
                'stocktake_items.counted_at' => DB::raw('stocktake_items.updated_at'),
                'stocktake_items.counted_system_quantity' => DB::raw('stocktake_items.system_quantity'),
            ]);

        // Uncounted draft lines must not show a fake difference.
        DB::table('stocktake_items')
            ->join('stocktakes', 'stocktakes.id', '=', 'stocktake_items.stocktake_id')
            ->where('stocktakes.status', 'draft')
            ->where('stocktake_items.is_counted', false)
            ->update([
                'stocktake_items.difference_quantity' => 0,
                'stocktake_items.difference_value' => 0,
            ]);

        $draftIds = DB::table('stocktakes')->where('status', 'draft')->pluck('id');
        foreach ($draftIds as $draftId) {
            $agg = DB::table('stocktake_items')
                ->where('stocktake_id', $draftId)
                ->selectRaw('COUNT(*) as item_count, COALESCE(SUM(difference_quantity), 0) as diff_qty, COALESCE(SUM(difference_value), 0) as diff_val')
                ->first();

            DB::table('stocktakes')->where('id', $draftId)->update([
                'total_items' => (int) ($agg->item_count ?? 0),
                'total_difference_qty' => (int) ($agg->diff_qty ?? 0),
                'total_difference_value' => (int) ($agg->diff_val ?? 0),
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('stocktake_items')) {
            return;
        }

        Schema::table('stocktake_items', function (Blueprint $table) {
            foreach (['counted_system_quantity', 'counted_at', 'is_counted'] as $column) {
                if (Schema::hasColumn('stocktake_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
