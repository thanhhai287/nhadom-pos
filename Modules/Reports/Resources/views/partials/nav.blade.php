<div class="nd-report-nav d-flex flex-wrap mb-3 d-print-none">
    @can('access_reports')
        <a href="{{ route('reports.end-of-day') }}"
           class="btn btn-sm mr-2 mb-2 {{ request()->routeIs('reports.end-of-day*') ? 'btn-primary' : 'btn-outline-primary' }}">
            <i class="bi bi-calendar-check mr-1"></i> Báo cáo cuối ngày
        </a>
        <a href="{{ route('reports.sales') }}"
           class="btn btn-sm mr-2 mb-2 {{ request()->routeIs('reports.sales*') ? 'btn-primary' : 'btn-outline-primary' }}">
            <i class="bi bi-bar-chart-line mr-1"></i> Báo cáo bán hàng
        </a>
    @endcan

    @if(auth()->user()->can('access_profit_loss_report') && auth()->user()->can('view_cost_and_profit'))
        <a href="{{ route('reports.profit-loss') }}"
           class="btn btn-sm mr-2 mb-2 {{ request()->routeIs('reports.profit-loss*') ? 'btn-primary' : 'btn-outline-primary' }}">
            <i class="bi bi-pie-chart mr-1"></i> Báo cáo lãi lỗ
        </a>
    @endif

    @canany(['access_reports', 'access_inventory_report'])
        <a href="{{ route('reports.inventory-movement') }}"
           class="btn btn-sm mr-2 mb-2 {{ request()->routeIs('reports.inventory-movement*') ? 'btn-primary' : 'btn-outline-primary' }}">
            <i class="bi bi-boxes mr-1"></i> Báo cáo xuất nhập tồn
        </a>
    @endcanany

    @can('access_reports')
        <a href="{{ route('reports.tax-revenue') }}"
           class="btn btn-sm mr-2 mb-2 {{ request()->routeIs('reports.tax-revenue*') ? 'btn-primary' : 'btn-outline-primary' }}">
            <i class="bi bi-bar-chart-steps mr-1"></i> Doanh thu nhóm ngành thuế
        </a>
    @endcan

    @if(auth()->user()->can('access_reports') && auth()->user()->can('view_cost_and_profit'))
        <a href="{{ route('reports.hkd-ledger') }}"
           class="btn btn-sm mr-2 mb-2 {{ request()->routeIs('reports.hkd-ledger*') ? 'btn-primary' : 'btn-outline-primary' }}">
            <i class="bi bi-journal-bookmark-fill mr-1"></i> Sổ sách hộ kinh doanh
        </a>
    @endif
</div>
