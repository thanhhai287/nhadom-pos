<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cash_shifts')) {
            Schema::create('cash_shifts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->dateTime('opened_at');
                $table->bigInteger('opening_cash')->default(0);
                $table->dateTime('closed_at')->nullable();
                $table->bigInteger('counted_cash')->nullable();
                $table->bigInteger('expected_cash')->nullable();
                $table->bigInteger('difference')->nullable();
                $table->text('note')->nullable();
                $table->string('status', 20)->default('open')->index();
                $table->timestamps();

                $table->foreign('user_id')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
            });
        }

        if (!Schema::hasColumn('sales', 'cash_shift_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->unsignedBigInteger('cash_shift_id')->nullable()->index()->after('user_id');
                $table->foreign('cash_shift_id')
                    ->references('id')
                    ->on('cash_shifts')
                    ->nullOnDelete();
            });
        }

        if (!Schema::hasColumn('settings', 'require_shift')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->boolean('require_shift')->default(false)->after('allow_negative_stock');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales', 'cash_shift_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropForeign(['cash_shift_id']);
                $table->dropIndex(['cash_shift_id']);
                $table->dropColumn('cash_shift_id');
            });
        }

        if (Schema::hasColumn('settings', 'require_shift')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('require_shift');
            });
        }

        Schema::dropIfExists('cash_shifts');
    }
};
