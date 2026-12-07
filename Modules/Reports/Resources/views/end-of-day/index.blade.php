@extends('layouts.app')

@section('title', 'Báo cáo cuối ngày')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0 d-print-none">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Báo cáo cuối ngày</li>
    </ol>
@endsection

@push('page_css')
    <style>
        @media print {
            .c-sidebar,
            .c-header,
            .c-subheader,
            .c-footer,
            .d-print-none {
                display: none !important;
            }
            .c-wrapper,
            .c-body,
            .c-main,
            .container-fluid {
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }
            body.eod-paper-k80 #eod-print-area {
                width: 76mm !important;
                max-width: 76mm !important;
                margin: 0 auto !important;
                font-size: 11px !important;
                line-height: 1.35 !important;
            }
            body.eod-paper-k80 #eod-print-area .card {
                border: 0 !important;
                box-shadow: none !important;
                margin-bottom: 6px !important;
            }
            body.eod-paper-k80 #eod-print-area .card-body,
            body.eod-paper-k80 #eod-print-area .card-header {
                padding: 4px 0 !important;
            }
            body.eod-paper-k80 #eod-print-area .eod-kpi-col {
                flex: 0 0 100% !important;
                max-width: 100% !important;
            }
            body.eod-paper-k80 #eod-print-area table th,
            body.eod-paper-k80 #eod-print-area table td {
                padding: 3px 2px !important;
                font-size: 10.5px !important;
            }
            body.eod-paper-k80 .eod-hide-k80 {
                display: none !important;
            }
            body.eod-paper-a4 #eod-print-area {
                width: 100% !important;
                font-size: 12.5px !important;
            }
        }
    </style>
    <style id="eod-dynamic-page-style">
        @if($paperSize === 'k80')
        @page {
            size: 80mm auto;
            margin: 2mm;
        }
        @else
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        @endif
    </style>
@endpush

