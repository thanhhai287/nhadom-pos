<li class="c-sidebar-nav-item {{ request()->routeIs('home') ? 'c-active' : '' }}">
    <a class="c-sidebar-nav-link" href="{{ route('home') }}">
        <i class="c-sidebar-nav-icon bi bi-house" style="line-height: 1;"></i> Home
    </a>
</li>

<li class="c-sidebar-nav-item c-sidebar-nav-dropdown c-show">
    <a class="c-sidebar-nav-link {{ request()->routeIs('app.pos.index') ? 'd-none' : '' }}" href="{{ route('app.pos.index') }}">
        <i class="c-sidebar-nav-icon bi bi-journals" style="line-height: 1;"></i>  Hệ thống POS
    </a>
</li>

@can('access_products')
<li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('products.*') || request()->routeIs('product-categories.*') || request()->routeIs('barcode.*') || request()->routeIs('price-lists.*') ? 'c-show' : '' }}">
    <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
        <i class="c-sidebar-nav-icon bi bi-journal-bookmark" style="line-height: 1;"></i> Sản phẩm
    </a>
    <ul class="c-sidebar-nav-dropdown-items">
        @can('access_product_categories')
        <li class="c-sidebar-nav-item">
            <a class="c-sidebar-nav-link {{ request()->routeIs('product-categories.*') ? 'c-active' : '' }}" href="{{ route('product-categories.index') }}">
                <i class="c-sidebar-nav-icon bi bi-collection" style="line-height: 1;"></i> Phân loại
            </a>
        </li>
        @endcan
        @can('create_products')
        <li class="c-sidebar-nav-item">
            <a class="c-sidebar-nav-link {{ request()->routeIs('products.create') ? 'c-active' : '' }}" href="{{ route('products.create') }}">
                <i class="c-sidebar-nav-icon bi bi-journal-plus" style="line-height: 1;"></i> Tạo sản phẩm
            </a>
        </li>
        <li class="c-sidebar-nav-item">
            <a class="c-sidebar-nav-link {{ request()->routeIs('products.import.*') ? 'c-active' : '' }}" href="{{ route('products.import.index') }}">
                <i class="c-sidebar-nav-icon bi bi-file-earmark-arrow-up" style="line-height: 1;"></i> Nhập Excel sản phẩm
            </a>
        </li>
        @endcan
        <li class="c-sidebar-nav-item">
            <a class="c-sidebar-nav-link {{ request()->routeIs('products.index') ? 'c-active' : '' }}" href="{{ route('products.index') }}">
                <i class="c-sidebar-nav-icon bi bi-journals" style="line-height: 1;"></i> Tất cả sản phẩm
            </a>
        </li>
        <li class="c-sidebar-nav-item">
            <a class="c-sidebar-nav-link {{ request()->routeIs('products.stock-card*') ? 'c-active' : '' }}" href="{{ route('products.stock-card.index') }}">
                <i class="c-sidebar-nav-icon bi bi-card-list" style="line-height: 1;"></i> Thẻ kho
            </a>
        </li>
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
@endcan

