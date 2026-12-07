<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('settings')) {
            Schema::table('settings', function (Blueprint $table) {
                if (!Schema::hasColumn('settings', 'tax_code')) {
                    $table->string('tax_code', 30)->nullable()->after('company_address');
                }
                if (!Schema::hasColumn('settings', 'business_type')) {
                    $table->string('business_type', 120)->nullable()->after('tax_code');
                }
                if (!Schema::hasColumn('settings', 'tax_method')) {
                    $table->string('tax_method', 120)->nullable()->after('business_type');
                }
                if (!Schema::hasColumn('settings', 'primary_industry')) {
                    $table->string('primary_industry', 255)->nullable()->after('tax_method');
                }
                if (!Schema::hasColumn('settings', 'tax_revenue_threshold')) {
                    $table->bigInteger('tax_revenue_threshold')->nullable()->after('primary_industry');
                }
                if (!Schema::hasColumn('settings', 'tax_threshold_note')) {
                    $table->text('tax_threshold_note')->nullable()->after('tax_revenue_threshold');
                }
            });
        }

        if (!Schema::hasTable('tax_industry_groups')) {
            Schema::create('tax_industry_groups', function (Blueprint $table) {
                $table->id();
                $table->string('code', 60)->unique();
                $table->string('name', 255);
                $table->decimal('vat_rate', 5, 2)->default(0);
                $table->decimal('pit_rate', 5, 2)->default(0);
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->text('note')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_industry_groups');

        if (Schema::hasTable('settings')) {
            Schema::table('settings', function (Blueprint $table) {
                $dropCols = array_values(array_filter([
                    'tax_code',
                    'business_type',
                    'tax_method',
                    'primary_industry',
                    'tax_revenue_threshold',
                    'tax_threshold_note',
                ], static fn (string $col): bool => Schema::hasColumn('settings', $col)));

                if (!empty($dropCols)) {
                    $table->dropColumn($dropCols);
                }
            });
        }
    }
};
