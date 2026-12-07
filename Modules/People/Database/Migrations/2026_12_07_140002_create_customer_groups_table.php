<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('customer_groups')) {
            Schema::create('customer_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('code', 80)->unique();
                $table->integer('default_discount_percent')->default(0);
                $table->bigInteger('min_spend')->default(0);
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'customer_group_id')) {
            DB::table('customers')
                ->whereNotNull('customer_group_id')
                ->whereNotIn('customer_group_id', DB::table('customer_groups')->select('id'))
                ->update(['customer_group_id' => null]);

            Schema::table('customers', function (Blueprint $table) {
                $table->foreign('customer_group_id', 'customers_customer_group_id_fk')
                    ->references('id')
                    ->on('customer_groups')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'customer_group_id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropForeign('customers_customer_group_id_fk');
            });
        }

        Schema::dropIfExists('customer_groups');
    }
};
