@extends('layouts.app')

@section('title', 'Doanh thu theo nhóm ngành thuế')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Doanh thu theo nhóm ngành thuế</li>
    </ol>
@endsection

@section('content')
    @php
        $f = $report['filters'];
        $t = $report['totals'];
        $profile = $report['tax_profile'];
        $exportParams = array_filter([
            'year' => $f['year'],
            'period_type' => $f['period_type'],
            'period' => $f['period'],
        ], static fn ($v) => $v !== null && $v !== '');
        $exportUrl = route('reports.tax-revenue.export', $exportParams);
    @endphp

    <div class="container-fluid mb-4">
        @include('reports::partials.nav')

        <div class="alert alert-warning border-warning shadow-sm mb-3" data-testid="tax-revenue-disclaimer">
            <i class="bi bi-info-circle-fill mr-1"></i>
            <strong>{{ $report['disclaimer'] }}</strong>
            @can('access_settings')
                <a href="{{ route('settings.index') }}#tax-settings-card" class="ml-2 font-weight-bold text-dark">
                    (Cấu hình tỷ lệ % nhóm ngành thuế &rarr;)
                </a>
            @endcan
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-3">
                <form action="{{ route('reports.tax-revenue') }}" method="GET">
                    <div class="form-row align-items-end">
                        <div class="col-lg-2 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Năm báo cáo</label>
                            <input type="number" name="year" min="2000" max="2100" value="{{ $f['year'] }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-lg-3 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Chế độ xem kỳ</label>
                            <select name="period_type" class="form-control form-control-sm" onchange="this.form.period.value=''; this.form.submit()">
                                <option value="quarter" {{ $f['period_type'] === 'quarter' ? 'selected' : '' }}>Theo Quý (Quý 1 — Quý 4)</option>
                                <option value="month" {{ $f['period_type'] === 'month' ? 'selected' : '' }}>Theo Tháng (Tháng 01 — Tháng 12)</option>
                            </select>
                        </div>
                        <div class="col-lg-3 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Kỳ cụ thể</label>
                            <select name="period" class="form-control form-control-sm">
                                <option value="">-- Toàn bộ năm {{ $f['year'] }} --</option>
                                @if($f['period_type'] === 'month')
                                    @for($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}" {{ (int) ($f['period'] ?? 0) === $m ? 'selected' : '' }}>
                                            Tháng {{ sprintf('%02d/%d', $m, $f['year']) }}
                                        </option>
                                    @endfor
                                @else
                                    @for($q = 1; $q <= 4; $q++)
                                        <option value="{{ $q }}" {{ (int) ($f['period'] ?? 0) === $q ? 'selected' : '' }}>
                                            Quý {{ $q }}/{{ $f['year'] }}
                                        </option>
                                    @endfor
                                @endif
                            </select>
                        </div>
                        <div class="col-lg-4 col-md-12 mb-2 d-flex">
                            <button type="submit" class="btn btn-sm btn-primary mr-2">
                                <i class="bi bi-funnel"></i> Xem báo cáo
                            </button>
                            <a href="{{ $exportUrl }}" class="btn btn-sm btn-success">
                                <i class="bi bi-file-earmark-excel mr-1"></i> Xuất Excel (.xlsx)
                            </a>
                        </div>
                    </div>
                </form>

                @if(!empty($profile['tax_code']) || !empty($profile['business_type_label']) || !empty($profile['primary_industry']))
                    <div class="border-top pt-2 mt-2 small text-muted d-flex flex-wrap">
                        @if(!empty($profile['tax_code']))
                            <span class="mr-3">MST: <strong class="text-dark">{{ $profile['tax_code'] }}</strong></span>
                        @endif
                        @if(!empty($profile['business_type_label']))
                            <span class="mr-3">Loại hình: <strong class="text-dark">{{ $profile['business_type_label'] }}</strong></span>
                        @endif
                        @if(!empty($profile['tax_method_label']))
                            <span class="mr-3">Phương pháp: <strong class="text-dark">{{ $profile['tax_method_label'] }}</strong></span>
                        @endif
                        @if(!empty($profile['primary_industry']))
                            <span>Ngành nghề chính: <strong class="text-dark">{{ $profile['primary_industry'] }}</strong></span>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center">
                <strong>Tổng hợp theo Nhóm ngành thuế ({{ \Carbon\Carbon::parse($f['start_date'])->format('d/m/Y') }} — {{ \Carbon\Carbon::parse($f['end_date'])->format('d/m/Y') }})</strong>
                <span class="badge badge-light border text-muted">{{ $report['disclaimer'] }}</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-striped mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Mã nhóm</th>
                                <th>Nhóm ngành thuế</th>
                                <th class="text-right">Số đơn</th>
                                <th class="text-right">Doanh thu bán</th>
                                <th class="text-right">Trả hàng</th>
                                <th class="text-right">Doanh thu thuần</th>
                                <th class="text-right">% GTGT</th>
                                <th class="text-right">GTGT ước tính (tham khảo)</th>
                                <th class="text-right">% TNCN</th>
                                <th class="text-right">TNCN ước tính (tham khảo)</th>
                                <th class="text-right">Tổng thuế ước tính (tham khảo)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($report['groups_summary'] as $gRow)
                                <tr>
                                    <td class="font-weight-bold">{{ $gRow['group_code'] }}</td>
                                    <td>{{ $gRow['group_name'] }}</td>
                                    <td class="text-right">{{ number_format($gRow['orders_count'], 0, ',', '.') }}</td>
                                    <td class="text-right">{{ format_currency($gRow['gross_revenue']) }}</td>
                                    <td class="text-right text-danger">{{ format_currency($gRow['return_amount']) }}</td>
                                    <td class="text-right font-weight-bold text-primary">{{ format_currency($gRow['net_revenue']) }}</td>
                                    <td class="text-right">{{ number_format($gRow['vat_rate'], 2, ',', '.') }}%</td>
                                    <td class="text-right">{{ format_currency($gRow['estimated_vat']) }}</td>
                                    <td class="text-right">{{ number_format($gRow['pit_rate'], 2, ',', '.') }}%</td>
                                    <td class="text-right">{{ format_currency($gRow['estimated_pit']) }}</td>
                                    <td class="text-right font-weight-bold text-dark">{{ format_currency($gRow['estimated_total_tax']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="text-center text-muted py-4">
                                        Chưa có dữ liệu doanh thu hoặc nhóm ngành thuế trong kỳ đã chọn.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot class="bg-light font-weight-bold">
                            <tr>
                                <td colspan="2">TỔNG CỘNG</td>
                                <td class="text-right">{{ number_format($t['orders_count'], 0, ',', '.') }}</td>
                                <td class="text-right">{{ format_currency($t['gross_revenue']) }}</td>
                                <td class="text-right text-danger">{{ format_currency($t['return_amount']) }}</td>
                                <td class="text-right text-primary">{{ format_currency($t['net_revenue']) }}</td>
                                <td class="text-right">—</td>
                                <td class="text-right">{{ format_currency($t['estimated_vat']) }}</td>
                                <td class="text-right">—</td>
                                <td class="text-right">{{ format_currency($t['estimated_pit']) }}</td>
                                <td class="text-right text-success">{{ format_currency($t['estimated_total_tax']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center">
                <strong>Chi tiết theo {{ $f['period_type'] === 'month' ? 'Tháng' : 'Quý' }} năm {{ $f['year'] }}</strong>
                <span class="small text-muted">{{ $report['disclaimer'] }}</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Kỳ</th>
                                <th>Nhóm ngành thuế</th>
                                <th class="text-right">Số đơn</th>
                                <th class="text-right">Doanh thu bán</th>
                                <th class="text-right">Trả hàng</th>
                                <th class="text-right">Doanh thu thuần</th>
                                <th class="text-right">GTGT tham khảo</th>
                                <th class="text-right">TNCN tham khảo</th>
                                <th class="text-right">Tổng thuế tham khảo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($report['period_rows'] as $pRow)
                                @if(!empty($pRow['groups']))
                                    @foreach($pRow['groups'] as $idx => $pg)
                                        <tr>
                                            @if($idx === 0)
                                                <td rowspan="{{ count($pRow['groups']) + 1 }}" class="align-middle font-weight-bold bg-light">
                                                    {{ $pRow['period_label'] }}
                                                </td>
                                            @endif
                                            <td>{{ $pg['group_name'] }} <span class="text-muted small">({{ $pg['group_code'] }})</span></td>
                                            <td class="text-right">{{ number_format($pg['orders_count'], 0, ',', '.') }}</td>
                                            <td class="text-right">{{ format_currency($pg['gross_revenue']) }}</td>
                                            <td class="text-right text-danger">{{ format_currency($pg['return_amount']) }}</td>
                                            <td class="text-right font-weight-bold">{{ format_currency($pg['net_revenue']) }}</td>
                                            <td class="text-right">{{ format_currency($pg['estimated_vat']) }}</td>
                                            <td class="text-right">{{ format_currency($pg['estimated_pit']) }}</td>
                                            <td class="text-right font-weight-bold">{{ format_currency($pg['estimated_total_tax']) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="bg-light font-weight-bold">
                                        <td>Cộng {{ $pRow['period_label'] }}</td>
                                        <td class="text-right">{{ number_format($pRow['subtotal']['orders_count'], 0, ',', '.') }}</td>
                                        <td class="text-right">{{ format_currency($pRow['subtotal']['gross_revenue']) }}</td>
                                        <td class="text-right text-danger">{{ format_currency($pRow['subtotal']['return_amount']) }}</td>
                                        <td class="text-right text-primary">{{ format_currency($pRow['subtotal']['net_revenue']) }}</td>
                                        <td class="text-right">{{ format_currency($pRow['subtotal']['estimated_vat']) }}</td>
                                        <td class="text-right">{{ format_currency($pRow['subtotal']['estimated_pit']) }}</td>
                                        <td class="text-right text-success">{{ format_currency($pRow['subtotal']['estimated_total_tax']) }}</td>
                                    </tr>
                                @else
                                    <tr>
                                        <td class="font-weight-bold bg-light">{{ $pRow['period_label'] }}</td>
                                        <td colspan="8" class="text-muted small">Không phát sinh giao dịch</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
