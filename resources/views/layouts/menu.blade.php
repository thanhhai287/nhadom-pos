<li class="c-sidebar-nav-item {{ request()->routeIs('home') ? 'c-active' : '' }}">
    <a class="c-sidebar-nav-link" href="{{ route('home') }}">
        <i class="c-sidebar-nav-icon bi bi-house" style="line-height: 1;"></i> Trang chủ
    </a>
</li>

@canany(['create_pos_sales', 'access_sales', 'access_online_orders', 'access_shipments', 'access_sale_returns', 'create_sale_returns', 'manage_cash_shifts', 'view_all_cash_shifts', 'access_promotions', 'access_vouchers', 'access_einvoices', 'access_quotations'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('app.pos.*') || request()->routeIs('sales.*') || request()->routeIs('online-orders.*') || request()->routeIs('shipments.*') || request()->routeIs('sale-payments*') || request()->routeIs('sale-returns.*') || request()->routeIs('sale-return-payments.*') || request()->routeIs('cash-shifts.*') || request()->routeIs('promotions.*') || request()->routeIs('vouchers.*') || request()->routeIs('einvoices.*') || request()->routeIs('quotations.*') || request()->routeIs('quotation-sales.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-cart-check" style="line-height: 1;"></i> Bán hàng
            @if(($pendingOnlineOrdersCount ?? 0) > 0)
                <span class="badge badge-danger ml-auto" data-testid="sidebar-sales-online-count">{{ $pendingOnlineOrdersCount }}</span>
            @endif
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('create_pos_sales')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('app.pos.index') ? 'c-active' : '' }}" href="{{ route('app.pos.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-shop" style="line-height: 1;"></i> Bán hàng tại quầy (POS)
                    </a>
                </li>
            @endcan
            @can('access_online_orders')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('online-orders.*') ? 'c-active' : '' }}" href="{{ route('online-orders.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-globe2" style="line-height: 1;"></i> Đơn đặt hàng Online
                        @if(($pendingOnlineOrdersCount ?? 0) > 0)
                            <span class="badge badge-danger ml-auto" data-testid="menu-online-orders-badge">{{ $pendingOnlineOrdersCount }}</span>
                        @endif
                    </a>
                </li>
            @endcan
            @can('access_sales')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('sales.*') ? 'c-active' : '' }}" href="{{ route('sales.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-receipt" style="line-height: 1;"></i> Đơn bán hàng
                    </a>
                </li>
            @endcan
            @can('access_quotations')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('quotations.*') || request()->routeIs('quotation-sales.*') ? 'c-active' : '' }}" href="{{ route('quotations.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-file-earmark-text" style="line-height: 1;"></i> Báo giá
                    </a>
                </li>
            @endcan
            @can('access_shipments')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('shipments.*') ? 'c-active' : '' }}" href="{{ route('shipments.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-truck" style="line-height: 1;"></i> Vận đơn giao hàng
                    </a>
                </li>
            @endcan
            @canany(['access_sale_returns', 'create_sale_returns'])
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('sale-returns.*') ? 'c-active' : '' }}" href="{{ route('sale-returns.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-arrow-return-left" style="line-height: 1;"></i> Trả hàng bán
                    </a>
                </li>
            @endcanany
            @canany(['manage_cash_shifts', 'view_all_cash_shifts'])
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('cash-shifts.*') ? 'c-active' : '' }}" href="{{ route('cash-shifts.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-cash-coin" style="line-height: 1;"></i> Ca bán hàng
                    </a>
                </li>
            @endcanany
            @can('access_promotions')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('promotions.*') ? 'c-active' : '' }}" href="{{ route('promotions.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-stars" style="line-height: 1;"></i> Khuyến mãi
                    </a>
                </li>
            @endcan
            @can('access_vouchers')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('vouchers.*') ? 'c-active' : '' }}" href="{{ route('vouchers.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-ticket-perforated" style="line-height: 1;"></i> Mã giảm giá (Voucher)
                    </a>
                </li>
            @endcan
            @can('access_einvoices')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('einvoices.*') ? 'c-active' : '' }}" href="{{ route('einvoices.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-file-earmark-check" style="line-height: 1;"></i> Hóa đơn điện tử
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany

@canany(['access_products', 'create_products', 'access_product_categories', 'access_price_lists', 'print_barcodes', 'access_units'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ (request()->routeIs('products.*') && !request()->routeIs('products.stock-card*')) || request()->routeIs('product-categories.*') || request()->routeIs('price-lists.*') || request()->routeIs('barcode.*') || request()->routeIs('units.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-box-seam" style="line-height: 1;"></i> Hàng hóa
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('access_products')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('products.index') ? 'c-active' : '' }}" href="{{ route('products.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-journals" style="line-height: 1;"></i> Danh sách sản phẩm
                    </a>
                </li>
            @endcan
            @can('create_products')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('products.create') ? 'c-active' : '' }}" href="{{ route('products.create') }}">
                        <i class="c-sidebar-nav-icon bi bi-journal-plus" style="line-height: 1;"></i> Thêm sản phẩm
                    </a>
                </li>
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('products.import.*') ? 'c-active' : '' }}" href="{{ route('products.import.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-file-earmark-arrow-up" style="line-height: 1;"></i> Nhập Excel sản phẩm
                    </a>
                </li>
            @endcan
            @can('access_product_categories')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('product-categories.*') ? 'c-active' : '' }}" href="{{ route('product-categories.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-collection" style="line-height: 1;"></i> Danh mục sản phẩm
                    </a>
                </li>
            @endcan
            @can('access_units')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('units.*') ? 'c-active' : '' }}" href="{{ route('units.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-rulers" style="line-height: 1;"></i> Đơn vị tính
                    </a>
                </li>
            @endcan
            @can('access_price_lists')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('price-lists.*') ? 'c-active' : '' }}" href="{{ route('price-lists.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-tags" style="line-height: 1;"></i> Bảng giá &amp; Giá sỉ
                    </a>
                </li>
            @endcan
            @can('print_barcodes')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('barcode.*') ? 'c-active' : '' }}" href="{{ route('barcode.print') }}">
                        <i class="c-sidebar-nav-icon bi bi-printer" style="line-height: 1;"></i> In tem mã vạch
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany

@canany(['access_products', 'access_purchases', 'access_purchase_returns', 'access_stocktakes', 'access_write_offs', 'access_adjustments', 'access_suppliers'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('products.stock-card*') || request()->routeIs('purchases.*') || request()->routeIs('purchase-payments*') || request()->routeIs('purchase-returns.*') || request()->routeIs('purchase-return-payments.*') || request()->routeIs('stocktakes.*') || request()->routeIs('write-offs.*') || request()->routeIs('adjustments.*') || request()->routeIs('suppliers.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-clipboard-check" style="line-height: 1;"></i> Kho
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('access_products')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('products.stock-card*') ? 'c-active' : '' }}" href="{{ route('products.stock-card.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-card-list" style="line-height: 1;"></i> Thẻ kho
                    </a>
                </li>
            @endcan
            @can('access_purchases')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('purchases.*') ? 'c-active' : '' }}" href="{{ route('purchases.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-bag-plus" style="line-height: 1;"></i> Nhập hàng
                    </a>
                </li>
            @endcan
            @can('access_purchase_returns')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('purchase-returns.*') ? 'c-active' : '' }}" href="{{ route('purchase-returns.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-arrow-return-right" style="line-height: 1;"></i> Trả hàng nhập
                    </a>
                </li>
            @endcan
            @can('access_stocktakes')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('stocktakes.*') ? 'c-active' : '' }}" href="{{ route('stocktakes.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-upc-scan" style="line-height: 1;"></i> Kiểm kho
                    </a>
                </li>
            @endcan
            @can('access_write_offs')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('write-offs.*') ? 'c-active' : '' }}" href="{{ route('write-offs.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-trash" style="line-height: 1;"></i> Xuất hủy
                    </a>
                </li>
            @endcan
            @can('access_adjustments')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('adjustments.*') ? 'c-active' : '' }}" href="{{ route('adjustments.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-sliders" style="line-height: 1;"></i> Điều chỉnh kho
                    </a>
                </li>
            @endcan
            @can('access_suppliers')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('suppliers.*') ? 'c-active' : '' }}" href="{{ route('suppliers.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-truck" style="line-height: 1;"></i> Nhà cung cấp
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany

@canany(['access_customers', 'manage_customer_groups', 'access_debts'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('customers.*') || request()->routeIs('customer-groups.*') || request()->routeIs('debts.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-people" style="line-height: 1;"></i> Khách hàng
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('access_customers')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('customers.*') ? 'c-active' : '' }}" href="{{ route('customers.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-people-fill" style="line-height: 1;"></i> Danh sách khách hàng
                    </a>
                </li>
            @endcan
            @canany(['manage_customer_groups', 'access_customers'])
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('customer-groups.*') ? 'c-active' : '' }}" href="{{ route('customer-groups.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-award" style="line-height: 1;"></i> Nhóm khách hàng
                    </a>
                </li>
            @endcanany
            @can('access_debts')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('debts.*') ? 'c-active' : '' }}" href="{{ route('debts.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-journal-check" style="line-height: 1;"></i> Công nợ
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany

@canany(['access_cashbook', 'manage_cash_accounts'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('cashbook.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-wallet2" style="line-height: 1;"></i> Sổ quỹ
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('access_cashbook')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('cashbook.index') ? 'c-active' : '' }}" href="{{ route('cashbook.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-journal-text" style="line-height: 1;"></i> Phiếu thu / chi
                    </a>
                </li>
            @endcan
            @canany(['access_cashbook', 'manage_cash_accounts'])
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('cashbook.accounts.*') ? 'c-active' : '' }}" href="{{ route('cashbook.accounts.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-bank" style="line-height: 1;"></i> Quỹ &amp; Tài khoản
                    </a>
                </li>
            @endcanany
        </ul>
    </li>
@endcanany

@if(auth()->check() && (auth()->user()->can('access_reports') || auth()->user()->can('access_inventory_report') || (auth()->user()->can('access_profit_loss_report') && auth()->user()->can('view_cost_and_profit'))))
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('reports.*') || request()->routeIs('*-report.index') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-graph-up" style="line-height: 1;"></i> Báo cáo
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('access_reports')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('reports.end-of-day*') ? 'c-active' : '' }}" href="{{ route('reports.end-of-day') }}">
                        <i class="c-sidebar-nav-icon bi bi-calendar-check" style="line-height: 1;"></i> Báo cáo cuối ngày
                    </a>
                </li>
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('reports.sales*') ? 'c-active' : '' }}" href="{{ route('reports.sales') }}">
                        <i class="c-sidebar-nav-icon bi bi-bar-chart-line" style="line-height: 1;"></i> Báo cáo bán hàng
                    </a>
                </li>
            @endcan
            @if(auth()->user()->can('access_profit_loss_report') && auth()->user()->can('view_cost_and_profit'))
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('reports.profit-loss*') ? 'c-active' : '' }}" href="{{ route('reports.profit-loss') }}">
                        <i class="c-sidebar-nav-icon bi bi-pie-chart" style="line-height: 1;"></i> Báo cáo lãi lỗ
                    </a>
                </li>
            @endif
            @canany(['access_reports', 'access_inventory_report'])
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('reports.inventory-movement*') ? 'c-active' : '' }}" href="{{ route('reports.inventory-movement') }}">
                        <i class="c-sidebar-nav-icon bi bi-boxes" style="line-height: 1;"></i> Báo cáo xuất nhập tồn
                    </a>
                </li>
            @endcanany
            @can('access_reports')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('reports.tax-revenue*') ? 'c-active' : '' }}" href="{{ route('reports.tax-revenue') }}">
                        <i class="c-sidebar-nav-icon bi bi-bar-chart-steps" style="line-height: 1;"></i> Doanh thu nhóm ngành thuế
                    </a>
                </li>
            @endcan
            @if(auth()->user()->can('access_reports') && auth()->user()->can('view_cost_and_profit'))
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('reports.hkd-ledger*') ? 'c-active' : '' }}" href="{{ route('reports.hkd-ledger') }}">
                        <i class="c-sidebar-nav-icon bi bi-journal-bookmark-fill" style="line-height: 1;"></i> Sổ sách hộ kinh doanh
                    </a>
                </li>
            @endif
        </ul>
    </li>
@endif

@canany(['access_settings', 'access_user_management', 'access_activity_log', 'access_currencies'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('settings*') || request()->routeIs('users*') || request()->routeIs('roles*') || request()->routeIs('activity-logs.*') || request()->routeIs('currencies*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-gear" style="line-height: 1;"></i> Cài đặt
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('access_settings')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('settings*') ? 'c-active' : '' }}" href="{{ route('settings.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-sliders" style="line-height: 1;"></i> Cài đặt hệ thống
                    </a>
                </li>
            @endcan
            @can('access_user_management')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('users*') ? 'c-active' : '' }}" href="{{ route('users.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-person-lines-fill" style="line-height: 1;"></i> Nhân viên
                    </a>
                </li>
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('roles*') ? 'c-active' : '' }}" href="{{ route('roles.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-key" style="line-height: 1;"></i> Vai trò &amp; Phân quyền
                    </a>
                </li>
            @endcan
            @can('access_activity_log')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('activity-logs.*') ? 'c-active' : '' }}" href="{{ route('activity-logs.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-clock-history" style="line-height: 1;"></i> Nhật ký hoạt động
                    </a>
                </li>
            @endcan
            @can('access_currencies')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('currencies*') ? 'c-active' : '' }}" href="{{ route('currencies.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-cash-stack" style="line-height: 1;"></i> Tiền tệ
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany
