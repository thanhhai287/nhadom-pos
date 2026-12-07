<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Transaction and payment tables whose `date` column should store full datetime.
     *
     * @var array<int, string>
     */
    private array $tables = [
        'sales',
        'sale_payments',
        'purchases',
        'purchase_payments',
        'sale_returns',
        'sale_return_payments',
        'purchase_returns',
        'purchase_return_payments',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dateTime('date')->change();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->date('date')->change();
            });
        }
    }
};
