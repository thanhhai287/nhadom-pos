@extends('layouts.app')

@section('title', 'Trang chủ — Bảng điều khiển')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item active">Trang chủ</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        {{-- 0. Checklist Onboarding "Bắt đầu" (T36) --}}
        @if(!empty($onboarding))
            <div class="card border-0 shadow-sm mb-3"
                 data-testid="onboarding-checklist"
                 data-completed-steps="{{ $onboarding['completed_count'] }}"
                 data-total-steps="{{ $onboarding['total_count'] }}">
                <div class="card-body py-3 px-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center">
                        <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                            <strong class="text-dark h6 mb-0 font-weight-bold">
                                <i class="bi bi-stars text-success mr-1" aria-hidden="true"></i> Bắt đầu
                            </strong>
                            <span class="badge badge-{{ $onboarding['all_completed'] ? 'success' : 'primary' }} px-2 py-1"
                                  data-testid="onboarding-progress-text">
                                {{ $onboarding['progress_label'] }}
                            </span>
                            @if($onboarding['all_completed'])
                                <span class="small text-success font-weight-bold">
                                    — Cửa hàng đã sẵn sàng vận hành!
                                </span>
                            @endif
                        </div>

                        @if($onboarding['all_completed'])
                            <button class="btn btn-sm btn-outline-secondary mt-2 mt-sm-0"
                                    type="button"
                                    data-toggle="collapse"
                                    data-target="#onboardingChecklistBody"
                                    aria-expanded="false"
                                    aria-controls="onboardingChecklistBody"
                                    data-testid="onboarding-collapse-toggle">
                                <i class="bi bi-chevron-expand mr-1" aria-hidden="true"></i> Thu gọn / Xem các bước
                            </button>
                        @endif
                    </div>

                    <div class="progress mt-2" style="height: 8px;">
                        <div class="progress-bar bg-success"
                             role="progressbar"
                             style="width: {{ $onboarding['percent'] }}%;"
                             aria-valuenow="{{ $onboarding['completed_count'] }}"
                             aria-valuemin="0"
                             aria-valuemax="{{ $onboarding['total_count'] }}"
                             data-testid="onboarding-progress-bar">
                        </div>
                    </div>

                    <div id="onboardingChecklistBody"
                         class="collapse {{ $onboarding['all_completed'] ? '' : 'show' }} mt-3"
                         data-testid="onboarding-steps-container">
                        <div class="row">
                            @foreach($onboarding['steps'] as $stepIdx => $step)
                                <div class="col-lg-4 mb-2 mb-lg-0">
                                    <div class="border rounded p-3 h-100 d-flex flex-column justify-content-between {{ $step['completed'] ? 'bg-light border-success' : 'bg-white' }}"
                                         data-testid="onboarding-step-{{ $step['key'] }}"
                                         data-completed="{{ $step['completed'] ? 'true' : 'false' }}">
                                        <div>
                                            <div class="d-flex align-items-start justify-content-between mb-1">
                                                <span class="badge {{ $step['completed'] ? 'badge-success' : 'badge-light border text-dark' }}">
                                                    @if($step['completed'])
                                                        <i class="bi bi-check-circle-fill mr-1" aria-hidden="true"></i> Hoàn thành
                                                    @else
                                                        Bước {{ $stepIdx + 1 }}
                                                    @endif
                                                </span>
                                            </div>
                                            <div class="font-weight-bold text-dark mt-1">
                                                {{ $step['title'] }}
                                            </div>
                                            <p class="small text-muted mb-2 mt-1">
                                                {{ $step['description'] }}
                                            </p>
                                        </div>
                                        <div>
                                            <a href="{{ $step['url'] }}"
                                               class="btn btn-sm {{ $step['completed'] ? 'btn-outline-success' : 'btn-primary' }}">
                                                <span>{{ $step['action_label'] }}</span>
                                                <i class="bi bi-arrow-right ml-1" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- 1. Thẻ Hôm nay so với Hôm qua --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
            <h5 class="mb-0 font-weight-bold text-dark">
                <i class="bi bi-speedometer2 text-primary mr-1"></i> Tổng quan hôm nay ({{ now()->format('d/m/Y') }})
            </h5>
            <span class="text-muted small">So sánh với hôm qua ({{ now()->subDay()->format('d/m/Y') }})</span>
        </div>

        @php
            $cardColClass = count($today_cards) >= 5 ? 'col-xl col-lg-4 col-md-6 mb-3' : 'col-xl-3 col-md-6 mb-3';
        @endphp
        <div class="row">
            @foreach($today_cards as $cardKey => $card)
                @if($cardKey !== 'gross_profit' || $can_view_profit)
                    <div class="{{ $cardColClass }}" data-testid="today-card-{{ $card['key'] }}">
                        <div class="card border-0 shadow-sm h-100 mb-0">
                            <div class="card-body py-3 px-3 d-flex flex-column justify-content-between">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <span class="text-muted text-uppercase font-weight-bold small">{{ $card['label'] }}</span>
                                    <span class="badge badge-{{ $card['direction'] === 'up' ? 'success' : 'danger' }} px-2 py-1"
                                          data-testid="today-card-{{ $card['key'] }}-trend">
                                        {{ $card['arrow'] }} {{ $card['formatted_percent'] }}
                                    </span>
                                </div>
                                <div class="h4 font-weight-bold text-{{ $card['accent'] }} mb-1"
                                     data-testid="today-card-{{ $card['key'] }}-today">
                                    {{ $card['is_currency'] ? format_currency($card['today']) : number_format($card['today'], 0, ',', '.') }}
                                </div>
                                <div class="small text-muted" data-testid="today-card-{{ $card['key'] }}-yesterday">
                                    Hôm qua:
                                    <strong>
                                        {{ $card['is_currency'] ? format_currency($card['yesterday']) : number_format($card['yesterday'], 0, ',', '.') }}
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>

        @if(!empty($tax_threshold_widget) && ($can_view_total_stats ?? false))
            <div class="card border-0 shadow-sm mb-3 {{ $tax_threshold_widget['level'] === 'danger' ? 'border-left border-danger' : ($tax_threshold_widget['level'] === 'warning' ? 'border-left border-warning' : '') }}"
                 data-testid="tax-threshold-widget"
                 data-threshold-level="{{ $tax_threshold_widget['level'] }}">
                <div class="card-body py-3 px-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                        <div>
                            <strong class="text-dark">
                                <i class="bi bi-shield-check text-{{ $tax_threshold_widget['badge_class'] }} mr-1"></i>
                                Theo dõi doanh thu thuần lũy kế năm {{ $tax_threshold_widget['year'] }}
                            </strong>
                            <span class="badge badge-{{ $tax_threshold_widget['badge_class'] }} ml-2 px-2 py-1"
                                  data-testid="tax-threshold-badge">
                                {{ $tax_threshold_widget['status_label'] }} ({{ $tax_threshold_widget['formatted_percent'] }})
                            </span>
                        </div>
                        <div class="small text-muted mt-1 mt-sm-0">
                            <span class="badge badge-light border text-muted mr-2">{{ $tax_threshold_widget['disclaimer'] }}</span>
                            @can('access_reports')
                                <a href="{{ $tax_threshold_widget['report_url'] }}" class="font-weight-bold">
                                    Báo cáo theo nhóm ngành &rarr;
                                </a>
                            @endcan
                        </div>
                    </div>

                    <div class="progress mb-2" style="height: 12px;">
                        <div class="progress-bar {{ $tax_threshold_widget['bar_class'] }}"
                             role="progressbar"
                             style="width: {{ $tax_threshold_widget['progress_width'] }}%;"
                             aria-valuenow="{{ $tax_threshold_widget['percent'] }}"
                             aria-valuemin="0"
                             aria-valuemax="100"
                             data-testid="tax-threshold-progress-bar">
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center small">
                        <div>
                            Doanh thu thuần lũy kế:
                            <strong class="text-dark" data-testid="tax-threshold-ytd">{{ format_currency($tax_threshold_widget['ytd_net_revenue']) }}</strong>
                            / Ngưỡng cấu hình:
                            <strong class="text-dark" data-testid="tax-threshold-limit">{{ format_currency($tax_threshold_widget['threshold_amount']) }}</strong>
                        </div>
                        <div>
                            @if($tax_threshold_widget['level'] === 'danger')
                                <span class="text-danger font-weight-bold">
                                    Vượt ngưỡng cấu hình: +{{ format_currency($tax_threshold_widget['exceeded_amount']) }}
                                </span>
                            @elseif($tax_threshold_widget['level'] === 'warning')
                                <span class="text-warning font-weight-bold">
                                    Còn cách ngưỡng cấu hình: {{ format_currency($tax_threshold_widget['remaining_amount']) }}
                                </span>
                            @else
                                <span class="text-muted">
                                    Còn cách ngưỡng cấu hình: {{ format_currency($tax_threshold_widget['remaining_amount']) }}
                                </span>
                            @endif
                        </div>
                    </div>

                    @if(!empty($tax_threshold_widget['note']))
                        <div class="small text-muted mt-1">
                            <i class="bi bi-journal-text mr-1"></i> Ghi chú tham chiếu: {{ $tax_threshold_widget['note'] }}
                        </div>
                    @endif
                </div>
            </div>
        @endif

        {{-- 2. Khối Cần chú ý & Biểu đồ 7 / 30 ngày (ẩn theo quyền xem) --}}
        @php
            $showRevenueChart = (bool) ($can_view_revenue_chart ?? false);
            $showAttention = (bool) ($can_view_notifications ?? false);
        @endphp
        @if($showRevenueChart || $showAttention)
        <div class="row mb-4">
            @if($showRevenueChart)
            <div class="{{ $showAttention ? 'col-xl-8 col-lg-7 mb-3 mb-lg-0' : 'col-12' }}">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center py-3">
                        <div>
                            <strong class="text-dark">
                                <i class="bi bi-graph-up text-primary mr-1"></i> Biểu đồ doanh thu thuần &amp; dòng tiền
                            </strong>
                            <div class="small text-muted">Đơn vị tính: Đồng Việt Nam (₫)</div>
                        </div>
                        <div class="btn-group btn-group-sm mt-2 mt-sm-0" role="group" aria-label="Chọn khoảng ngày biểu đồ">
                            <button type="button"
                                    class="btn btn-primary js-dashboard-chart-range active"
                                    data-chart-days="7">
                                7 ngày gần nhất
                            </button>
                            <button type="button"
                                    class="btn btn-outline-primary js-dashboard-chart-range"
                                    data-chart-days="30">
                                30 ngày gần nhất
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div style="position: relative; min-height: 310px;">
                            <canvas id="dashboardRevenueCashflowChart"
                                    data-chart-endpoint="{{ route('dashboard.chart-data') }}"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            @if($showAttention)
            <div class="{{ $showRevenueChart ? 'col-xl-4 col-lg-5' : 'col-12' }}">
                <div class="card border-0 shadow-sm h-100 mb-0" data-testid="attention-block">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <strong class="text-dark">
                            <i class="bi bi-exclamation-diamond-fill text-warning mr-1"></i> Cần chú ý
                        </strong>
                        <span class="badge badge-light border text-muted">Cảnh báo vận hành</span>
                    </div>
                    <div class="list-group list-group-flush">
                        {{-- Mục 1: Hàng sắp hết / đã hết hàng --}}
                        <div class="list-group-item py-3" data-testid="attention-stock">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="font-weight-bold text-dark">
                                    <i class="bi bi-box-seam text-warning mr-1"></i> Tồn kho cảnh báo
                                </span>
                                <span class="badge badge-{{ $attention['stock']['count'] > 0 ? 'warning' : 'secondary' }} badge-pill">
                                    {{ number_format($attention['stock']['count'], 0, ',', '.') }}
                                </span>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between small">
                                <a href="{{ $attention['stock']['low_url'] }}" class="text-warning font-weight-bold mr-2">
                                    Sản phẩm sắp hết hàng:
                                    <span data-testid="low-stock-count">{{ number_format($low_stock_count ?? 0) }}</span>
                                </a>
                                <a href="{{ $attention['stock']['out_url'] }}" class="text-danger font-weight-bold">
                                    Sản phẩm đã hết hàng:
                                    <span data-testid="out-of-stock-count">{{ number_format($out_of_stock_count ?? 0) }}</span>
                                </a>
                            </div>
                        </div>

                        {{-- Mục 2: Công nợ quá hạn / đến hạn nhắc nợ --}}
                        <a href="{{ $attention['overdue_debts']['url'] }}"
                           class="list-group-item list-group-item-action py-3 d-flex justify-content-between align-items-center"
                           data-testid="attention-overdue-debts">
                            <div>
                                <div class="font-weight-bold text-dark">
                                    <i class="bi bi-person-exclamation text-danger mr-1"></i> Công nợ quá hạn / đến hạn nhắc
                                </div>
                                <div class="small text-muted">
                                    @if($attention['overdue_debts']['count'] > 0)
                                        Tổng dư nợ cần nhắc: <strong>{{ format_currency($attention['overdue_debts']['total_amount']) }}</strong>
                                    @else
                                        Không có khách hàng quá hạn công nợ
                                    @endif
                                </div>
                            </div>
                            <span class="badge badge-{{ $attention['overdue_debts']['count'] > 0 ? 'danger' : 'secondary' }} badge-pill"
                                  data-testid="overdue-debts-count">
                                {{ number_format($attention['overdue_debts']['count'], 0, ',', '.') }}
                            </span>
                        </a>

                        {{-- Mục 3: Ca bán hàng đang mở chưa đóng / mở quá lâu --}}
                        <a href="{{ $attention['open_shifts']['url'] }}"
                           class="list-group-item list-group-item-action py-3 d-flex justify-content-between align-items-center"
                           data-testid="attention-open-shifts">
                            <div>
                                <div class="font-weight-bold text-dark">
                                    <i class="bi bi-clock-history text-info mr-1"></i> Ca bán hàng chưa đóng
                                </div>
                                <div class="small text-muted">
                                    @if($attention['open_shifts']['long_open_count'] > 0)
                                        <span class="text-danger font-weight-bold">
                                            {{ $attention['open_shifts']['long_open_count'] }} ca mở quá 12 giờ chưa kết ca
                                        </span>
                                    @elseif($attention['open_shifts']['count'] > 0)
                                        Đang có ca làm việc mở tại quầy
                                    @else
                                        Tất cả ca bán hàng đã đóng
                                    @endif
                                </div>
                            </div>
                            <span class="badge badge-{{ $attention['open_shifts']['long_open_count'] > 0 ? 'danger' : ($attention['open_shifts']['count'] > 0 ? 'info' : 'secondary') }} badge-pill"
                                  data-testid="open-shifts-count">
                                {{ number_format($attention['open_shifts']['count'], 0, ',', '.') }}
                            </span>
                        </a>

                        {{-- Mục 4: Đơn hàng còn nợ (due_amount > 0) --}}
                        <a href="{{ $attention['unpaid_orders']['url'] }}"
                           class="list-group-item list-group-item-action py-3 d-flex justify-content-between align-items-center"
                           data-testid="attention-unpaid-orders">
                            <div>
                                <div class="font-weight-bold text-dark">
                                    <i class="bi bi-receipt-cutoff text-primary mr-1"></i> Đơn hàng còn nợ
                                </div>
                                <div class="small text-muted">
                                    @if($attention['unpaid_orders']['count'] > 0)
                                        Tổng còn phải thu: <strong>{{ format_currency($attention['unpaid_orders']['total_due_amount']) }}</strong>
                                    @else
                                        Không có hóa đơn nợ chưa thanh toán
                                    @endif
                                </div>
                            </div>
                            <span class="badge badge-{{ $attention['unpaid_orders']['count'] > 0 ? 'primary' : 'secondary' }} badge-pill"
                                  data-testid="unpaid-orders-count">
                                {{ number_format($attention['unpaid_orders']['count'], 0, ',', '.') }}
                            </span>
                        </a>

                        {{-- Mục 5: Chương trình khuyến mãi & Voucher sắp hết hạn (7 ngày tới) --}}
                        <div class="list-group-item py-3" data-testid="attention-expiring-offers">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="font-weight-bold text-dark">
                                    <i class="bi bi-gift text-success mr-1"></i> Khuyến mãi &amp; Voucher sắp hết hạn
                                </span>
                                <span class="badge badge-{{ $attention['expiring_offers']['count'] > 0 ? 'warning' : 'secondary' }} badge-pill"
                                      data-testid="expiring-offers-count">
                                    {{ number_format($attention['expiring_offers']['count'], 0, ',', '.') }}
                                </span>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between small">
                                <a href="{{ $attention['expiring_offers']['promotions_url'] }}" class="text-primary mr-2">
                                    Chương trình KM (7 ngày tới): <strong>{{ $attention['expiring_offers']['promotions_count'] }}</strong>
                                </a>
                                <a href="{{ $attention['expiring_offers']['vouchers_url'] }}" class="text-primary">
                                    Voucher (7 ngày tới): <strong>{{ $attention['expiring_offers']['vouchers_count'] }}</strong>
                                </a>
                            </div>
                        </div>

                        @if(!empty($attention['tax_threshold']['active']) && ($can_view_total_stats ?? false))
                            <a href="{{ $attention['tax_threshold']['url'] }}"
                               class="list-group-item list-group-item-action py-3 d-flex justify-content-between align-items-center"
                               data-testid="attention-tax-threshold">
                                <div>
                                    <div class="font-weight-bold text-{{ $attention['tax_threshold']['level'] === 'danger' ? 'danger' : 'warning' }}">
                                        <i class="bi bi-exclamation-triangle-fill mr-1"></i>
                                        {{ $attention['tax_threshold']['level'] === 'danger' ? 'Đạt / vượt ngưỡng doanh thu năm cấu hình' : 'Sắp chạm ngưỡng doanh thu năm cấu hình' }}
                                    </div>
                                    <div class="small text-muted">
                                        Lũy kế năm: <strong>{{ format_currency($attention['tax_threshold']['ytd_net_revenue']) }}</strong>
                                        / {{ format_currency($attention['tax_threshold']['threshold_amount']) }}
                                    </div>
                                </div>
                                <span class="badge badge-{{ $attention['tax_threshold']['level'] }} badge-pill"
                                      data-testid="attention-tax-threshold-percent">
                                    {{ $attention['tax_threshold']['formatted_percent'] }}
                                </span>
                            </a>
                        @endif
                    </div>
                </div>
            </div>
            @endif
        </div>
        @endif

        {{-- 3. Top 10 sản phẩm & Top 10 khách hàng trong tháng --}}
        @if($can_view_month_overview ?? false)
        <div class="row">
            <div class="col-lg-6 mb-3 mb-lg-0">
                <div class="card border-0 shadow-sm h-100 mb-0" data-testid="top-products-card">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <strong class="text-dark">
                            <i class="bi bi-trophy text-warning mr-1"></i> Top 10 sản phẩm bán chạy tháng {{ $month_label }}
                        </strong>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover table-striped mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th style="width: 48px;" class="text-center">#</th>
                                        <th>Sản phẩm</th>
                                        <th class="text-right">Số lượng</th>
                                        <th class="text-right">Doanh thu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($top_products as $idx => $prod)
                                        <tr>
                                            <td class="text-center font-weight-bold text-muted">{{ $idx + 1 }}</td>
                                            <td>
                                                <div class="font-weight-bold text-dark">{{ $prod['product_name'] }}</div>
                                                @if(!empty($prod['product_code']))
                                                    <div class="small text-muted">{{ $prod['product_code'] }}</div>
                                                @endif
                                            </td>
                                            <td class="text-right font-weight-bold">
                                                {{ number_format($prod['quantity'], 0, ',', '.') }}
                                                <span class="small text-muted">{{ $prod['product_unit'] }}</span>
                                            </td>
                                            <td class="text-right text-primary font-weight-bold">
                                                {{ format_currency($prod['revenue']) }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-4">
                                                Chưa có dữ liệu bán hàng trong tháng {{ $month_label }}.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100 mb-0" data-testid="top-customers-card">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <strong class="text-dark">
                            <i class="bi bi-people-fill text-info mr-1"></i> Top 10 khách hàng chi tiêu tháng {{ $month_label }}
                        </strong>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover table-striped mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th style="width: 48px;" class="text-center">#</th>
                                        <th>Khách hàng</th>
                                        <th class="text-right">Số đơn</th>
                                        <th class="text-right">Chi tiêu thuần</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($top_customers as $idx => $cust)
                                        <tr>
                                            <td class="text-center font-weight-bold text-muted">{{ $idx + 1 }}</td>
                                            <td>
                                                <div class="font-weight-bold text-dark">{{ $cust['customer_name'] }}</div>
                                                @if(!empty($cust['customer_phone']))
                                                    <div class="small text-muted">{{ $cust['customer_phone'] }}</div>
                                                @endif
                                            </td>
                                            <td class="text-right font-weight-bold">
                                                {{ number_format($cust['orders_count'], 0, ',', '.') }}
                                            </td>
                                            <td class="text-right text-success font-weight-bold">
                                                {{ format_currency($cust['total_spent']) }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-4">
                                                Chưa có giao dịch khách hàng định danh trong tháng {{ $month_label }}.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endif
    </div>

    @if(!empty($initial_chart))
    <script type="application/json" id="dashboard-initial-chart-data">
        {!! json_encode($initial_chart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}
    </script>
    @endif
@endsection

@section('third_party_scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.5.0/chart.min.js"
            integrity="sha512-asxKqQghC1oBShyhiBwA+YgotaSYKxGP1rcSYTDrB0U6DxwlJjU59B67U8+5/++uFjcuVM8Hh5cokLjZlhm3Vg=="
            crossorigin="anonymous" referrerpolicy="no-referrer"></script>
@endsection

@push('page_scripts')
    @vite('resources/js/chart-config.js')
@endpush
