<?php

namespace Modules\User\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\User\Entities\Role;
use Modules\User\Support\PermissionCatalog;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class SampleRolesSeeder extends Seeder
{
    public const ROLE_MANAGER = 'Quản lý';
    public const ROLE_CASHIER = 'Thu ngân';
    public const ROLE_WAREHOUSE = 'Thủ kho';

    /**
     * Return canonical permission sets for the 3 Vietnamese sample roles.
     *
     * @return array<string, array<int, string>>
     */
    public static function roleDefinitions(): array
    {
        $managerPermissions = array_values(array_diff(
            PermissionCatalog::allTechnicalNames(),
            ['access_user_management']
        ));

        $cashierPermissions = [
            'edit_own_profile',
            // POS & Own Shift
            'create_pos_sales',
            'pos_discount',
            'pos_sell_on_credit',
            'manage_cash_shifts',
            // Orders, Online Orders, Shipments & Sales Returns
            'access_sales',
            'show_sales',
            'access_online_orders',
            'manage_online_orders',
            'access_shipments',
            'access_sale_returns',
            'create_sale_returns',
            'show_sale_returns',
            // Customers
            'access_customers',
            'create_customers',
            'edit_customers',
            'show_customers',
        ];

        $warehousePermissions = [
            'edit_own_profile',
            // Products, Categories, Units, Barcodes (NO view_cost_and_profit, NO access_price_lists)
            'access_products',
            'create_products',
            'edit_products',
            'show_products',
            'print_barcodes',
            'access_product_categories',
            'access_units',
            // Suppliers (for receiving & returning goods)
            'access_suppliers',
            'show_suppliers',
            // Purchases & Purchase Returns
            'access_purchases',
            'create_purchases',
            'show_purchases',
            'edit_purchases',
            'access_purchase_returns',
            'create_purchase_returns',
            'show_purchase_returns',
            'edit_purchase_returns',
            // Stocktakes, Write-offs, Adjustments
            'access_stocktakes',
            'create_stocktakes',
            'approve_stocktakes',
            'access_write_offs',
            'create_write_offs',
            'access_adjustments',
            'create_adjustments',
            'show_adjustments',
            'edit_adjustments',
            // Inventory Movement Report ONLY (cost/value columns masked without view_cost_and_profit)
            'access_inventory_report',
        ];

        return [
            self::ROLE_MANAGER => $managerPermissions,
            self::ROLE_CASHIER => $cashierPermissions,
            self::ROLE_WAREHOUSE => $warehousePermissions,
        ];
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionCatalog::allTechnicalNames() as $permName) {
            Permission::firstOrCreate(['name' => $permName]);
        }

        foreach (self::roleDefinitions() as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName]);
            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
