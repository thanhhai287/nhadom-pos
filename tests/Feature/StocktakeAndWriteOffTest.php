<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Adjustment\Entities\Stocktake;
use Modules\Adjustment\Entities\StockWriteOff;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\ProductVariantService;
use Modules\Setting\Entities\Setting;
use Modules\User\Entities\Role;
use Tests\TestCase;

class StocktakeAndWriteOffTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_stocktake_and_write_off_money_columns_are_bigint(): void
    {
        $database = DB::connection()->getDatabaseName();
        $expectedBigInt = [
            'stocktakes' => ['total_difference_value'],
            'stocktake_items' => ['unit_cost', 'difference_value'],
            'stock_write_offs' => ['total_amount'],
            'stock_write_off_items' => ['unit_cost', 'sub_total'],
        ];

        foreach ($expectedBigInt as $table => $columns) {
            foreach ($columns as $column) {
                $dataType = DB::table('information_schema.COLUMNS')
                    ->where('TABLE_SCHEMA', $database)
                    ->where('TABLE_NAME', $table)
                    ->where('COLUMN_NAME', $column)
                    ->value('DATA_TYPE');

                $this->assertSame('bigint', $dataType, "Expected {$table}.{$column} to be bigint.");
            }
        }
    }

    public function test_stocktake_scanning_category_addition_and_balancing_updates_stock_and_movements(): void
    {
        $admin = $this->createAdminUser(['name' => 'Quản Kho Thành']);
        $this->actingAs($admin);

        $catDrinks = Category::factory()->create(['category_name' => 'Đồ uống']);
        $catSnacks = Category::factory()->create(['category_name' => 'Bánh kẹo']);

        $tea = Product::factory()->create([
            'category_id' => $catDrinks->id,
            'product_name' => 'Trà xanh đóng chai',
            'product_code' => 'TRA-XANH-01',
            'product_barcode' => '8935001230001',
            'product_cost' => 7000,
            'product_price' => 12000,
            'product_quantity' => 10,
        ]);

        $coffee = Product::factory()->create([
            'category_id' => $catDrinks->id,
            'product_name' => 'Cà phê sữa lon',
            'product_code' => 'CF-LON-02',
            'product_barcode' => '8935001230002',
            'product_cost' => 9000,
            'product_price' => 16000,
            'product_quantity' => 8,
        ]);

        $snack = Product::factory()->create([
            'category_id' => $catSnacks->id,
            'product_name' => 'Bánh quy bơ',
            'product_code' => 'BANH-QUY-01',
            'product_cost' => 25000,
            'product_price' => 38000,
            'product_quantity' => 5,
        ]);

        // Create empty draft stocktake
        $this->post(route('stocktakes.store'), [
            'scope' => 'empty',
            'note' => 'Kiểm kho quầy nước buổi tối',
        ])->assertRedirect();

        $stocktake = Stocktake::latest('id')->firstOrFail();
        $this->assertSame(Stocktake::STATUS_DRAFT, $stocktake->status);

        // Mobile barcode scan: first scan creates row with counted_quantity = 1, next two scans auto +1 -> 3
        $this->postJson(route('stocktakes.scan', $stocktake->id), ['code' => '8935001230001'])
            ->assertOk()
            ->assertJsonPath('added_new', true)
            ->assertJsonPath('item.counted_quantity', 1);

        $this->postJson(route('stocktakes.scan', $stocktake->id), ['code' => '8935001230001'])
            ->assertOk()
            ->assertJsonPath('added_new', false)
            ->assertJsonPath('item.counted_quantity', 2);

        $this->postJson(route('stocktakes.scan', $stocktake->id), ['code' => 'TRA-XANH-01'])
            ->assertOk()
            ->assertJsonPath('item.counted_quantity', 3)
            ->assertJsonPath('item.difference_quantity', -7)
            ->assertJsonPath('item.difference_value', -49000);

        // Add remaining items by category (adds $coffee with counted = system = 8, keeps $tea untouched)
        $this->post(route('stocktakes.items.store', $stocktake->id), [
            'mode' => 'category',
            'category_id' => $catDrinks->id,
        ])->assertRedirect(route('stocktakes.show', $stocktake->id));

        $this->assertSame(2, $stocktake->items()->count());

        // Update $coffee counted_quantity to 11 (+3 surplus = +27,000) and $tea to 12 (+2 surplus = +14,000)
        $teaItem = $stocktake->items()->where('product_id', $tea->id)->firstOrFail();
        $coffeeItem = $stocktake->items()->where('product_id', $coffee->id)->firstOrFail();

        $this->patchJson(route('stocktakes.items.update', [$stocktake->id, $teaItem->id]), [
            'counted_quantity' => 12,
        ])->assertOk()->assertJsonPath('item.difference_quantity', 2);

        $this->patchJson(route('stocktakes.items.update', [$stocktake->id, $coffeeItem->id]), [
            'counted_quantity' => 6,
        ])->assertOk()->assertJsonPath('item.difference_quantity', -2);

        // Balance stocktake: tea +2 (+14,000), coffee -2 (-18,000) => net diff qty = 0, net diff value = -4,000
        $this->postJson(route('stocktakes.balance', $stocktake->id))
            ->assertOk()
            ->assertJsonPath('stocktake.status', Stocktake::STATUS_BALANCED)
            ->assertJsonPath('stocktake.total_difference_qty', 0)
            ->assertJsonPath('stocktake.total_difference_value', -4000);

        $this->assertSame(12, (int) $tea->fresh()->product_quantity);
        $this->assertSame(6, (int) $coffee->fresh()->product_quantity);
        $this->assertSame(5, (int) $snack->fresh()->product_quantity);

        $this->assertSame(12, (int) StockMovement::where('product_id', $tea->id)->sum('quantity'));
        $this->assertSame(6, (int) StockMovement::where('product_id', $coffee->id)->sum('quantity'));

        $teaMovement = StockMovement::where('product_id', $tea->id)
            ->where('type', StockMovement::TYPE_STOCKTAKE)
            ->firstOrFail();
        $this->assertSame(2, $teaMovement->quantity);
        $this->assertSame(10, $teaMovement->quantity_before);
        $this->assertSame(12, $teaMovement->quantity_after);
        $this->assertSame($stocktake->reference, $teaMovement->voucher_code);
    }

    public function test_balanced_and_cancelled_stocktakes_are_permanently_locked_with_422_and_enforce_approve_permission(): void
    {
        $this->seedBaselineData();

        $staffRole = Role::firstOrCreate(['name' => 'Warehouse Staff']);
        $staffRole->syncPermissions(['access_stocktakes', 'create_stocktakes']);
        $staff = User::factory()->create(['is_active' => 1]);
        $staff->assignRole($staffRole);

        $admin = $this->createAdminUser(['name' => 'Quản Lý Kho']);

        $product = Product::factory()->create([
            'product_name' => 'Sữa hạt óc chó',
            'product_code' => 'SUA-HAT-01',
            'product_cost' => 10000,
            'product_quantity' => 15,
        ]);

        // Staff can create draft & count, but CANNOT approve/balance (403)
        $this->actingAs($staff)->post(route('stocktakes.store'), [
            'scope' => 'all',
        ])->assertRedirect();

        $stocktake = Stocktake::latest('id')->firstOrFail();
        $item = $stocktake->items()->firstOrFail();

        $this->actingAs($staff)
            ->postJson(route('stocktakes.balance', $stocktake->id))
            ->assertStatus(403);

        // Staff confirms the count (only counted lines are balanced; balancing an all-uncounted
        // prefilled stocktake is rejected because it would apply stale numbers)
        $this->actingAs($staff)
            ->patchJson(route('stocktakes.items.update', [$stocktake->id, $item->id]), [
                'counted_quantity' => 15,
            ])
            ->assertOk();

        // Admin balances the stocktake
        $this->actingAs($admin)
            ->postJson(route('stocktakes.balance', $stocktake->id))
            ->assertOk();

        // Once balanced, ALL mutating operations must be rejected with HTTP 422 in Vietnamese
        $this->actingAs($admin)
            ->postJson(route('stocktakes.scan', $stocktake->id), ['code' => 'SUA-HAT-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $this->actingAs($admin)
            ->patchJson(route('stocktakes.update', $stocktake->id), [
                'note' => 'Sửa trái phép',
                'items' => [$item->id => ['counted_quantity' => 99]],
            ])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->patchJson(route('stocktakes.items.update', [$stocktake->id, $item->id]), [
                'counted_quantity' => 99,
            ])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->deleteJson(route('stocktakes.items.destroy', [$stocktake->id, $item->id]))
            ->assertStatus(422);

        $this->actingAs($admin)
            ->postJson(route('stocktakes.balance', $stocktake->id))
            ->assertStatus(422);

        $this->actingAs($admin)
            ->postJson(route('stocktakes.cancel', $stocktake->id))
            ->assertStatus(422);

        $this->actingAs($admin)
            ->deleteJson(route('stocktakes.destroy', $stocktake->id))
            ->assertStatus(422);

        // Non-JSON form POST to locked stocktake also returns 422
        $this->actingAs($admin)
            ->post(route('stocktakes.balance', $stocktake->id))
            ->assertStatus(422);
    }

    public function test_stocktake_handles_pos_sales_occurring_while_draft_is_open_accurately(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        // Start with 20 units in stock, unit cost 15,000 VND
        $product = Product::factory()->create([
            'product_name' => 'Nước yến sào lọ',
            'product_code' => 'YEN-SAO-01',
            'product_cost' => 15000,
            'product_price' => 28000,
            'product_quantity' => 20,
        ]);

        // 1. Open draft stocktake when system stock is 20
        $this->post(route('stocktakes.store'), [
            'scope' => 'all',
        ])->assertRedirect();

        $stocktake = Stocktake::latest('id')->firstOrFail();
        $item = $stocktake->items()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(20, $item->system_quantity_initial);
        $this->assertSame(20, $item->system_quantity);

        // 2. While stocktake is still Draft, POS sells 4 units -> system stock drops from 20 to 16
        $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 4],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 112000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $this->assertSame(16, (int) $product->fresh()->product_quantity);

        // 3. Staff finishes counting physical shelf = 15 units (meaning 1 unit was lost besides the 4 sold)
        $this->patch(route('stocktakes.update', $stocktake->id), [
            'note' => 'Kiểm cuối ca chiều',
            'items' => [
                $item->id => ['counted_quantity' => 15],
            ],
        ])->assertRedirect(route('stocktakes.show', $stocktake->id));

        // 4. Manager clicks Balance: system_quantity at balance must refresh to 16, in_progress_delta = -4,
        // difference_quantity = 15 - 16 = -1 (NOT -5!), final stock = 15, ledger sum = 15!
        $this->postJson(route('stocktakes.balance', $stocktake->id))
            ->assertOk()
            ->assertJsonPath('stocktake.total_difference_qty', -1)
            ->assertJsonPath('stocktake.total_difference_value', -15000);

        $freshItem = $item->fresh();
        $this->assertSame(20, $freshItem->system_quantity_initial);
        $this->assertSame(16, $freshItem->system_quantity);
        $this->assertSame(-4, $freshItem->in_progress_delta);
        $this->assertSame(15, $freshItem->counted_quantity);
        $this->assertSame(-1, $freshItem->difference_quantity);
        $this->assertSame(-15000, (int) $freshItem->difference_value);

        $this->assertSame(15, (int) $product->fresh()->product_quantity);
        $this->assertSame(15, (int) StockMovement::where('product_id', $product->id)->sum('quantity'));

        $stMovement = StockMovement::where('product_id', $product->id)
            ->where('type', StockMovement::TYPE_STOCKTAKE)
            ->firstOrFail();
        $this->assertSame(-1, $stMovement->quantity);
        $this->assertSame(16, $stMovement->quantity_before);
        $this->assertSame(15, $stMovement->quantity_after);
    }

    public function test_stock_write_off_deducts_inventory_records_write_off_movement_and_checks_permissions(): void
    {
        // Cashier lacks write-off permissions -> 403
        $this->actingAsCashier();
        $this->get(route('write-offs.index'))->assertStatus(403);
        $this->postJson(route('write-offs.store'), [])->assertStatus(403);

        // Admin creates write-off for regular product + variant product
        $admin = $this->createAdminUser(['name' => 'Quản Lý Hủy Hàng']);
        $this->actingAs($admin);
        Setting::query()->update(['allow_negative_stock' => false]);

        $milk = Product::factory()->create([
            'product_name' => 'Sữa thanh trùng Đà Lạt',
            'product_code' => 'SUA-DL-01',
            'product_cost' => 22000,
            'product_price' => 34000,
            'product_quantity' => 10,
        ]);

        $cake = Product::factory()->create([
            'product_name' => 'Bánh bông lan tươi',
            'product_code' => 'BANH-BL-01',
            'product_cost' => 18000,
            'product_price' => 30000,
            'product_quantity' => 0,
        ]);

        app(ProductVariantService::class)->syncVariantsForProduct(
            product: $cake,
            submittedAttributes: [
                ['name' => 'Vị', 'values' => ['Phô mai', 'Trứng muối']],
            ],
            submittedVariants: [
                ['sku' => 'BANH-BL-PM', 'variant_label' => 'Vị: Phô mai', 'price' => 30000, 'cost' => 18000, 'quantity' => 7, 'is_active' => 1],
                ['sku' => 'BANH-BL-TM', 'variant_label' => 'Vị: Trứng muối', 'price' => 32000, 'cost' => 20000, 'quantity' => 5, 'is_active' => 1],
            ],
            userId: $admin->id
        );

        $cheeseVariant = ProductVariant::where('sku', 'BANH-BL-PM')->firstOrFail();

        $res = $this->postJson(route('write-offs.store'), [
            'reason_category' => StockWriteOff::REASON_EXPIRED,
            'reason' => 'Quá hạn sử dụng ngày kiểm tra định kỳ',
            'note' => 'Đã lập biên bản hủy tại kho',
            'items' => [
                [
                    'product_id' => $milk->id,
                    'quantity' => 3,
                    'item_reason' => 'Hết hạn 06/12',
                ],
                [
                    'product_id' => $cake->id,
                    'variant_id' => $cheeseVariant->id,
                    'quantity' => 2,
                    'item_reason' => 'Vỏ hộp rách',
                ],
            ],
        ]);

        $res->assertStatus(201);

        $writeOff = StockWriteOff::with('items')->findOrFail($res->json('id'));
        $this->assertSame(5, $writeOff->total_quantity);
        // 3 * 22,000 + 2 * 18,000 = 66,000 + 36,000 = 102,000 VND
        $this->assertSame(102000, (int) $writeOff->total_amount);

        $this->assertSame(7, (int) $milk->fresh()->product_quantity);
        $this->assertSame(5, (int) $cheeseVariant->fresh()->quantity);
        $this->assertSame(10, (int) $cake->fresh()->product_quantity);

        $this->assertSame(7, (int) StockMovement::where('product_id', $milk->id)->sum('quantity'));
        $milkMove = StockMovement::where('product_id', $milk->id)
            ->where('type', StockMovement::TYPE_WRITE_OFF)
            ->firstOrFail();
        $this->assertSame(-3, $milkMove->quantity);
        $this->assertSame(22000, (int) $milkMove->unit_cost);
        $this->assertSame($writeOff->reference, $milkMove->voucher_code);

        // Attempting to write off more than remaining stock when allow_negative_stock = false fails with 422
        $this->postJson(route('write-offs.store'), [
            'reason_category' => StockWriteOff::REASON_DAMAGED,
            'reason' => 'Vỡ chai',
            'items' => [
                ['product_id' => $milk->id, 'quantity' => 20],
            ],
        ])->assertStatus(422);

        $this->get(route('write-offs.show', $writeOff->id))
            ->assertOk()
            ->assertSee($writeOff->reference)
            ->assertSee('Sữa thanh trùng Đà Lạt');
    }
}
