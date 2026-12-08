<?php

namespace Modules\User\Support;

class PermissionCatalog
{
    /**
     * Ordered business groups of all technical permissions with Vietnamese display labels.
     *
     * @return array<string, array{title: string, icon: string, permissions: array<string, string>}>
     */
    public static function groups(): array
    {
        return [
            'dashboard' => [
                'title' => 'Bảng điều khiển & Bảo mật giá vốn',
                'icon' => 'bi-speedometer2',
                'permissions' => [
                    'show_total_stats' => 'Xem thống kê tổng quan',
                    'show_month_overview' => 'Xem tổng quan trong tháng',
                    'show_weekly_sales_purchases' => 'Xem biểu đồ doanh thu',
                    'show_monthly_cashflow' => 'Xem biểu đồ dòng tiền',
                    'show_notifications' => 'Xem cảnh báo vận hành',
                    'view_cost_and_profit' => 'Xem giá vốn & lợi nhuận',
                ],
            ],
            'sales_pos' => [
                'title' => 'Bán hàng, POS & Khuyến mãi',
                'icon' => 'bi-cart-check',
                'permissions' => [
                    'create_pos_sales' => 'Bán hàng tại quầy (POS)',
                    'pos_discount' => 'Áp dụng chiết khấu tại POS',
                    'pos_sell_on_credit' => 'Bán ghi nợ tại POS',
                    'manage_cash_shifts' => 'Mở / kết ca bán hàng của mình',
                    'view_all_cash_shifts' => 'Xem toàn bộ ca bán hàng',
                    'access_sales' => 'Xem danh sách đơn bán hàng',
                    'view_all_sales' => 'Xem đơn bán hàng của mọi nhân viên',
                    'create_sales' => 'Tạo đơn bán hàng',
                    'show_sales' => 'Xem chi tiết đơn bán hàng',
                    'edit_sales' => 'Chỉnh sửa đơn bán hàng',
                    'delete_sales' => 'Xóa đơn bán hàng',
                    'access_sale_payments' => 'Quản lý thanh toán đơn bán',
                    'access_sale_returns' => 'Xem danh sách trả hàng bán',
                    'create_sale_returns' => 'Tạo phiếu trả hàng bán',
                    'show_sale_returns' => 'Xem chi tiết trả hàng bán',
                    'edit_sale_returns' => 'Chỉnh sửa phiếu trả hàng bán',
                    'delete_sale_returns' => 'Xóa phiếu trả hàng bán',
                    'access_sale_return_payments' => 'Quản lý hoàn tiền trả hàng bán',
                    'access_promotions' => 'Xem chương trình khuyến mãi',
                    'manage_promotions' => 'Tạo / sửa chương trình khuyến mãi',
                    'access_vouchers' => 'Xem mã giảm giá (Voucher)',
                    'manage_vouchers' => 'Tạo / phát hành mã giảm giá (Voucher)',
                    'access_einvoices' => 'Xem danh sách & tra cứu hóa đơn điện tử',
                    'manage_einvoices' => 'Phát hành & hủy hóa đơn điện tử',
                    'access_online_orders' => 'Xem danh sách đơn đặt hàng trực tuyến',
                    'manage_online_orders' => 'Xác nhận, hoàn thành & hủy đơn đặt hàng trực tuyến',
                    'access_shipments' => 'Xem danh sách vận đơn & in nhãn giao hàng',
                    'manage_shipments' => 'Tạo vận đơn, đồng bộ, hủy & đối soát thu hộ COD',
                    'access_quotations' => 'Xem danh sách báo giá',
                    'create_quotations' => 'Tạo báo giá',
                    'show_quotations' => 'Xem chi tiết báo giá',
                    'edit_quotations' => 'Chỉnh sửa báo giá',
                    'delete_quotations' => 'Xóa báo giá',
                    'create_quotation_sales' => 'Tạo đơn bán từ báo giá',
                    'send_quotation_mails' => 'Gửi email báo giá',
                ],
            ],
            'products' => [
                'title' => 'Hàng hóa & Bảng giá',
                'icon' => 'bi-box-seam',
                'permissions' => [
                    'access_products' => 'Xem danh sách sản phẩm & thẻ kho',
                    'show_products' => 'Xem chi tiết sản phẩm',
                    'create_products' => 'Thêm sản phẩm & nhập Excel',
                    'edit_products' => 'Chỉnh sửa sản phẩm',
                    'delete_products' => 'Xóa sản phẩm',
                    'access_product_categories' => 'Quản lý danh mục sản phẩm',
                    'print_barcodes' => 'In tem mã vạch',
                    'access_price_lists' => 'Xem bảng giá & giá sỉ',
                    'manage_price_lists' => 'Tạo / sửa bảng giá & giá sỉ',
                    'access_units' => 'Quản lý đơn vị tính',
                ],
            ],
            'inventory_purchases' => [
                'title' => 'Kho hàng & Nhập hàng',
                'icon' => 'bi-clipboard-check',
                'permissions' => [
                    'access_purchases' => 'Xem danh sách phiếu nhập hàng',
                    'create_purchases' => 'Tạo phiếu nhập hàng',
                    'show_purchases' => 'Xem chi tiết phiếu nhập hàng',
                    'edit_purchases' => 'Chỉnh sửa phiếu nhập hàng',
                    'delete_purchases' => 'Xóa phiếu nhập hàng',
                    'access_purchase_payments' => 'Quản lý thanh toán nhập hàng',
                    'access_purchase_returns' => 'Xem danh sách trả hàng nhập',
                    'create_purchase_returns' => 'Tạo phiếu trả hàng nhập',
                    'show_purchase_returns' => 'Xem chi tiết trả hàng nhập',
                    'edit_purchase_returns' => 'Chỉnh sửa phiếu trả hàng nhập',
                    'delete_purchase_returns' => 'Xóa phiếu trả hàng nhập',
                    'access_purchase_return_payments' => 'Quản lý thu hoàn trả hàng nhập',
                    'access_stocktakes' => 'Xem phiếu kiểm kho',
                    'create_stocktakes' => 'Tạo & đếm phiếu kiểm kho',
                    'approve_stocktakes' => 'Cân bằng / duyệt phiếu kiểm kho',
                    'access_write_offs' => 'Xem phiếu xuất hủy kho',
                    'create_write_offs' => 'Tạo phiếu xuất hủy kho',
                    'access_adjustments' => 'Xem phiếu điều chỉnh kho',
                    'create_adjustments' => 'Tạo phiếu điều chỉnh kho',
                    'show_adjustments' => 'Xem chi tiết điều chỉnh kho',
                    'edit_adjustments' => 'Chỉnh sửa phiếu điều chỉnh kho',
                    'delete_adjustments' => 'Xóa phiếu điều chỉnh kho',
                ],
            ],
            'customers_suppliers_debts' => [
                'title' => 'Khách hàng, Nhà cung cấp & Công nợ',
                'icon' => 'bi-people',
                'permissions' => [
                    'access_customers' => 'Xem danh sách khách hàng',
                    'show_customers' => 'Xem hồ sơ khách hàng',
                    'create_customers' => 'Thêm khách hàng & nhập Excel',
                    'edit_customers' => 'Chỉnh sửa khách hàng',
                    'delete_customers' => 'Xóa khách hàng',
                    'manage_customer_groups' => 'Quản lý nhóm khách hàng',
                    'adjust_loyalty_points' => 'Điều chỉnh điểm tích lũy',
                    'access_suppliers' => 'Xem danh sách nhà cung cấp',
                    'show_suppliers' => 'Xem chi tiết nhà cung cấp',
                    'create_suppliers' => 'Thêm nhà cung cấp',
                    'edit_suppliers' => 'Chỉnh sửa nhà cung cấp',
                    'delete_suppliers' => 'Xóa nhà cung cấp',
                    'access_debts' => 'Xem sổ công nợ khách hàng & NCC',
                    'collect_customer_debt' => 'Thu nợ khách hàng & gửi nhắc nợ',
                    'pay_supplier_debt' => 'Thanh toán nợ nhà cung cấp',
                    'manage_credit_limits' => 'Cấu hình hạn mức & điều chỉnh nợ',
                ],
            ],
            'cashbook_expenses' => [
                'title' => 'Sổ quỹ & Thu chi',
                'icon' => 'bi-wallet2',
                'permissions' => [
                    'access_cashbook' => 'Xem sổ quỹ & phiếu thu chi',
                    'create_cash_vouchers' => 'Lập phiếu thu / chi / chuyển quỹ',
                    'void_cash_vouchers' => 'Hủy phiếu thu / phiếu chi',
                    'manage_cash_accounts' => 'Quản lý quỹ & tài khoản ngân hàng',
                    'access_expenses' => 'Xem danh sách chi phí (cũ)',
                    'create_expenses' => 'Tạo khoản chi phí (cũ)',
                    'edit_expenses' => 'Chỉnh sửa chi phí (cũ)',
                    'delete_expenses' => 'Xóa chi phí (cũ)',
                    'access_expense_categories' => 'Quản lý danh mục chi phí (cũ)',
                ],
            ],
            'reports' => [
                'title' => 'Báo cáo thống kê',
                'icon' => 'bi-graph-up',
                'permissions' => [
                    'access_reports' => 'Xem báo cáo bán hàng & cuối ngày',
                    'access_inventory_report' => 'Xem báo cáo xuất nhập tồn',
                    'access_profit_loss_report' => 'Xem báo cáo lãi lỗ (KQKD)',
                ],
            ],
            'system_settings' => [
                'title' => 'Hệ thống & Quản trị nhân sự',
                'icon' => 'bi-gear',
                'permissions' => [
                    'edit_own_profile' => 'Cập nhật hồ sơ cá nhân',
                    'access_user_management' => 'Quản lý nhân viên & phân quyền vai trò',
                    'access_activity_log' => 'Xem nhật ký hoạt động hệ thống',
                    'access_settings' => 'Cấu hình cài đặt cửa hàng',
                    'access_currencies' => 'Xem danh mục tiền tệ',
                    'create_currencies' => 'Thêm tiền tệ',
                    'edit_currencies' => 'Chỉnh sửa tiền tệ',
                    'delete_currencies' => 'Xóa tiền tệ',
                ],
            ],
        ];
    }

    /**
     * Flat map of [technical_permission_name => vietnamese_label].
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $flat = [];
        foreach (self::groups() as $group) {
            foreach ($group['permissions'] as $name => $label) {
                $flat[$name] = $label;
            }
        }

        return $flat;
    }

    /**
     * Resolve Vietnamese label for a technical permission name.
     */
    public static function label(string $permission): string
    {
        $labels = self::labels();

        return $labels[$permission] ?? $permission;
    }

    /**
     * Return all technical permission names declared in the catalog.
     *
     * @return array<int, string>
     */
    public static function allTechnicalNames(): array
    {
        return array_keys(self::labels());
    }
}
