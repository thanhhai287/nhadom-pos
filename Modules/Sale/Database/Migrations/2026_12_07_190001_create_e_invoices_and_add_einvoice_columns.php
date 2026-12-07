<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('e_invoices')) {
            Schema::create('e_invoices', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sale_id')->index();
                $table->string('provider', 80);
                $table->string('idempotency_key', 120)->unique();
                $table->string('template_code', 60)->nullable();
                $table->string('series', 60)->nullable();
                $table->string('number', 60)->nullable();
                $table->string('lookup_code', 120)->nullable();
                $table->string('lookup_url', 500)->nullable();
                $table->string('status', 30)->index();
                $table->string('buyer_name', 255)->default('Người mua không lấy hóa đơn');
                $table->string('buyer_tax_code', 30)->nullable();
                $table->string('buyer_address', 500)->nullable();
                $table->string('buyer_email', 255)->nullable();
                $table->json('request_payload')->nullable();
                $table->json('response_payload')->nullable();
                $table->text('error_message')->nullable();
                $table->dateTime('issued_at')->nullable();
                $table->timestamps();

                $table->foreign('sale_id')
                    ->references('id')
                    ->on('sales')
                    ->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                if (!Schema::hasColumn('sales', 'buyer_tax_code')) {
                    $table->string('buyer_tax_code', 30)->nullable()->after('customer_name');
                }
                if (!Schema::hasColumn('sales', 'buyer_company_name')) {
                    $table->string('buyer_company_name', 255)->nullable()->after('buyer_tax_code');
                }
                if (!Schema::hasColumn('sales', 'buyer_company_address')) {
                    $table->string('buyer_company_address', 500)->nullable()->after('buyer_company_name');
                }
                if (!Schema::hasColumn('sales', 'buyer_email')) {
                    $table->string('buyer_email', 255)->nullable()->after('buyer_company_address');
                }
            });
        }

        if (Schema::hasTable('settings')) {
            Schema::table('settings', function (Blueprint $table) {
                if (!Schema::hasColumn('settings', 'einvoice_issue_mode')) {
                    $table->string('einvoice_issue_mode', 30)->default('manual')->after('tax_threshold_note');
                }
                if (!Schema::hasColumn('settings', 'einvoice_provider')) {
                    $table->string('einvoice_provider', 60)->default('configurable_http')->after('einvoice_issue_mode');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('e_invoices');

        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                $dropCols = array_values(array_filter([
                    'buyer_tax_code',
                    'buyer_company_name',
                    'buyer_company_address',
                    'buyer_email',
                ], static fn (string $col): bool => Schema::hasColumn('sales', $col)));

                if (!empty($dropCols)) {
                    $table->dropColumn($dropCols);
                }
            });
        }

        if (Schema::hasTable('settings')) {
            Schema::table('settings', function (Blueprint $table) {
                $dropCols = array_values(array_filter([
                    'einvoice_issue_mode',
                    'einvoice_provider',
                ], static fn (string $col): bool => Schema::hasColumn('settings', $col)));

                if (!empty($dropCols)) {
                    $table->dropColumn($dropCols);
                }
            });
        }
    }
};
