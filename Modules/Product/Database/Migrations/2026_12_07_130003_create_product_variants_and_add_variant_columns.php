<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('name', 100);
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->cascadeOnDelete();

            $table->index(['product_id', 'position']);
        });

        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attribute_id');
            $table->string('value', 120);
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->foreign('attribute_id')
                ->references('id')
                ->on('product_attributes')
                ->cascadeOnDelete();

            $table->index(['attribute_id', 'position']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku')->unique();
            $table->string('barcode')->nullable()->unique();
            $table->string('variant_label');
            $table->json('attributes')->nullable();
            $table->bigInteger('price')->default(0);
            $table->bigInteger('cost')->default(0);
            $table->integer('quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->cascadeOnDelete();

            $table->index(['product_id', 'is_active']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreign('variant_id')
                ->references('id')
                ->on('product_variants')
                ->nullOnDelete();
        });

        foreach (['sale_details', 'purchase_details', 'sale_return_details', 'purchase_return_details'] as $detailTable) {
            Schema::table($detailTable, function (Blueprint $table) {
                $table->unsignedBigInteger('variant_id')->nullable()->after('unit_ratio');
                $table->string('variant_label')->nullable()->after('variant_id');

                $table->foreign('variant_id')
                    ->references('id')
                    ->on('product_variants')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['sale_details', 'purchase_details', 'sale_return_details', 'purchase_return_details'] as $detailTable) {
            Schema::table($detailTable, function (Blueprint $table) {
                $table->dropForeign(['variant_id']);
                $table->dropColumn(['variant_id', 'variant_label']);
            });
        }

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(['variant_id']);
        });

        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_attribute_values');
        Schema::dropIfExists('product_attributes');
    }
};
