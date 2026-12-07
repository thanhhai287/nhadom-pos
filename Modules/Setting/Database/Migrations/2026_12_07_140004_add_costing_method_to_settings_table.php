<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('settings', 'costing_method')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->string('costing_method', 40)->default('weighted_average')->after('allow_negative_stock');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('settings', 'costing_method')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('costing_method');
            });
        }
    }
};
