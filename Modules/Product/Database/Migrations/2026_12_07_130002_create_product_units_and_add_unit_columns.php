<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('unit_name', 100);
            $table->integer('ratio')->default(1);
            $table->bigInteger('price')->default(0);
            $table->string('barcode')->nullable()->unique();
            $table->boolean('is_default_sale')->default(false);
            $table->boolean('is_default_purchase')->default(false);
            $table->timestamps();

            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->cascadeOnDelete();

            $table->index(['product_id', 'ratio']);
        });

        // Backfill base unit (ratio = 1) for existing products safely
        $usedBarcodes = [];
        $existingProducts = DB::table('products')
            ->orderBy('id')
            ->get(['id', 'product_unit', 'product_price', 'product_barcode']);

        $now = now();
        foreach ($existingProducts as $prod) {
            $unitName = trim((string) ($prod->product_unit ?? ''));
            if ($unitName === '') {
                $unitName = 'Cái';
            }

            $barcode = $prod->product_barcode !== null ? trim((string) $prod->product_barcode) : null;
            if ($barcode === '' || isset($usedBarcodes[strtolower($barcode)])) {
                $barcode = null;
            } else {
                $usedBarcodes[strtolower($barcode)] = true;
            }

            DB::table('product_units')->insert([
                'product_id' => $prod->id,
                'unit_name' => $unitName,
                'ratio' => 1,
                'price' => (int) ($prod->product_price ?? 0),
                'barcode' => $barcode,
                'is_default_sale' => true,
                'is_default_purchase' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (['sale_details', 'purchase_details', 'sale_return_details', 'purchase_return_details'] as $detailTable) {
            Schema::table($detailTable, function (Blueprint $table) {
                $table->unsignedBigInteger('product_unit_id')->nullable()->after('product_code');
                $table->string('unit_name', 100)->nullable()->after('product_unit_id');
                $table->integer('unit_ratio')->default(1)->after('unit_name');

                $table->foreign('product_unit_id')
                    ->references('id')
                    ->on('product_units')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['sale_details', 'purchase_details', 'sale_return_details', 'purchase_return_details'] as $detailTable) {
            Schema::table($detailTable, function (Blueprint $table) {
                $table->dropForeign(['product_unit_id']);
                $table->dropColumn(['product_unit_id', 'unit_name', 'unit_ratio']);
            });
        }

        Schema::dropIfExists('product_units');
    }
};
