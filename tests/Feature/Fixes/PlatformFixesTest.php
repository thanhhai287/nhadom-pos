<?php

namespace Tests\Feature\Fixes;

use App\Http\Middleware\TrustProxies;
use App\Models\User;
use App\Support\SanitizedDataTablesExportHandler;
use Database\Seeders\SuperUserSeeder;
use Dotenv\Dotenv;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Entities\CustomerGroup;
use Modules\People\Entities\DebtAdjustment;
use Modules\People\Entities\LoyaltyTransaction;
use Modules\People\Entities\Supplier;
use Modules\People\Exports\CustomersExport;
use Modules\People\Services\LoyaltyService;
use Modules\Quotation\Entities\Quotation;
use Modules\Reports\Exports\InventoryMovementReportExport;
use Modules\Setting\Support\EnvFileWriter;
use Modules\User\Database\Seeders\PermissionsTableSeeder;
use Modules\User\Database\Seeders\SampleRolesSeeder;
use Modules\User\Entities\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PlatformFixesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param array<int, string> $permissions
     */
    private function userWithPermissions(string $roleName, array $permissions, array $attributes = []): User
    {
        $this->seedBaselineData();

        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $role->syncPermissions($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create(array_merge(['is_active' => 1], $attributes));
        $user->assignRole($role);

        return $user;
    }

    // ---------------------------------------------------------------- 1. Customer group upgrade

    public function test_nightly_group_upgrade_keeps_customers_in_manually_managed_groups(): void
    {
        $this->seedBaselineData();

        $silver = CustomerGroup::create([
            'name' => 'Bạc', 'code' => 'SILVER', 'default_discount_percent' => 2,
            'min_spend' => 1000000, 'auto_upgrade' => true, // VND (mutator x100)
        ]);
        $dealer = CustomerGroup::create([
            'name' => 'Đại lý', 'code' => 'DEALER', 'default_discount_percent' => 10,
            'min_spend' => 0, 'auto_upgrade' => false,
        ]);

        $dealerCustomer = Customer::factory()->create(['customer_group_id' => $dealer->id]);
        $plainCustomer = Customer::factory()->create(['customer_group_id' => null]);

        foreach ([$dealerCustomer, $plainCustomer] as $customer) {
            DB::table('sales')->insert([
                'date' => now(), 'reference' => 'SL-T' . $customer->id, 'customer_id' => $customer->id,
                'customer_name' => $customer->customer_name, 'tax_percentage' => 0, 'tax_amount' => 0,
                'discount_percentage' => 0, 'discount_amount' => 0, 'shipping_amount' => 0,
                'total_amount' => 200000000, 'paid_amount' => 200000000, 'due_amount' => 0,
                'status' => 'Completed', 'payment_status' => 'Paid', 'payment_method' => 'Cash',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        app(LoyaltyService::class)->upgradeCustomerGroups();

        $this->assertSame($dealer->id, (int) $dealerCustomer->fresh()->customer_group_id, 'Manual group must be kept.');
        $this->assertSame($silver->id, (int) $plainCustomer->fresh()->customer_group_id);
    }

    // ---------------------------------------------------------------- 2. Idempotent seeders

    public function test_seeders_are_idempotent_and_never_revoke_manual_role_edits(): void
    {
        $this->seedBaselineData();
        $this->seed(SampleRolesSeeder::class);
        $this->seed(SuperUserSeeder::class);

        $manager = Role::where('name', SampleRolesSeeder::ROLE_MANAGER)->firstOrFail();
        $cashier = Role::where('name', SampleRolesSeeder::ROLE_CASHIER)->firstOrFail();
        $admin = Role::where('name', 'Admin')->firstOrFail();

        $this->assertTrue($manager->hasPermissionTo('view_all_sales'));
        $this->assertTrue($admin->hasPermissionTo('view_all_sales'));
        $this->assertFalse($cashier->hasPermissionTo('view_all_sales'));

        // Shop owner customises roles and changes the super admin password.
        $manager->revokePermissionTo('delete_sales');
        $cashier->givePermissionTo('access_reports');
        $superAdmin = User::where('email', 'super.admin@test.com')->firstOrFail();
        $superAdmin->update(['password' => Hash::make('mat-khau-moi-2026')]);

        // A brand-new permission appears in a later release.
        Permission::where('name', 'view_all_sales')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(PermissionsTableSeeder::class);
        $this->seed(SampleRolesSeeder::class);
        $this->seed(SuperUserSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $manager = $manager->fresh();
        $cashier = $cashier->fresh();
        $this->assertFalse($manager->hasPermissionTo('delete_sales'), 'Manual revocation must survive a reseed.');
        $this->assertTrue($cashier->hasPermissionTo('access_reports'), 'Manual grant must survive a reseed.');
        $this->assertTrue($manager->hasPermissionTo('view_all_sales'), 'Newly introduced permission is granted to existing roles.');
        $this->assertTrue($admin->fresh()->hasPermissionTo('view_all_sales'));
        $this->assertFalse($cashier->hasPermissionTo('view_all_sales'));

        $this->assertSame(1, User::where('email', 'super.admin@test.com')->count());
        $this->assertSame(1, Role::where('name', 'Super Admin')->count());
        $this->assertTrue(Hash::check('mat-khau-moi-2026', $superAdmin->fresh()->password), 'Reseed must not reset the password.');
        $this->assertSame(
            Permission::count(),
            Permission::query()->distinct()->count('name'),
            'No duplicate permissions.'
        );
    }

    public function test_full_database_seeder_can_run_twice(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertSame(1, User::where('email', 'super.admin@test.com')->count());
        $this->assertSame(1, DB::table('settings')->count());
        $this->assertSame(1, DB::table('currencies')->where('code', 'USD')->count());
        $this->assertSame(1, DB::table('categories')->where('category_code', 'CA_01')->count());
    }

    // ---------------------------------------------------------------- 3. Ungated legacy routes

    public function test_quotation_pdf_and_mail_are_gated_and_mail_requires_post(): void
    {
        $cashier = $this->createCashierUser();
        $admin = $this->createAdminUser();

        $customer = Customer::factory()->create(['customer_email' => 'khach@example.com']);
        $quotation = Quotation::create([
            'date' => now()->toDateString(), 'customer_id' => $customer->id, 'customer_name' => $customer->customer_name,
            'tax_percentage' => 0, 'tax_amount' => 0, 'discount_percentage' => 0, 'discount_amount' => 0,
            'shipping_amount' => 0, 'total_amount' => 10000000, 'status' => 'Pending', 'note' => null,
        ]);

        $this->actingAs($cashier)->get(route('quotations.pdf', $quotation->id))->assertForbidden();

        Mail::fake();
        $this->actingAs($admin)->get('/quotation/mail/' . $quotation->id)->assertStatus(405);
        $this->actingAs($cashier)->post(route('quotation.email', $quotation->id))->assertForbidden();
        $this->assertSame('Pending', $quotation->fresh()->status);

        $this->actingAs($admin)->post(route('quotation.email', $quotation->id))->assertRedirect();
        $this->assertSame('Sent', $quotation->fresh()->status);
    }

    public function test_units_require_access_units_and_validate_operator(): void
    {
        $cashier = $this->createCashierUser();
        $warehouse = $this->userWithPermissions('Kho test', ['access_units']);

        $this->actingAs($cashier)->get(route('units.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('units.store'), ['name' => 'Thùng', 'short_name' => 'T'])->assertForbidden();

        $this->actingAs($warehouse)->get(route('units.index'))->assertOk();
        $this->actingAs($warehouse)
            ->post(route('units.store'), ['name' => 'Thùng', 'short_name' => 'T', 'operator' => '<script>', 'operation_value' => 'abc'])
            ->assertSessionHasErrors(['operator', 'operation_value']);
        $this->actingAs($warehouse)
            ->post(route('units.store'), ['name' => 'Thùng', 'short_name' => 'T', 'operator' => '*', 'operation_value' => 24])
            ->assertRedirect(route('units.index'));
        $this->assertDatabaseHas('units', ['name' => 'Thùng', 'operator' => '*']);
    }

    public function test_dashboard_hides_money_widgets_and_chart_without_permissions(): void
    {
        $cashier = $this->createCashierUser();
        $viewer = $this->userWithPermissions('Xem doanh thu', [
            'show_total_stats', 'show_weekly_sales_purchases', 'show_month_overview', 'show_notifications',
        ]);

        $cashierHome = $this->actingAs($cashier)->get(route('home'));
        $cashierHome->assertOk()
            ->assertDontSee('dashboardRevenueCashflowChart', false)
            ->assertDontSee('data-testid="attention-block"', false)
            ->assertDontSee('data-testid="top-products-card"', false);
        $this->assertArrayNotHasKey('net_revenue', $cashierHome->viewData('today_cards'));
        $this->assertArrayNotHasKey('cash_collected', $cashierHome->viewData('today_cards'));
        $this->actingAs($cashier)->getJson(route('dashboard.chart-data'))->assertForbidden();

        $viewerHome = $this->actingAs($viewer)->get(route('home'));
        $viewerHome->assertOk()
            ->assertSee('dashboardRevenueCashflowChart', false)
            ->assertSee('data-testid="attention-block"', false);
        $this->assertArrayHasKey('net_revenue', $viewerHome->viewData('today_cards'));

        // Without show_monthly_cashflow the cash in/out series are stripped from the chart API.
        $chart = $this->actingAs($viewer)->getJson(route('dashboard.chart-data'))->assertOk()->json();
        $this->assertArrayNotHasKey('cash_in', $chart);
        $this->assertArrayHasKey('net_revenue', $chart);

        $this->assertFalse(Route::has('payment-flow.chart'));
        $this->assertFalse(Route::has('current-month.chart'));
    }

    // ---------------------------------------------------------------- 4. Super Admin protection

    public function test_non_super_admin_cannot_touch_super_admin_or_delete_self_and_roles_are_validated(): void
    {
        $manager = $this->userWithPermissions('Quản trị nhân sự', ['access_user_management']);
        $superAdmin = $this->createAdminUser();
        $staffRole = Role::firstOrCreate(['name' => 'Nhân viên', 'guard_name' => 'web']);
        $staffRole->syncPermissions(['access_sales']);
        $staff = User::factory()->create(['is_active' => 1]);
        $staff->assignRole($staffRole);

        $this->actingAs($manager)->get(route('users.edit', $superAdmin->id))->assertForbidden();
        $this->actingAs($manager)->patch(route('users.update', $superAdmin->id), [
            'name' => 'Hacked', 'email' => $superAdmin->email, 'role' => 'Nhân viên', 'is_active' => 2,
        ])->assertForbidden();
        $this->actingAs($manager)->delete(route('users.destroy', $superAdmin->id))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $superAdmin->id, 'is_active' => 1]);

        // Cannot escalate someone to Super Admin.
        $this->actingAs($manager)->patch(route('users.update', $staff->id), [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'Super Admin', 'is_active' => 1,
        ])->assertForbidden();
        $this->assertFalse($staff->fresh()->hasRole('Super Admin'));

        // Unknown role / permission names are rejected.
        $this->actingAs($manager)->patch(route('users.update', $staff->id), [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'Không tồn tại', 'is_active' => 1,
        ])->assertSessionHasErrors('role');
        $this->actingAs($manager)->post(route('roles.store'), [
            'name' => 'Vai trò lạ', 'permissions' => ['access_sales', 'quyen_khong_ton_tai'],
        ])->assertSessionHasErrors('permissions.1');
        $this->assertDatabaseMissing('roles', ['name' => 'Vai trò lạ']);

        // Super Admin role cannot be edited by non super admins nor deleted by anyone.
        $superRole = Role::where('name', 'Super Admin')->firstOrFail();
        $this->actingAs($manager)->get(route('roles.edit', $superRole->id))->assertForbidden();
        $this->actingAs($superAdmin)->delete(route('roles.destroy', $superRole->id))->assertForbidden();

        // Cannot delete yourself.
        $this->actingAs($manager)->delete(route('users.destroy', $manager->id))->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', ['id' => $manager->id]);

        // Super Admin can still manage the staff member normally.
        $this->actingAs($superAdmin)->patch(route('users.update', $staff->id), [
            'name' => 'Nhân viên mới', 'email' => $staff->email, 'role' => 'Nhân viên', 'is_active' => 1,
        ])->assertRedirect(route('users.index'));
        $this->assertSame('Nhân viên mới', $staff->fresh()->name);
    }

    // ---------------------------------------------------------------- 5. Inactive users

    public function test_deactivated_user_session_is_terminated_and_login_is_refused(): void
    {
        $user = $this->createCashierUser(['password' => Hash::make('12345678')]);

        $this->actingAs($user)->get(route('home'))->assertOk();

        $user->update(['is_active' => 2]);

        $this->actingAs($user->fresh())->get(route('home'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('account_deactivated');
        $this->assertGuest();

        $this->actingAs($user->fresh())->getJson(route('dashboard.chart-data'))->assertStatus(401);

        $this->post(route('login'), ['email' => $user->email, 'password' => '12345678'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('account_deactivated', 'Tài khoản của bạn đã bị ngừng hoạt động. Vui lòng liên hệ quản trị viên.');
        $this->assertGuest();
    }

    // ---------------------------------------------------------------- 6. Cashbook

    public function test_cashbook_closing_balance_ignores_list_filters_and_reserved_types_and_linked_vouchers_are_protected(): void
    {
        $admin = $this->createAdminUser();
        $service = app(CashbookService::class);
        $account = CashAccount::where('code', CashAccount::CODE_CASH_MAIN)->firstOrFail();

        $service->record(['kind' => CashVoucher::KIND_RECEIPT, 'type_code' => CashVoucherType::CODE_OTHER_INCOME,
            'cash_account_id' => $account->id, 'amount' => 100000, 'user_id' => $admin->id]);
        $service->record(['kind' => CashVoucher::KIND_PAYMENT, 'type_code' => CashVoucherType::CODE_OTHER_EXPENSE,
            'cash_account_id' => $account->id, 'amount' => 30000, 'user_id' => $admin->id]);

        $base = ['cash_account_id' => $account->id, 'start_date' => now()->toDateString(), 'end_date' => now()->toDateString()];
        $unfiltered = $service->periodSummary($base);
        $receiptsOnly = $service->periodSummary($base + ['kind' => CashVoucher::KIND_RECEIPT]);

        $this->assertSame(100000, $receiptsOnly['total_receipts']);
        $this->assertSame(0, $receiptsOnly['total_payments']);
        $this->assertSame($unfiltered['closing_balance'], $receiptsOnly['closing_balance']);
        $this->assertSame($service->balance($account->id), $receiptsOnly['closing_balance']);
        $this->assertTrue($receiptsOnly['is_filtered']);

        // Manual voucher with a system-generated type is rejected.
        $saleReceiptType = CashVoucherType::where('code', CashVoucherType::CODE_SALE_RECEIPT)->firstOrFail();
        $this->actingAs($admin)->postJson(route('cashbook.vouchers.store'), [
            'kind' => 'receipt', 'type_id' => $saleReceiptType->id, 'cash_account_id' => $account->id, 'amount' => 50000,
        ])->assertStatus(422)->assertJsonValidationErrors('type_id');

        // A voucher generated from a still-existing source document cannot be voided from the cashbook.
        $customer = Customer::factory()->create();
        $adjustment = DebtAdjustment::create([
            'adjustable_type' => $customer->getMorphClass(), 'adjustable_id' => $customer->id,
            'amount' => -1000000, 'note' => 'Thu nợ', 'user_id' => $admin->id, 'adjusted_at' => now(),
        ]);
        $linked = $service->record(['kind' => CashVoucher::KIND_RECEIPT, 'type_code' => CashVoucherType::CODE_CUSTOMER_DEBT_COLLECTION,
            'cash_account_id' => $account->id, 'amount' => 10000, 'reference' => $adjustment, 'user_id' => $admin->id]);
        $this->actingAs($admin)->postJson(route('cashbook.vouchers.void', $linked->id), ['void_reason' => 'Thử hủy'])
            ->assertStatus(422)->assertJsonValidationErrors('voucher');
        $this->assertNull($linked->fresh()->deleted_at);

        $manual = CashVoucher::where('type_id', CashVoucherType::where('code', CashVoucherType::CODE_OTHER_EXPENSE)->value('id'))->firstOrFail();
        $this->actingAs($admin)->postJson(route('cashbook.vouchers.void', $manual->id), ['void_reason' => 'Nhập sai'])->assertOk();
    }

    public function test_voucher_codes_come_from_a_locked_shared_sequence_across_accounts(): void
    {
        $this->createAdminUser();
        $service = app(CashbookService::class);
        $cash = CashAccount::where('code', CashAccount::CODE_CASH_MAIN)->firstOrFail();
        $bank = CashAccount::where('code', CashAccount::CODE_BANK_MAIN)->firstOrFail();

        $this->assertTrue(Schema::hasTable('cash_voucher_sequences'));

        $codes = [];
        foreach ([$cash, $bank, $cash, $bank] as $account) {
            $codes[] = $service->record(['kind' => CashVoucher::KIND_RECEIPT, 'type_code' => CashVoucherType::CODE_OTHER_INCOME,
                'cash_account_id' => $account->id, 'amount' => 1000])->code;
        }

        $this->assertSame($codes, array_unique($codes));
        $lastNumber = (int) DB::table('cash_voucher_sequences')->where('prefix', 'PT')->value('last_number');
        $this->assertSame(make_reference_id('PT', $lastNumber), end($codes));

        // A sequence lagging behind existing data never produces a duplicate code.
        DB::table('cash_voucher_sequences')->where('prefix', 'PT')->update(['last_number' => 0]);
        $next = $service->record(['kind' => CashVoucher::KIND_RECEIPT, 'type_code' => CashVoucherType::CODE_OTHER_INCOME,
            'cash_account_id' => $bank->id, 'amount' => 1000])->code;
        $this->assertNotContains($next, $codes);
    }

    // ---------------------------------------------------------------- 7. Customer / supplier delete

    public function test_customers_and_suppliers_with_debt_or_history_cannot_be_deleted(): void
    {
        $admin = $this->createAdminUser();

        $withDebt = Customer::factory()->create(['debt_amount' => 5000000]);
        $withHistory = Customer::factory()->create();
        LoyaltyTransaction::create([
            'customer_id' => $withHistory->id, 'type' => LoyaltyTransaction::TYPE_MANUAL_ADJUST, 'points' => 5,
            'balance_before' => 0, 'balance_after' => 5, 'note' => 'Tặng điểm', 'created_at' => now(),
        ]);
        $clean = Customer::factory()->create();

        $this->actingAs($admin)->delete(route('customers.destroy', $withDebt->id))->assertRedirect(route('customers.index'));
        $this->actingAs($admin)->delete(route('customers.destroy', $withHistory->id))->assertRedirect(route('customers.index'));
        $this->actingAs($admin)->delete(route('customers.destroy', $clean->id))->assertRedirect(route('customers.index'));

        $this->assertDatabaseHas('customers', ['id' => $withDebt->id, 'debt_amount' => 5000000]);
        $this->assertDatabaseHas('customers', ['id' => $withHistory->id]);
        $this->assertDatabaseMissing('customers', ['id' => $clean->id]);

        $supplierWithDebt = Supplier::factory()->create(['debt_amount' => 1000000]);
        $supplierClean = Supplier::factory()->create();
        $this->actingAs($admin)->delete(route('suppliers.destroy', $supplierWithDebt->id))->assertRedirect(route('suppliers.index'));
        $this->actingAs($admin)->delete(route('suppliers.destroy', $supplierClean->id))->assertRedirect(route('suppliers.index'));
        $this->assertDatabaseHas('suppliers', ['id' => $supplierWithDebt->id]);
        $this->assertDatabaseMissing('suppliers', ['id' => $supplierClean->id]);
    }

    // ---------------------------------------------------------------- 8. Legacy expenses retired

    public function test_legacy_expense_write_routes_are_retired_and_index_is_read_only(): void
    {
        $admin = $this->createAdminUser();

        $this->assertFalse(Route::has('expenses.create'));
        $this->assertFalse(Route::has('expenses.store'));
        $this->assertFalse(Route::has('expenses.update'));
        $this->assertFalse(Route::has('expenses.destroy'));
        $this->assertFalse(Route::has('expense-categories.index'));

        $this->actingAs($admin)->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('data-testid="expenses-retired-notice"', false);
        $this->assertTrue(array_key_exists('cashbook:migrate-expenses', \Illuminate\Support\Facades\Artisan::all()));
    }

    // ---------------------------------------------------------------- 9. SMTP .env injection

    public function test_smtp_settings_cannot_inject_env_variables_and_password_is_not_echoed(): void
    {
        $admin = $this->createAdminUser();

        $dir = sys_get_temp_dir() . '/nd-env-' . uniqid();
        mkdir($dir);
        $original = "APP_NAME=Test\nAPP_DEBUG=false\nMAIL_MAILER=smtp\nMAIL_HOST=old.host\nMAIL_PORT=25\nMAIL_PASSWORD=old-secret\n";
        file_put_contents($dir . '/.env', $original);
        $this->app->useEnvironmentPath($dir);
        $this->app->loadEnvironmentFrom('.env');

        try {
            $this->actingAs($admin)->patch(route('settings.smtp.update'), [
                'mail_mailer' => 'smtp',
                'mail_host' => "smtp.gmail.com\nAPP_DEBUG=true",
                'mail_port' => 587,
                'mail_from_name' => "Shop\nAPP_KEY=evil",
            ])->assertSessionHasErrors(['mail_host', 'mail_from_name']);
            $this->assertSame($original, file_get_contents($dir . '/.env'));

            $this->actingAs($admin)->patch(route('settings.smtp.update'), [
                'mail_mailer' => 'smtp',
                'mail_host' => 'smtp.gmail.com',
                'mail_port' => 587,
                'mail_username' => 'shop@gmail.com',
                'mail_password' => 'p"a$s\'w ${APP',
                'mail_encryption' => 'tls',
                'mail_from_address' => 'shop@gmail.com',
                'mail_from_name' => 'Nhà Đòm "POS" $HOME',
            ])->assertSessionHasErrors('mail_password');

            $this->actingAs($admin)->patch(route('settings.smtp.update'), [
                'mail_mailer' => 'smtp',
                'mail_host' => 'smtp.gmail.com',
                'mail_port' => 587,
                'mail_username' => 'shop@gmail.com',
                'mail_password' => 'p"a$s w#1',
                'mail_encryption' => 'tls',
                'mail_from_address' => 'shop@gmail.com',
                'mail_from_name' => 'Nhà Đòm "POS" ${APP_KEY}',
            ])->assertSessionHasNoErrors()->assertRedirect(route('settings.index'));

            $parsed = Dotenv::parse((string) file_get_contents($dir . '/.env'));
            $this->assertSame('false', $parsed['APP_DEBUG']);
            $this->assertSame('smtp.gmail.com', $parsed['MAIL_HOST']);
            $this->assertSame('587', $parsed['MAIL_PORT']);
            $this->assertSame('p"a$s w#1', $parsed['MAIL_PASSWORD']);
            $this->assertSame('Nhà Đòm "POS" ${APP_KEY}', $parsed['MAIL_FROM_NAME']);
            $this->assertSame(['APP_NAME', 'APP_DEBUG', 'MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_PASSWORD', 'MAIL_USERNAME', 'MAIL_ENCRYPTION', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME'], array_keys($parsed));

            // Leaving the password blank keeps the stored password.
            $this->actingAs($admin)->patch(route('settings.smtp.update'), [
                'mail_mailer' => 'smtp', 'mail_host' => 'smtp.gmail.com', 'mail_port' => 465,
                'mail_from_name' => 'Nhà Đòm',
            ])->assertSessionHasNoErrors();
            $this->assertSame('p"a$s w#1', Dotenv::parse((string) file_get_contents($dir . '/.env'))['MAIL_PASSWORD']);
        } finally {
            @unlink($dir . '/.env');
            @rmdir($dir);
        }

        config(['mail.mailers.smtp.password' => 'MatKhauSieuBiMat-123']);
        $this->actingAs($admin)->get(route('settings.index'))
            ->assertOk()
            ->assertDontSee('MatKhauSieuBiMat-123');

        $this->expectException(\InvalidArgumentException::class);
        EnvFileWriter::formatValue("abc\nAPP_DEBUG=true");
    }

    // ---------------------------------------------------------------- 10. Trusted proxies

    public function test_forwarded_headers_are_ignored_unless_proxy_is_configured(): void
    {
        $makeRequest = static function (): Request {
            return Request::create('/', 'GET', [], [], [], [
                'REMOTE_ADDR' => '10.0.0.5',
                'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
            ]);
        };

        config(['trustedproxy.proxies' => null]);
        $request = $makeRequest();
        (new TrustProxies())->handle($request, static fn () => response('ok'));
        $this->assertSame('10.0.0.5', $request->ip());

        config(['trustedproxy.proxies' => '10.0.0.0/8']);
        $request = $makeRequest();
        (new TrustProxies())->handle($request, static fn () => response('ok'));
        $this->assertSame('203.0.113.9', $request->ip());

        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
    }

    // ---------------------------------------------------------------- 11. Toast HTML injection

    public function test_sweetalert_toast_renders_user_text_as_plain_text(): void
    {
        session()->flash('alert.config', json_encode([
            'title' => 'Đã xóa "<img src=x onerror=alert(1)>"</script><script>alert(2)</script>',
            'icon' => 'success',
            'toast' => true,
        ]));

        $html = view('sweetalert::alert')->render();

        $this->assertStringContainsString('"titleText"', $html);
        $this->assertStringNotContainsString('"title"', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('</script><script>alert(2)', $html);
        $this->assertStringContainsString('u003Cimg src=x', $html);
    }

    // ---------------------------------------------------------------- 12. Excel formula injection

    public function test_customer_report_and_datatable_exports_neutralise_formulas(): void
    {
        $this->seedBaselineData();

        $customer = Customer::factory()->create([
            'customer_name' => '=HYPERLINK("http://evil","Bấm")',
            'address' => '@SUM(A1:A9)',
        ]);
        $row = (new CustomersExport())->map($customer->load(['province', 'ward']));
        $this->assertSame("'=HYPERLINK(\"http://evil\",\"Bấm\")", $row[0]);
        $this->assertSame("'@SUM(A1:A9)", $row[5]);

        $export = new InventoryMovementReportExport([
            'can_view_cost' => false,
            'rows' => [[
                'product_code' => '+cmd', 'product_name' => '=1+1', 'category_name' => 'Đồ uống', 'unit_name' => 'Ly',
                'opening_qty' => -2, 'in_qty' => 0, 'out_qty' => 0, 'closing_qty' => -2,
            ]],
            'totals' => [],
        ]);
        $first = $export->array()[0];
        $this->assertSame("'+cmd", $first[0]);
        $this->assertSame("'=1+1", $first[1]);
        $this->assertSame(-2, $first[4]);

        $handler = new SanitizedDataTablesExportHandler(collect([
            ['Tên' => '=cmd|calc', 'Số tiền' => '-15.000 ₫', 'SL' => 3],
        ]));
        $this->assertSame(['Tên' => "'=cmd|calc", 'Số tiền' => '-15.000 ₫', 'SL' => 3], $handler->collection()->first());
    }

    // ---------------------------------------------------------------- 13. Indexes & activity log

    public function test_date_indexes_activitylog_cleanup_schedule_and_hidden_log_attributes(): void
    {
        foreach ([
            'sales' => 'sales_status_date_idx',
            'purchases' => 'purchases_date_idx',
            'stock_movements' => 'stock_movements_created_at_idx',
            'activity_log' => 'activity_log_created_at_idx',
        ] as $table => $index) {
            $this->assertTrue(
                DB::table('information_schema.statistics')
                    ->where('table_schema', DB::connection()->getDatabaseName())
                    ->where('table_name', $table)
                    ->where('index_name', $index)
                    ->exists(),
                "Missing index {$index}"
            );
        }

        $this->assertSame(365, config('activitylog.delete_records_older_than_days'));
        $events = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command);
        $this->assertTrue($events->contains(fn (string $cmd) => str_contains($cmd, 'activitylog:clean')));

        $auditor = $this->userWithPermissions('Kiểm soát', ['access_activity_log']);
        $subject = Customer::factory()->create();
        activity('product')
            ->performedOn($subject)
            ->event('updated')
            ->withProperties([
                'attributes' => ['product_name' => 'Trà sữa', 'product_cost' => 13579, 'public_order_token' => 'tok-abc-987'],
                'old' => ['product_name' => 'Trà', 'product_cost' => 24680, 'public_order_token' => 'tok-old-123'],
            ])
            ->log('updated');

        $this->actingAs($auditor)->get(route('activity-logs.index'))
            ->assertOk()
            ->assertSee('Trà sữa')
            ->assertDontSee('13.579')
            ->assertDontSee('24.680')
            ->assertDontSee('tok-abc-987')
            ->assertDontSee('tok-old-123');

        $admin = $this->createAdminUser();
        $this->actingAs($admin)->get(route('activity-logs.index'))
            ->assertOk()
            ->assertSee('13.579')
            ->assertDontSee('tok-abc-987');
    }

    // ---------------------------------------------------------------- 14. cash_shifts FK

    public function test_user_with_shift_history_cannot_be_deleted_and_fk_is_restrict(): void
    {
        $admin = $this->createAdminUser();
        $cashier = $this->createCashierUser();

        DB::table('cash_shifts')->insert([
            'user_id' => $cashier->id, 'opened_at' => now(), 'opening_cash' => 0, 'status' => 'closed',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('users.destroy', $cashier->id))->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', ['id' => $cashier->id]);
        $this->assertSame(1, DB::table('cash_shifts')->where('user_id', $cashier->id)->count());

        $rule = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', 'cash_shifts')
            ->where('REFERENCED_TABLE_NAME', 'users')
            ->value('DELETE_RULE');
        $this->assertSame('RESTRICT', $rule);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('users')->where('id', $cashier->id)->delete();
    }
}
