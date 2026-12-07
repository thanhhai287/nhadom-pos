<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocktakes', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 50)->unique();
            $table->string('status', 30)->default('draft')->index();
            $table->text('note')->nullable();
            $table->integer('total_items')->default(0);
            $table->integer('total_difference_qty')->default(0);
            $table->bigInteger('total_difference_value')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('balanced_by')->nullable();
            $table->dateTime('balanced_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('balanced_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('cancelled_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('stocktake_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stocktake_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->unsignedBigInteger('variant_key')->default(0);
            $table->integer('system_quantity_initial')->default(0);
            $table->integer('system_quantity')->default(0);
            $table->integer('in_progress_delta')->default(0);
            $table->integer('counted_quantity')->default(0);
            $table->integer('difference_quantity')->default(0);
            $table->bigInteger('unit_cost')->default(0);
            $table->bigInteger('difference_value')->default(0);
            $table->string('note')->nullable();
            $table->timestamps();

            $table->foreign('stocktake_id')->references('id')->on('stocktakes')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('variant_id')->references('id')->on('product_variants')->nullOnDelete();
            $table->unique(['stocktake_id', 'product_id', 'variant_key'], 'stocktake_items_unique_line');
        });

        Schema::create('stock_write_offs', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 50)->unique();
            $table->dateTime('write_off_date')->index();
            $table->string('reason_category', 40)->default('damaged');
            $table->string('reason');
            $table->integer('total_quantity')->default(0);
            $table->bigInteger('total_amount')->default(0);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('stock_write_off_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_write_off_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('variant_label')->nullable();
            $table->integer('quantity');
            $table->bigInteger('unit_cost')->default(0);
            $table->bigInteger('sub_total')->default(0);
            $table->string('item_reason')->nullable();
            $table->timestamps();

            $table->foreign('stock_write_off_id')->references('id')->on('stock_write_offs')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('variant_id')->references('id')->on('product_variants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_write_off_items');
        Schema::dropIfExists('stock_write_offs');
        Schema::dropIfExists('stocktake_items');
        Schema::dropIfExists('stocktakes');
    }
};
