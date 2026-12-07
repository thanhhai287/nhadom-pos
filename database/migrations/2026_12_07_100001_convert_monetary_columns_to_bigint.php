<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Map of tables => [column => hasDefaultZero].
     * Covers all 60 existing monetary (×100) columns across 16 tables.
     *
     * @var array<string, array<string, bool>>
     */
    private array $monetaryColumns = [
        'products' => [
            'product_cost' => false,
            'product_price' => false,
        ],
        'expenses' => [
            'amount' => false,
        ],
        'sales' => [
            'tax_amount' => true,
            'discount_amount' => true,
            'shipping_amount' => true,
            'total_amount' => false,
            'paid_amount' => false,
            'due_amount' => false,
        ],
        'sale_details' => [
            'price' => false,
            'unit_price' => false,
            'sub_total' => false,
            'product_discount_amount' => false,
            'product_tax_amount' => false,
        ],
        'sale_payments' => [
            'amount' => false,
        ],
        'purchases' => [
            'tax_amount' => true,
            'discount_amount' => true,
            'shipping_amount' => true,
            'total_amount' => false,
            'paid_amount' => false,
            'due_amount' => false,
        ],
        'purchase_details' => [
            'price' => false,
            'unit_price' => false,
            'sub_total' => false,
            'product_discount_amount' => false,
            'product_tax_amount' => false,
        ],
        'purchase_payments' => [
            'amount' => false,
        ],
        'sale_returns' => [
            'tax_amount' => true,
            'discount_amount' => true,
            'shipping_amount' => true,
            'total_amount' => false,
            'paid_amount' => false,
            'due_amount' => false,
        ],
        'sale_return_details' => [
            'price' => false,
            'unit_price' => false,
            'sub_total' => false,
            'product_discount_amount' => false,
            'product_tax_amount' => false,
        ],
        'sale_return_payments' => [
            'amount' => false,
        ],
        'purchase_returns' => [
            'tax_amount' => true,
            'discount_amount' => true,
            'shipping_amount' => true,
            'total_amount' => false,
            'paid_amount' => false,
            'due_amount' => false,
        ],
        'purchase_return_details' => [
            'price' => false,
            'unit_price' => false,
            'sub_total' => false,
            'product_discount_amount' => false,
            'product_tax_amount' => false,
        ],
        'purchase_return_payments' => [
            'amount' => false,
        ],
        'quotations' => [
            'tax_amount' => true,
            'discount_amount' => true,
            'shipping_amount' => true,
            'total_amount' => false,
        ],
        'quotation_details' => [
            'price' => false,
            'unit_price' => false,
            'sub_total' => false,
            'product_discount_amount' => false,
            'product_tax_amount' => false,
        ],
    ];

    public function up(): void
    {
        foreach ($this->monetaryColumns as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column => $hasDefaultZero) {
                    $col = $table->bigInteger($column);
                    if ($hasDefaultZero) {
                        $col->default(0);
                    }
                    $col->change();
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->monetaryColumns as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column => $hasDefaultZero) {
                    $col = $table->integer($column);
                    if ($hasDefaultZero) {
                        $col->default(0);
                    }
                    $col->change();
                }
            });
        }
    }
};
