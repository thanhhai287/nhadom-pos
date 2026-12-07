<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\CashShift;
use Modules\Sale\Entities\Sale;
use Modules\Setting\Entities\Setting;
use Tests\TestCase;

class CashShiftTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_shift_blocks_second_concurrent_open_shift_and_enforces_require_shift_on_checkout(): void
    {
        $cashier = $this->createCashierUser(['name' => 'Thu Ngân Ca Sáng']);
        $product = Product::factory()->create(['product_price' => 40000, 'product_quantity' => 20]);

        Setting::query()->update(['require_shift' => true]);
        cache()->forget('settings');

        // 1. Checkout blocked when require_shift = true and no shift is open -> 422
        $blocked = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 40000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $blocked->assertStatus(422)->assertJsonValidationErrors(['shift']);
        $this->assertSame(0, Sale::count());

        // 2. Open shift with 500,000 VND opening cash
        $openRes = $this->actingAs($cashier)->postJson(route('app.pos.shift.open'), [
            'opening_cash' => 500000,
            'note' => 'Tiền lẻ đầu ngày',
        ]);
        $openRes->assertStatus(201)->assertJsonPath('shift.opening_cash', 500000);
        $shiftId = $openRes->json('shift.id');

        // 3. Attempting to open a 2nd concurrent shift for the same user -> 422
        $duplicateOpen = $this->actingAs($cashier)->postJson(route('app.pos.shift.open'), [
            'opening_cash' => 200000,
        ]);
        $duplicateOpen->assertStatus(422)->assertJsonValidationErrors(['shift']);

        // 4. Checkout now succeeds and automatically links sales.cash_shift_id
        $checkout = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]], // 80,000
            'payments' => [['method' => 'cash', 'amount' => 100000]], // change 20,000 -> net cash +80,000
            'client_uuid' => (string) Str::uuid(),
        ]);
        $checkout->assertStatus(201);

        $sale = Sale::findOrFail($checkout->json('sale_id'));
        $this->assertSame($shiftId, (int) $sale->cash_shift_id);
    }

    public function test_close_shift_computes_exact_expected_cash_and_difference_and_locks_closed_shift(): void
    {
        $cashier = $this->createCashierUser(['name' => 'Thu Ngân Ca Chiều']);
        $p1 = Product::factory()->create(['product_price' => 40000, 'product_quantity' => 30]);
        $p2 = Product::factory()->create(['product_price' => 50000, 'product_quantity' => 30]);

        // Open shift: opening_cash = 500,000
        $openRes = $this->actingAs($cashier)->postJson(route('app.pos.shift.open'), [
            'opening_cash' => 500000,
        ]);
        $shiftId = $openRes->json('shift.id');

        // Sale 1: 80,000 total; customer gives 100,000 cash -> change 20,000 -> net cash +80,000
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $p1->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Sale 2: 150,000 total; split 100,000 bank_transfer + 60,000 cash -> change 10,000 -> net cash +50,000
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $p2->id, 'quantity' => 3]],
            'payments' => [
                ['method' => 'bank_transfer', 'amount' => 100000],
                ['method' => 'cash', 'amount' => 60000],
            ],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Expected cash = 500,000 + 80,000 + 50,000 = 630,000
        // Counted cash = 625,000 -> difference = -5,000
        $closeRes = $this->actingAs($cashier)->postJson(
            route('app.pos.shift.close', ['shift' => $shiftId]),
            [
                'counted_cash' => 625000,
                'note' => 'Thiếu 5.000đ tiền lẻ',
            ]
        );

        $closeRes->assertOk()
            ->assertJsonPath('shift.status', 'closed')
            ->assertJsonPath('summary.by_method.Cash', 130000)
            ->assertJsonPath('summary.by_method.Bank Transfer', 100000)
            ->assertJsonPath('summary.cash_tendered', 160000)
            ->assertJsonPath('summary.change_given', 30000)
            ->assertJsonPath('summary.expected_cash', 630000)
            ->assertJsonPath('summary.counted_cash', 625000)
            ->assertJsonPath('summary.difference', -5000);

        // Verify BIGINT × 100 storage in DB
        $this->assertDatabaseHas('cash_shifts', [
            'id' => $shiftId,
            'opening_cash' => 50000000,
            'expected_cash' => 63000000,
            'counted_cash' => 62500000,
            'difference' => -500000,
            'status' => 'closed',
        ]);

        // Attempting to close or modify an already-closed shift -> 422
        $this->actingAs($cashier)->postJson(
            route('app.pos.shift.close', ['shift' => $shiftId]),
            ['counted_cash' => 630000]
        )->assertStatus(422)->assertJsonValidationErrors(['shift']);
    }

    public function test_cashier_can_only_view_own_shifts_while_manager_views_all_and_prints_k80_a4(): void
    {
        $cashier1 = $this->createCashierUser(['name' => 'Thu Ngân 1']);
        $cashier2 = $this->createCashierUser(['name' => 'Thu Ngân 2']);
        $admin = $this->createAdminUser(['name' => 'Quản Lý Cửa Hàng']);

        $shift1Res = $this->actingAs($cashier1)->postJson(route('app.pos.shift.open'), ['opening_cash' => 300000]);
        $shift1Id = $shift1Res->json('shift.id');

        $shift2Res = $this->actingAs($cashier2)->postJson(route('app.pos.shift.open'), ['opening_cash' => 400000]);
        $shift2Id = $shift2Res->json('shift.id');

        // Cashier 1 can view & print own shift (K80 and A4)
        $this->actingAs($cashier1)->get(route('cash-shifts.show', $shift1Id))->assertOk();
        $this->actingAs($cashier1)->get(route('cash-shifts.print', ['shift' => $shift1Id, 'size' => 'k80']))
            ->assertOk()
            ->assertSee('PHIẾU BÀN GIAO CA BÁN HÀNG')
            ->assertSee('size: 80mm auto', false);
        $this->actingAs($cashier1)->get(route('cash-shifts.print', ['shift' => $shift1Id, 'size' => 'a4']))
            ->assertOk()
            ->assertSee('size: A4 portrait', false);

        // Cashier 1 CANNOT view, print, or close Cashier 2's shift -> 403
        $this->actingAs($cashier1)->get(route('cash-shifts.show', $shift2Id))->assertStatus(403);
        $this->actingAs($cashier1)->get(route('cash-shifts.print', ['shift' => $shift2Id]))->assertStatus(403);
        $this->actingAs($cashier1)->postJson(route('app.pos.shift.close', ['shift' => $shift2Id]), [
            'counted_cash' => 400000,
        ])->assertStatus(403);

        // Cashier 1 index only lists Shift 1, not Shift 2
        $this->actingAs($cashier1)->get(route('cash-shifts.index'))
            ->assertOk()
            ->assertSee('Thu Ngân 1')
            ->assertDontSee('Thu Ngân 2');

        // Admin (has view_all_cash_shifts) sees both shifts and can access Shift 2
        $this->actingAs($admin)->get(route('cash-shifts.index'))
            ->assertOk()
            ->assertSee('Thu Ngân 1')
            ->assertSee('Thu Ngân 2');
        $this->actingAs($admin)->get(route('cash-shifts.show', $shift2Id))->assertOk();

        // Schema BIGINT check
        $database = DB::connection()->getDatabaseName();
        foreach (['opening_cash', 'counted_cash', 'expected_cash', 'difference'] as $col) {
            $type = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', 'cash_shifts')
                ->where('COLUMN_NAME', $col)
                ->value('DATA_TYPE');
            $this->assertSame('bigint', $type, "Expected cash_shifts.{$col} to be bigint");
        }
    }
}
