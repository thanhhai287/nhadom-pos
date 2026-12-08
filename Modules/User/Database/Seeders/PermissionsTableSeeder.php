<?php

namespace Modules\User\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Database\Eloquent\Model;
use Modules\User\Entities\Role;
use Modules\User\Support\PermissionSeeding;

class PermissionsTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $permissions = [
            //User Mangement
            'edit_own_profile',
            'access_user_management',
            //Dashboard & Profit Visibility
            'show_total_stats',
            'show_month_overview',
            'show_weekly_sales_purchases',
            'show_monthly_cashflow',
            'show_notifications',
            'view_cost_and_profit',
            //Products
            'access_products',
            'create_products',
            'show_products',
            'edit_products',
            'delete_products',
            //Product Categories
            'access_product_categories',
            //Price Lists & Customer Groups (T21)
            'access_price_lists',
            'manage_price_lists',
            'manage_customer_groups',
            //Barcode Printing
            'print_barcodes',
            //Adjustments
            'access_adjustments',
            'create_adjustments',
            'show_adjustments',
            'edit_adjustments',
            'delete_adjustments',
            //Stocktakes & Write-offs (T19)
            'access_stocktakes',
            'create_stocktakes',
            'approve_stocktakes',
            'access_write_offs',
            'create_write_offs',
            //Quotaions
            'access_quotations',
            'create_quotations',
            'show_quotations',
            'edit_quotations',
            'delete_quotations',
            //Create Sale From Quotation
            'create_quotation_sales',
            //Send Quotation On Email
            'send_quotation_mails',
            //Expenses
            'access_expenses',
            'create_expenses',
            'edit_expenses',
            'delete_expenses',
            //Expense Categories
            'access_expense_categories',
            //Cashbook (T22)
            'access_cashbook',
            'create_cash_vouchers',
            'void_cash_vouchers',
            'manage_cash_accounts',
            //Debts & Credit Limits (T23)
            'access_debts',
            'collect_customer_debt',
            'pay_supplier_debt',
            'manage_credit_limits',
            //Customers
            'access_customers',
            'create_customers',
            'show_customers',
            'edit_customers',
            'delete_customers',
            'adjust_loyalty_points',
            //Suppliers
            'access_suppliers',
            'create_suppliers',
            'show_suppliers',
            'edit_suppliers',
            'delete_suppliers',
            //Sales
            'access_sales',
            'create_sales',
            'show_sales',
            'edit_sales',
            'delete_sales',
            'view_all_sales',
            //POS Sale
            'create_pos_sales',
            'pos_discount',
            'pos_sell_on_credit',
            //Promotions (T25)
            'access_promotions',
            'manage_promotions',
            //Vouchers (T26)
            'access_vouchers',
            'manage_vouchers',
            //E-Invoices (T32)
            'access_einvoices',
            'manage_einvoices',
            //Online Orders (T37)
            'access_online_orders',
            'manage_online_orders',
            //Shipments & COD Reconciliation (T38)
            'access_shipments',
            'manage_shipments',
            //Cash Shifts
            'manage_cash_shifts',
            'view_all_cash_shifts',
            //Sale Payments
            'access_sale_payments',
            //Sale Returns
            'access_sale_returns',
            'create_sale_returns',
            'show_sale_returns',
            'edit_sale_returns',
            'delete_sale_returns',
            //Sale Return Payments
            'access_sale_return_payments',
            //Purchases
            'access_purchases',
            'create_purchases',
            'show_purchases',
            'edit_purchases',
            'delete_purchases',
            //Purchase Payments
            'access_purchase_payments',
            //Purchase Returns
            'access_purchase_returns',
            'create_purchase_returns',
            'show_purchase_returns',
            'edit_purchase_returns',
            'delete_purchase_returns',
            //Purchase Return Payments
            'access_purchase_return_payments',
            //Reports
            'access_reports',
            'access_inventory_report',
            'access_profit_loss_report',
            //Currencies
            'access_currencies',
            'create_currencies',
            'edit_currencies',
            'delete_currencies',
            //Settings
            'access_settings',
            //Units
            'access_units',
            //Activity Log
            'access_activity_log'
        ];

        // Chạy lại an toàn: chỉ tạo quyền còn thiếu; vai trò Admin đã tồn tại chỉ được bổ sung quyền
        // mới, không bị thu hồi các chỉnh sửa tay (xem PermissionSeeding).
        PermissionSeeding::beginRun();
        PermissionSeeding::ensurePermissions($permissions);

        PermissionSeeding::seedRole(
            'Admin',
            array_values(array_diff($permissions, ['access_user_management']))
        );
    }
}