@canany(['access_stocktakes', 'access_write_offs', 'access_adjustments', 'access_products'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('stocktakes.*') || request()->routeIs('write-offs.*') || request()->routeIs('adjustments.*') || request()->routeIs('products.stock-card*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-clipboard-check" style="line-height: 1;"></i> Kho hàng
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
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
            @can('access_products')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('products.stock-card*') ? 'c-active' : '' }}" href="{{ route('products.stock-card.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-card-list" style="line-height: 1;"></i> Thẻ kho
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany
{{--
@can('access_quotations')
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('quotations.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-cart-check" style="line-height: 1;"></i> Quotations
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('create_adjustments')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('quotations.create') ? 'c-active' : '' }}" href="{{ route('quotations.create') }}">
                        <i class="c-sidebar-nav-icon bi bi-journal-plus" style="line-height: 1;"></i> Create Quotation
                    </a>
                </li>
            @endcan
            <li class="c-sidebar-nav-item">
                <a class="c-sidebar-nav-link {{ request()->routeIs('quotations.index') ? 'c-active' : '' }}" href="{{ route('quotations.index') }}">
                    <i class="c-sidebar-nav-icon bi bi-journals" style="line-height: 1;"></i> All Quotations
                </a>
            </li>
        </ul>
    </li>
@endcan

@can('access_purchases')
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('purchases.*') || request()->routeIs('purchase-payments*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-bag" style="line-height: 1;"></i> Purchases
        </a>
        @can('create_purchase')
            <ul class="c-sidebar-nav-dropdown-items">
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('purchases.create') ? 'c-active' : '' }}" href="{{ route('purchases.create') }}">
                        <i class="c-sidebar-nav-icon bi bi-journal-plus" style="line-height: 1;"></i> Create Purchase
                    </a>
                </li>
            </ul>
        @endcan
        <ul class="c-sidebar-nav-dropdown-items">
            <li class="c-sidebar-nav-item">
                <a class="c-sidebar-nav-link {{ request()->routeIs('purchases.index') ? 'c-active' : '' }}" href="{{ route('purchases.index') }}">
                    <i class="c-sidebar-nav-icon bi bi-journals" style="line-height: 1;"></i> All Purchases
                </a>
            </li>
        </ul>
    </li>
@endcan

@can('access_purchase_returns')
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('purchase-returns.*') || request()->routeIs('purchase-return-payments.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-arrow-return-right" style="line-height: 1;"></i> Purchase Returns
        </a>
        @can('create_purchase_returns')
            <ul class="c-sidebar-nav-dropdown-items">
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('purchase-returns.create') ? 'c-active' : '' }}" href="{{ route('purchase-returns.create') }}">
                        <i class="c-sidebar-nav-icon bi bi-journal-plus" style="line-height: 1;"></i> Create Purchase Return
                    </a>
                </li>
            </ul>
        @endcan
        <ul class="c-sidebar-nav-dropdown-items">
            <li class="c-sidebar-nav-item">
                <a class="c-sidebar-nav-link {{ request()->routeIs('purchase-returns.index') ? 'c-active' : '' }}" href="{{ route('purchase-returns.index') }}">
                    <i class="c-sidebar-nav-icon bi bi-journals" style="line-height: 1;"></i> All Purchase Returns
                </a>
            </li>
        </ul>
    </li>
@endcan--}}

@can('access_sales')
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('sales.*') || request()->routeIs('sale-payments*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link {{ request()->routeIs('sales.index') ? 'c-active' : '' }}" href="{{ route('sales.index') }}">
            <i class="c-sidebar-nav-icon bi bi-journals" style="line-height: 1;"></i> Báo cáo
        </a>
    </li>
@endcan

@canany(['manage_cash_shifts', 'create_pos_sales', 'view_all_cash_shifts'])
    <li class="c-sidebar-nav-item">
        <a class="c-sidebar-nav-link {{ request()->routeIs('cash-shifts.*') ? 'c-active' : '' }}" href="{{ route('cash-shifts.index') }}">
            <i class="c-sidebar-nav-icon bi bi-cash-coin" style="line-height: 1;"></i> Ca bán hàng
        </a>
    </li>
@endcanany

@canany(['access_sale_returns', 'create_sale_returns'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('sale-returns.*') || request()->routeIs('sale-return-payments.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-arrow-return-left" style="line-height: 1;"></i> Trả hàng bán
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('create_sale_returns')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('sale-returns.create') ? 'c-active' : '' }}" href="{{ route('sale-returns.create') }}">
                        <i class="c-sidebar-nav-icon bi bi-journal-plus" style="line-height: 1;"></i> Trả hàng theo hóa đơn
                    </a>
                </li>
            @endcan
            @can('access_sale_returns')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('sale-returns.index') ? 'c-active' : '' }}" href="{{ route('sale-returns.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-journals" style="line-height: 1;"></i> Danh sách phiếu trả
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
            <li class="c-sidebar-nav-item">
                <a class="c-sidebar-nav-link {{ request()->routeIs('cashbook.accounts.*') ? 'c-active' : '' }}" href="{{ route('cashbook.accounts.index') }}">
                    <i class="c-sidebar-nav-icon bi bi-bank" style="line-height: 1;"></i> Quỹ &amp; Tài khoản
                </a>
            </li>
        </ul>
    </li>
@endcanany

@canany(['access_promotions', 'access_vouchers'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('promotions.*') || request()->routeIs('vouchers.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-gift" style="line-height: 1;"></i> Khuyến mãi &amp; Voucher
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('access_promotions')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('promotions.*') ? 'c-active' : '' }}" href="{{ route('promotions.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-stars" style="line-height: 1;"></i> Chương trình KM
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
        </ul>
    </li>
@endcanany

@can('access_debts')
    <li class="c-sidebar-nav-item">
        <a class="c-sidebar-nav-link {{ request()->routeIs('debts.*') ? 'c-active' : '' }}" href="{{ route('debts.index') }}">
            <i class="c-sidebar-nav-icon bi bi-journal-check" style="line-height: 1;"></i> Công nợ
        </a>
    </li>
@endcan

@canany(['access_customers', 'access_suppliers'])
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('customers.*') || request()->routeIs('customer-groups.*') || request()->routeIs('suppliers.*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-people" style="line-height: 1;"></i> Đối tác
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            @can('access_customers')
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('customers.*') ? 'c-active' : '' }}" href="{{ route('customers.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-people-fill" style="line-height: 1;"></i> Khách hàng
                    </a>
                </li>
                <li class="c-sidebar-nav-item">
                    <a class="c-sidebar-nav-link {{ request()->routeIs('customer-groups.*') ? 'c-active' : '' }}" href="{{ route('customer-groups.index') }}">
                        <i class="c-sidebar-nav-icon bi bi-award" style="line-height: 1;"></i> Nhóm khách hàng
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

{{--@can('access_reports')--}}
{{--    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('*-report.index') ? 'c-show' : '' }}">--}}
{{--        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">--}}
{{--            <i class="c-sidebar-nav-icon bi bi-graph-up" style="line-height: 1;"></i> Reports--}}
{{--        </a>--}}
{{--        <ul class="c-sidebar-nav-dropdown-items">--}}
{{--            <li class="c-sidebar-nav-item">--}}
{{--                <a class="c-sidebar-nav-link {{ request()->routeIs('profit-loss-report.index') ? 'c-active' : '' }}" href="{{ route('profit-loss-report.index') }}">--}}
{{--                    <i class="c-sidebar-nav-icon bi bi-clipboard-data" style="line-height: 1;"></i> Profit / Loss Report--}}
{{--                </a>--}}
{{--            </li>--}}
{{--            <li class="c-sidebar-nav-item">--}}
{{--                <a class="c-sidebar-nav-link {{ request()->routeIs('payments-report.index') ? 'c-active' : '' }}" href="{{ route('payments-report.index') }}">--}}
{{--                    <i class="c-sidebar-nav-icon bi bi-clipboard-data" style="line-height: 1;"></i> Payments Report--}}
{{--                </a>--}}
{{--            </li>--}}
{{--            <li class="c-sidebar-nav-item">--}}
{{--                <a class="c-sidebar-nav-link {{ request()->routeIs('sales-report.index') ? 'c-active' : '' }}" href="{{ route('sales-report.index') }}">--}}
{{--                    <i class="c-sidebar-nav-icon bi bi-clipboard-data" style="line-height: 1;"></i> Sales Report--}}
{{--                </a>--}}
{{--            </li>--}}
{{--            <li class="c-sidebar-nav-item">--}}
{{--                <a class="c-sidebar-nav-link {{ request()->routeIs('purchases-report.index') ? 'c-active' : '' }}" href="{{ route('purchases-report.index') }}">--}}
{{--                    <i class="c-sidebar-nav-icon bi bi-clipboard-data" style="line-height: 1;"></i> Purchases Report--}}
{{--                </a>--}}
{{--            </li>--}}
{{--            <li class="c-sidebar-nav-item">--}}
{{--                <a class="c-sidebar-nav-link {{ request()->routeIs('sales-return-report.index') ? 'c-active' : '' }}" href="{{ route('sales-return-report.index') }}">--}}
{{--                    <i class="c-sidebar-nav-icon bi bi-clipboard-data" style="line-height: 1;"></i> Sales Return Report--}}
{{--                </a>--}}
{{--            </li>--}}
{{--            <li class="c-sidebar-nav-item">--}}
{{--                <a class="c-sidebar-nav-link {{ request()->routeIs('purchases-return-report.index') ? 'c-active' : '' }}" href="{{ route('purchases-return-report.index') }}">--}}
{{--                    <i class="c-sidebar-nav-icon bi bi-clipboard-data" style="line-height: 1;"></i> Purchases Return Report--}}
{{--                </a>--}}
{{--            </li>--}}
{{--        </ul>--}}
{{--    </li>--}}
{{--@endcan--}}

@can('access_user_management')
    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('roles*') ? 'c-show' : '' }}">
        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">
            <i class="c-sidebar-nav-icon bi bi-people" style="line-height: 1;"></i> User Management
        </a>
        <ul class="c-sidebar-nav-dropdown-items">
            <li class="c-sidebar-nav-item">
                <a class="c-sidebar-nav-link {{ request()->routeIs('users.create') ? 'c-active' : '' }}" href="{{ route('users.create') }}">
                    <i class="c-sidebar-nav-icon bi bi-person-plus" style="line-height: 1;"></i> Create User
                </a>
            </li>
            <li class="c-sidebar-nav-item">
                <a class="c-sidebar-nav-link {{ request()->routeIs('users*') ? 'c-active' : '' }}" href="{{ route('users.index') }}">
                    <i class="c-sidebar-nav-icon bi bi-person-lines-fill" style="line-height: 1;"></i> All Users
                </a>
            </li>
            <li class="c-sidebar-nav-item">
                <a class="c-sidebar-nav-link {{ request()->routeIs('roles*') ? 'c-active' : '' }}" href="{{ route('roles.index') }}">
                    <i class="c-sidebar-nav-icon bi bi-key" style="line-height: 1;"></i> Roles & Permissions
                </a>
            </li>
        </ul>
    </li>
@endcan

@can('access_activity_log')
    <li class="c-sidebar-nav-item">
        <a class="c-sidebar-nav-link {{ request()->routeIs('activity-logs.*') ? 'c-active' : '' }}" href="{{ route('activity-logs.index') }}">
            <i class="c-sidebar-nav-icon bi bi-clock-history" style="line-height: 1;"></i> Nhật ký hoạt động
        </a>
    </li>
@endcan

@can('access_settings')
    <li class="c-sidebar-nav-item">
        <a class="c-sidebar-nav-link {{ request()->routeIs('settings*') ? 'c-active' : '' }}" href="{{ route('settings.index') }}">
            <i class="c-sidebar-nav-icon bi bi-sliders" style="line-height: 1;"></i> Cài đặt hệ thống
        </a>
    </li>
@endcan

{{--@can('access_currencies|access_settings')--}}
{{--    <li class="c-sidebar-nav-item c-sidebar-nav-dropdown {{ request()->routeIs('currencies*') || request()->routeIs('units*') ? 'c-show' : '' }}">--}}
{{--        <a class="c-sidebar-nav-link c-sidebar-nav-dropdown-toggle" href="#">--}}
{{--            <i class="c-sidebar-nav-icon bi bi-gear" style="line-height: 1;"></i> Settings--}}
{{--        </a>--}}
{{--        @can('access_units')--}}
{{--            <ul class="c-sidebar-nav-dropdown-items">--}}
{{--                <li class="c-sidebar-nav-item">--}}
{{--                    <a class="c-sidebar-nav-link {{ request()->routeIs('units*') ? 'c-active' : '' }}" href="{{ route('units.index') }}">--}}
{{--                        <i class="c-sidebar-nav-icon bi bi-calculator" style="line-height: 1;"></i> Units--}}
{{--                    </a>--}}
{{--                </li>--}}
{{--            </ul>--}}
{{--        @endcan--}}
{{--        @can('access_currencies')--}}
{{--        <ul class="c-sidebar-nav-dropdown-items">--}}
{{--            <li class="c-sidebar-nav-item">--}}
{{--                <a class="c-sidebar-nav-link {{ request()->routeIs('currencies*') ? 'c-active' : '' }}" href="{{ route('currencies.index') }}">--}}
{{--                    <i class="c-sidebar-nav-icon bi bi-cash-stack" style="line-height: 1;"></i> Currencies--}}
{{--                </a>--}}
{{--            </li>--}}
{{--        </ul>--}}
{{--        @endcan--}}
{{--        @can('access_settings')--}}
{{--        <ul class="c-sidebar-nav-dropdown-items">--}}
{{--            <li class="c-sidebar-nav-item">--}}
{{--                <a class="c-sidebar-nav-link {{ request()->routeIs('settings*') ? 'c-active' : '' }}" href="{{ route('settings.index') }}">--}}
{{--                    <i class="c-sidebar-nav-icon bi bi-sliders" style="line-height: 1;"></i> System Settings--}}
{{--                </a>--}}
{{--            </li>--}}
{{--        </ul>--}}
{{--        @endcan--}}
{{--    </li>--}}
{{--@endcan--}}
