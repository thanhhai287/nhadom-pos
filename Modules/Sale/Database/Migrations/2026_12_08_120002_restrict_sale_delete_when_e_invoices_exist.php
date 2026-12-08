<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * e_invoices.sale_id was ON DELETE CASCADE: deleting a sale silently deleted its (legal) e-invoices.
 * Switch it to ON DELETE RESTRICT so the database refuses to delete a sale that has e-invoice records.
 * Safe on a populated table: only the FK action changes, no data is touched (existing rows already satisfy the FK).
 */
return new class extends Migration
{
    private const FOREIGN_KEY = 'e_invoices_sale_id_foreign';

    public function up(): void
    {
        $this->replaceForeignKey('restrict');
    }

    public function down(): void
    {
        $this->replaceForeignKey('cascade');
    }

    private function replaceForeignKey(string $onDelete): void
    {
        if (!Schema::hasTable('e_invoices') || !Schema::hasTable('sales')) {
            return;
        }

        $hasForeignKey = collect(Schema::getForeignKeys('e_invoices'))
            ->contains(static fn (array $fk): bool => $fk['name'] === self::FOREIGN_KEY);

        Schema::table('e_invoices', function (Blueprint $table) use ($hasForeignKey, $onDelete) {
            if ($hasForeignKey) {
                $table->dropForeign(self::FOREIGN_KEY);
            }

            $table->foreign('sale_id', self::FOREIGN_KEY)
                ->references('id')
                ->on('sales')
                ->onDelete($onDelete);
        });
    }
};
