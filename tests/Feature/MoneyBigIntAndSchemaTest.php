<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Tests\TestCase;

class MoneyBigIntAndSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_supports_30_million_vnd_price_and_discount_columns(): void
    {
        $product = Product::factory()->create([
            'product_cost' => 22000000,
            'product_price' => 30000000,
            'product_is_discount' => 1,
            'product_discount_percentage' => 0,
            'product_discount_amount' => 2500000,
        ]);

        $fresh = $product->fresh();

        $this->assertSame(22000000, (int) $fresh->product_cost);
        $this->assertSame(30000000, (int) $fresh->product_price);
        $this->assertSame(1, (int) $fresh->product_is_discount);
        $this->assertSame(2500000, (int) $fresh->product_discount_amount);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'product_cost' => 2200000000,
            'product_price' => 3000000000,
            'product_discount_amount' => 250000000,
        ]);
    }

    public function test_sale_supports_50_million_vnd_and_preserves_sale_datetime(): void
    {
        $this->seedBaselineData();
        $product = Product::factory()->create([
            'product_price' => 25000000,
        ]);

        $saleTime = '2026-12-07 14:35:49';

        $sale = Sale::create([
            'date' => $saleTime,
            'customer_id' => 1,
            'customer_name' => 'Khách lẻ',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 50000000 * 100,
            'paid_amount' => 50000000 * 100,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Bank Transfer',
        ]);

        $detail = SaleDetails::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 2,
            'price' => 25000000 * 100,
            'unit_price' => 25000000 * 100,
            'sub_total' => 50000000 * 100,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
        ]);

        $payment = SalePayment::create([
            'sale_id' => $sale->id,
            'amount' => 50000000,
            'date' => $saleTime,
            'reference' => 'INV/' . $sale->reference,
            'payment_method' => 'Bank Transfer',
        ]);

        $freshSale = $sale->fresh();
        $this->assertSame(50000000, (int) $freshSale->total_amount);
        $this->assertSame(50000000, (int) $freshSale->paid_amount);
        $this->assertSame($saleTime, $freshSale->date);
        $this->assertSame(50000000, (int) $detail->fresh()->sub_total);
        $this->assertSame(50000000, (int) $payment->fresh()->amount);
    }

    public function test_all_monetary_columns_are_bigint_and_transaction_dates_are_datetime(): void
    {
        $expectedBigInt = [
            'products' => ['product_cost', 'product_price', 'product_discount_amount'],
            'expenses' => ['amount'],
            'sales' => ['tax_amount', 'discount_amount', 'shipping_amount', 'total_amount', 'paid_amount', 'due_amount'],
            'sale_details' => ['price', 'unit_price', 'sub_total', 'product_discount_amount', 'product_tax_amount'],
            'sale_payments' => ['amount'],
            'purchases' => ['tax_amount', 'discount_amount', 'shipping_amount', 'total_amount', 'paid_amount', 'due_amount'],
            'purchase_details' => ['price', 'unit_price', 'sub_total', 'product_discount_amount', 'product_tax_amount'],
            'purchase_payments' => ['amount'],
            'sale_returns' => ['tax_amount', 'discount_amount', 'shipping_amount', 'total_amount', 'paid_amount', 'due_amount'],
            'sale_return_details' => ['price', 'unit_price', 'sub_total', 'product_discount_amount', 'product_tax_amount'],
            'sale_return_payments' => ['amount'],
            'purchase_returns' => ['tax_amount', 'discount_amount', 'shipping_amount', 'total_amount', 'paid_amount', 'due_amount'],
            'purchase_return_details' => ['price', 'unit_price', 'sub_total', 'product_discount_amount', 'product_tax_amount'],
            'purchase_return_payments' => ['amount'],
            'quotations' => ['tax_amount', 'discount_amount', 'shipping_amount', 'total_amount'],
            'quotation_details' => ['price', 'unit_price', 'sub_total', 'product_discount_amount', 'product_tax_amount'],
            'shipments' => ['shipping_fee', 'cod_amount'],
        ];

        $database = DB::connection()->getDatabaseName();

        foreach ($expectedBigInt as $table => $columns) {
            foreach ($columns as $column) {
                $dataType = DB::table('information_schema.COLUMNS')
                    ->where('TABLE_SCHEMA', $database)
                    ->where('TABLE_NAME', $table)
                    ->where('COLUMN_NAME', $column)
                    ->value('DATA_TYPE');

                $this->assertSame('bigint', $dataType, "Expected {$table}.{$column} to be bigint, got {$dataType}");
            }
        }

        foreach (['sales', 'sale_payments', 'purchases', 'purchase_payments', 'sale_returns', 'sale_return_payments', 'purchase_returns', 'purchase_return_payments'] as $table) {
            $dateType = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', $table)
                ->where('COLUMN_NAME', 'date')
                ->value('DATA_TYPE');

            $this->assertSame('datetime', $dateType, "Expected {$table}.date to be datetime, got {$dateType}");
        }
    }
}
