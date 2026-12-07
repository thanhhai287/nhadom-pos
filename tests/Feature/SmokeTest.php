<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Database\Seeders\WalkInCustomerSeeder;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Tests\TestCase;

class SmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_connection_uses_nhadom_test(): void
    {
        $this->assertSame('nhadom_test', DB::connection()->getDatabaseName());
        $this->assertSame('nhadom_test', config('database.connections.mysql.database'));
    }

    public function test_login_page_returns_200_and_guests_are_redirected(): void
    {
        $this->get('/login')->assertOk();

        $this->get('/home')->assertRedirect('/login');
        $this->get('/app/pos')->assertRedirect('/login');
    }

    public function test_admin_can_access_home_and_pos(): void
    {
        $this->actingAsAdmin();

        $this->get('/home')->assertOk();
        $this->get('/app/pos')->assertOk();
    }

    public function test_cashier_helper_grants_only_sales_permissions(): void
    {
        $cashier = $this->createCashierUser();

        $this->assertTrue(Gate::forUser($cashier)->allows('create_pos_sales'));
        $this->assertFalse(Gate::forUser($cashier)->allows('access_user_management'));
        $this->assertFalse(Gate::forUser($cashier)->allows('edit_products'));
    }

    public function test_walk_in_customer_seeder_is_idempotent_and_factories_work(): void
    {
        $this->seed(WalkInCustomerSeeder::class);
        $this->seed(WalkInCustomerSeeder::class);

        $walkIn = Customer::find(1);
        $this->assertNotNull($walkIn);
        $this->assertSame('Khách lẻ', $walkIn->customer_name);
        $this->assertSame(1, Customer::count());

        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'product_cost' => 15000,
            'product_price' => 25000,
        ]);
        $customer = Customer::factory()->create();
        $supplier = Supplier::factory()->create();

        $this->assertSame(25000, (int) $product->fresh()->product_price);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'product_price' => 2500000,
        ]);
        $this->assertNotNull($customer->id);
        $this->assertNotNull($supplier->id);
    }
}
