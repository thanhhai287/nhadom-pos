<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->string('type', 32)->index(); // cash | bank | ewallet
            $table->bigInteger('opening_balance')->default(0);
            $table->string('bank_bin', 32)->nullable();
            $table->string('account_number', 64)->nullable();
            $table->string('account_holder')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('cash_voucher_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->string('kind', 16)->index(); // receipt | payment
            $table->boolean('affects_pnl')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('cash_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('kind', 16)->index(); // receipt | payment
            $table->foreignId('type_id')->constrained('cash_voucher_types')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('transfer_pair_id')->nullable()->index();
            $table->bigInteger('amount');
            $table->nullableMorphs('counterparty');
            $table->nullableMorphs('reference');
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts')->nullOnDelete();
            $table->dateTime('voucher_date')->index();
            $table->boolean('affects_pnl')->default(true);
            $table->string('void_reason')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['reference_type', 'reference_id', 'kind'], 'cash_vouchers_ref_kind_idx');
            $table->index(['cash_account_id', 'voucher_date'], 'cash_vouchers_account_date_idx');
            $table->index(['cash_shift_id', 'kind'], 'cash_vouchers_shift_kind_idx');
        });

        Schema::table('cash_vouchers', function (Blueprint $table) {
            $table->foreign('transfer_pair_id', 'cash_vouchers_transfer_pair_fk')
                ->references('id')
                ->on('cash_vouchers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('cash_vouchers')) {
            Schema::table('cash_vouchers', function (Blueprint $table) {
                $table->dropForeign('cash_vouchers_transfer_pair_fk');
            });
        }

        Schema::dropIfExists('cash_vouchers');
        Schema::dropIfExists('cash_voucher_types');
        Schema::dropIfExists('cash_accounts');
    }
};
