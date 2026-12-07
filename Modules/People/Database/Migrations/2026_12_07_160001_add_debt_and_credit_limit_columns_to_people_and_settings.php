<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->bigInteger('debt_amount')->default(0)->after('customer_group_id');
            $table->bigInteger('credit_limit_amount')->nullable()->after('debt_amount');
            $table->integer('credit_limit_days')->nullable()->after('credit_limit_amount');
            $table->string('credit_limit_mode', 16)->default('block')->after('credit_limit_days');
            $table->dateTime('next_reminder_at')->nullable()->index('customers_next_reminder_idx')->after('credit_limit_mode');
            $table->string('public_debt_token', 64)->nullable()->unique('customers_public_debt_token_uniq')->after('next_reminder_at');
        });

        // Backfill random non-sequential UUID v4 tokens and current debt_amount for existing customers
        $existingCustomers = DB::table('customers')->select('id', 'public_debt_token')->get();
        foreach ($existingCustomers as $row) {
            if (empty($row->public_debt_token)) {
                DB::table('customers')
                    ->where('id', $row->id)
                    ->update(['public_debt_token' => (string) Str::uuid()]);
            }
        }

        if (Schema::hasTable('sales')) {
            $customerDueRows = DB::table('sales')
                ->where('status', '!=', 'Cancelled')
                ->whereNotNull('customer_id')
                ->select('customer_id', DB::raw('COALESCE(SUM(due_amount), 0) as due_cents'))
                ->groupBy('customer_id')
                ->get();

            foreach ($customerDueRows as $dueRow) {
                DB::table('customers')
                    ->where('id', $dueRow->customer_id)
                    ->update(['debt_amount' => (int) $dueRow->due_cents]);
            }
        }

        Schema::table('suppliers', function (Blueprint $table) {
            $table->bigInteger('debt_amount')->default(0)->after('note');
            $table->dateTime('next_reminder_at')->nullable()->index('suppliers_next_reminder_idx')->after('debt_amount');
        });

        if (Schema::hasTable('purchases')) {
            $supplierDueRows = DB::table('purchases')
                ->where('status', '!=', 'Cancelled')
                ->whereNotNull('supplier_id')
                ->select('supplier_id', DB::raw('COALESCE(SUM(due_amount), 0) as due_cents'))
                ->groupBy('supplier_id')
                ->get();

            foreach ($supplierDueRows as $dueRow) {
                DB::table('suppliers')
                    ->where('id', $dueRow->supplier_id)
                    ->update(['debt_amount' => (int) $dueRow->due_cents]);
            }
        }

        Schema::create('debt_adjustments', function (Blueprint $table) {
            $table->id();
            $table->morphs('adjustable');
            $table->bigInteger('amount'); // Signed BIGINT × 100 (+ increases debt, - decreases debt)
            $table->text('note');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('adjusted_at')->index();
            $table->timestamps();
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->bigInteger('default_credit_limit_amount')->nullable()->after('cash_account_ewallet_id');
            $table->integer('default_credit_limit_days')->nullable()->after('default_credit_limit_amount');
            $table->string('default_credit_limit_mode', 16)->default('block')->after('default_credit_limit_days');
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn([
                'default_credit_limit_amount',
                'default_credit_limit_days',
                'default_credit_limit_mode',
            ]);
        });

        Schema::dropIfExists('debt_adjustments');

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropIndex('suppliers_next_reminder_idx');
            $table->dropColumn([
                'debt_amount',
                'next_reminder_at',
            ]);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique('customers_public_debt_token_uniq');
            $table->dropIndex('customers_next_reminder_idx');
            $table->dropColumn([
                'debt_amount',
                'credit_limit_amount',
                'credit_limit_days',
                'credit_limit_mode',
                'next_reminder_at',
                'public_debt_token',
            ]);
        });
    }
};