@section('content')
    @php
        $f = $report['filters'];
        $s = $report['summary'];
        $exportUrl = route('reports.end-of-day.export', array_filter([
            'start_date' => $f['start_date'],
            'end_date' => $f['end_date'],
            'user_id' => $f['user_id'],
            'cash_shift_id' => $f['cash_shift_id'],
        ], static fn ($v) => $v !== null && $v !== ''));
        $selectedUser = $f['user_id'] ? $users->firstWhere('id', $f['user_id']) : null;
        $selectedShift = $f['cash_shift_id'] ? $shifts->firstWhere('id', $f['cash_shift_id']) : null;
    @endphp

    <div class="container-fluid mb-4">
        @include('reports::partials.nav')

        {{-- Bộ lọc --}}
        <div class="card border-0 shadow-sm mb-3 d-print-none">
            <div class="card-body py-3">
                <form action="{{ route('reports.end-of-day') }}" method="GET">
                    <div class="form-row align-items-end">
                        <div class="col-lg-2 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Từ ngày</label>
                            <input type="date" name="start_date" value="{{ $f['start_date'] }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-lg-2 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Đến ngày</label>
                            <input type="date" name="end_date" value="{{ $f['end_date'] }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-lg-3 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Nhân viên</label>
                            <select name="user_id" class="form-control form-control-sm">
                                <option value="">-- Tất cả nhân viên --</option>
                                @foreach($users as $u)
                                    <option value="{{ $u->id }}" {{ (int) ($f['user_id'] ?? 0) === (int) $u->id ? 'selected' : '' }}>
                                        {{ $u->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-3 col-md-6 mb-2">
                            <label class="small font-weight-bold mb-1">Ca bán hàng</label>
                            <select name="cash_shift_id" class="form-control form-control-sm">
                                <option value="">-- Tất cả ca bán hàng --</option>
                                @foreach($shifts as $shift)
                                    <option value="{{ $shift->id }}" {{ (int) ($f['cash_shift_id'] ?? 0) === (int) $shift->id ? 'selected' : '' }}>
                                        Ca #{{ $shift->id }} — {{ $shift->user?->name ?? 'NV' }} ({{ optional($shift->opened_at)->format('d/m/Y H:i') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-2 col-md-6 mb-2 d-flex">
                            <button type="submit" class="btn btn-sm btn-primary mr-2">
                                <i class="bi bi-funnel"></i> Xem báo cáo
                            </button>
                            <a href="{{ route('reports.end-of-day', ['date' => now()->format('Y-m-d')]) }}"
                               class="btn btn-sm btn-outline-secondary"
                               title="Lọc nhanh hôm nay">
                                Hôm nay
                            </a>
                        </div>
                    </div>
                </form>

                <div class="d-flex flex-wrap justify-content-end border-top pt-2 mt-2">
                    <button type="button" class="btn btn-sm btn-outline-dark mr-2 mb-1" onclick="printEndOfDayReport('k80')">
                        <i class="bi bi-printer mr-1"></i> In khổ K80
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-dark mr-2 mb-1" onclick="printEndOfDayReport('a4')">
                        <i class="bi bi-printer-fill mr-1"></i> In khổ A4
                    </button>
                    <a href="{{ $exportUrl }}" class="btn btn-sm btn-success mb-1">
                        <i class="bi bi-file-earmark-excel mr-1"></i> Xuất Excel (.xlsx)
                    </a>
                </div>
            </div>
        </div>

        {{-- Khối nội dung in & hiển thị --}}
        <div id="eod-print-area">
            <div class="text-center mb-3">
                <h5 class="font-weight-bold mb-1">{{ settings()->company_name ?? 'Nhà Đòm POS' }} — BÁO CÁO CUỐI NGÀY</h5>
                <div class="small text-muted">
                    Kỳ báo cáo:
                    <strong>{{ \Illuminate\Support\Carbon::parse($f['start_date'])->format('d/m/Y') }}</strong>
                    đến
                    <strong>{{ \Illuminate\Support\Carbon::parse($f['end_date'])->format('d/m/Y') }}</strong>
                    @if($selectedUser)
                        · Nhân viên: <strong>{{ $selectedUser->name }}</strong>
                    @endif
                    @if($selectedShift)
                        · Ca: <strong>#{{ $selectedShift->id }}</strong>
                    @endif
                </div>
            </div>

            {{-- Thẻ KPI tổng hợp --}}
            <div class="row mb-3">
                <div class="col-xl-3 col-md-6 mb-2 eod-kpi-col">
                    <div class="card border-0 shadow-sm h-100 mb-0">
                        <div class="card-body py-3">
                            <div class="text-muted small text-uppercase font-weight-bold">Doanh thu bán ({{ number_format($s['orders_count']) }} đơn)</div>
                            <div class="h4 font-weight-bold text-primary mb-1" data-testid="eod-gross-sales">{{ format_currency($s['gross_sales']) }}</div>
                            <div class="small text-muted">
                                Trả hàng ({{ $s['returns_count'] }} phiếu): <strong class="text-danger">-{{ format_currency($s['returns_amount']) }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-2 eod-kpi-col">
                    <div class="card border-0 shadow-sm h-100 mb-0">
                        <div class="card-body py-3">
                            <div class="text-muted small text-uppercase font-weight-bold">Doanh thu thuần</div>
                            <div class="h4 font-weight-bold text-success mb-1" data-testid="eod-net-revenue">{{ format_currency($s['net_sales_revenue']) }}</div>
                            <div class="small text-muted">
                                Ghi nợ mới phát sinh: <strong>{{ format_currency($s['credit_sales_due']) }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-2 eod-kpi-col">
                    <div class="card border-0 shadow-sm h-100 mb-0">
                        <div class="card-body py-3">
                            <div class="text-muted small text-uppercase font-weight-bold">Tổng thực thu (Mọi PTTT)</div>
                            <div class="h4 font-weight-bold text-info mb-1" data-testid="eod-total-collected">{{ format_currency($s['total_collected']) }}</div>
                            <div class="small text-muted">
                                Trong đó thu nợ khách: <strong>{{ format_currency($s['debt_collections_total']) }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-2 eod-kpi-col">
                    <div class="card border-0 shadow-sm h-100 mb-0">
                        <div class="card-body py-3">
                            <div class="text-muted small text-uppercase font-weight-bold">Tổng chi Sổ quỹ</div>
                            <div class="h4 font-weight-bold text-danger mb-1" data-testid="eod-total-payments">{{ format_currency($s['total_payment_vouchers']) }}</div>
                            <div class="small text-muted">
                                Tiền mặt ròng tại két: <strong>{{ format_currency($s['net_physical_cash']) }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bảng thực thu theo phương thức thanh toán --}}
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white py-2">
                    <strong>1. Thực thu theo phương thức thanh toán</strong>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Phương thức thanh toán</th>
                                    <th class="text-right eod-hide-k80">Thu từ đơn bán</th>
                                    <th class="text-right eod-hide-k80">Thu nợ khách hàng</th>
                                    <th class="text-right">Tổng thực thu</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($report['collected_by_method'] as $mRow)
                                    <tr>
                                        <td class="font-weight-bold">{{ $mRow['label'] }}</td>
                                        <td class="text-right eod-hide-k80">{{ format_currency($mRow['sale_receipts']) }}</td>
                                        <td class="text-right eod-hide-k80">{{ format_currency($mRow['debt_collections']) }}</td>
                                        <td class="text-right font-weight-bold text-primary">{{ format_currency($mRow['total']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="thead-light">
                                <tr class="font-weight-bold">
                                    <td>TỔNG CỘNG THỰC THU</td>
                                    <td class="text-right eod-hide-k80">{{ format_currency($s['sale_receipts_total']) }}</td>
                                    <td class="text-right eod-hide-k80">{{ format_currency($s['debt_collections_total']) }}</td>
                                    <td class="text-right text-success">{{ format_currency($s['total_collected']) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Bảng chi tiết thu nợ khách hàng --}}
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white py-2 d-flex justify-content-between">
                    <strong>2. Khoản thu nợ khách hàng ({{ count($report['debt_collections']) }} phiếu)</strong>
                    <strong class="text-info">{{ format_currency($s['debt_collections_total']) }}</strong>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mã phiếu</th>
                                    <th>Thời gian</th>
                                    <th>Khách hàng</th>
                                    <th>Phương thức</th>
                                    <th class="eod-hide-k80">Ghi chú</th>
                                    <th class="text-right">Số tiền</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($report['debt_collections'] as $dc)
                                    <tr>
                                        <td class="font-weight-bold">{{ $dc['code'] }}</td>
                                        <td class="text-nowrap">{{ $dc['voucher_date'] }}</td>
                                        <td>{{ $dc['customer_name'] }}</td>
                                        <td>{{ $dc['method_label'] }}</td>
                                        <td class="eod-hide-k80">{{ $dc['note'] ?: '—' }}</td>
                                        <td class="text-right font-weight-bold">{{ format_currency($dc['amount']) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-3">Không có khoản thu nợ khách hàng trong kỳ.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Bảng các phiếu chi Sổ quỹ --}}
            <div class="card border-0 shadow-sm mb-0">
                <div class="card-header bg-white py-2 d-flex justify-content-between">
                    <strong>3. Các phiếu chi Sổ quỹ ({{ count($report['payment_vouchers']) }} phiếu)</strong>
                    <strong class="text-danger">{{ format_currency($s['total_payment_vouchers']) }}</strong>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mã phiếu</th>
                                    <th>Thời gian</th>
                                    <th>Loại chi</th>
                                    <th class="eod-hide-k80">Quỹ chi</th>
                                    <th class="eod-hide-k80">Nội dung</th>
                                    <th class="text-right">Số tiền</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($report['payment_vouchers'] as $pv)
                                    <tr>
                                        <td class="font-weight-bold">{{ $pv['code'] }}</td>
                                        <td class="text-nowrap">{{ $pv['voucher_date'] }}</td>
                                        <td>{{ $pv['type_name'] }}</td>
                                        <td class="eod-hide-k80">{{ $pv['account_name'] }}</td>
                                        <td class="eod-hide-k80">{{ $pv['note'] ?: '—' }}</td>
                                        <td class="text-right font-weight-bold text-danger">{{ format_currency($pv['amount']) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-3">Không phát sinh phiếu chi trong kỳ.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('page_scripts')
    <script>
        (function () {
            document.body.classList.add('eod-paper-{{ $paperSize }}');

            window.printEndOfDayReport = function (paper) {
                var styleEl = document.getElementById('eod-dynamic-page-style');
                document.body.classList.remove('eod-paper-k80', 'eod-paper-a4');

                if (paper === 'k80') {
                    document.body.classList.add('eod-paper-k80');
                    if (styleEl) {
                        styleEl.textContent = '@page { size: 80mm auto; margin: 2mm; }';
                    }
                } else {
                    document.body.classList.add('eod-paper-a4');
                    if (styleEl) {
                        styleEl.textContent = '@page { size: A4 portrait; margin: 12mm; }';
                    }
                }

                window.print();
            };
        })();
    </script>
@endpush
