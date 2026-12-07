<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'payment_ref')) {
                $table->string('payment_ref', 40)->nullable()->index()->after('client_uuid');
            }
            if (!Schema::hasColumn('sales', 'bank_confirmed_at')) {
                $table->dateTime('bank_confirmed_at')->nullable()->after('payment_status');
            }
        });

        if (!Schema::hasTable('bank_transactions')) {
            Schema::create('bank_transactions', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 50)->index();
                $table->string('external_id', 191)->unique();
                $table->string('payment_ref', 40)->nullable()->index();
                $table->bigInteger('amount');
                $table->string('account_no', 50)->nullable();
                $table->text('content')->nullable();
                $table->unsignedBigInteger('matched_sale_id')->nullable()->index();
                $table->json('payload');
                $table->dateTime('processed_at')->nullable();
                $table->timestamps();

                $table->foreign('matched_sale_id')
                    ->references('id')
                    ->on('sales')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transactions');

        if (Schema::hasColumn('sales', 'payment_ref')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropIndex(['payment_ref']);
                $table->dropColumn('payment_ref');
            });
        }

        if (Schema::hasColumn('sales', 'bank_confirmed_at')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropColumn('bank_confirmed_at');
            });
        }
    }
};
