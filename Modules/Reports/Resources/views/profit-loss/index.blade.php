@extends('layouts.app')

@section('title', 'Báo cáo lãi lỗ')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Báo cáo lãi lỗ</li>
    </ol>
@endsection

@section('content')
    @php
        $f = $report['filters'];
        $st = $report['statement'];
        $exportUrl = route('reports.profit-loss.export', [
            'start_date' => $f['start_date'],
            'end_date' => $f['end_date'],
        ]);
    @endphp

    <div class="container-fluid mb-4">
        @include('reports::partials.nav')

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-3">
                <form action="{{ route('reports.profit-loss') }}" method="GET" class="form-row align-items-end">
                    <div class="col-lg-3 col-md-4 mb-2 mb-md-0">
                        <label class="small font-weight-bold mb-1">Từ ngày</label>
                        <input type="date" name="start_date" value="{{ $f['start_date'] }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-lg-3 col-md-4 mb-2 mb-md-0">
                        <label class="small font-weight-bold mb-1">Đến ngày</label>
                        <input type="date" name="end_date" value="{{ $f['end_date'] }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-lg-6 col-md-4 d-flex">
                        <button type="submit" class="btn btn-sm btn-primary mr-2">
                            <i class="bi bi-funnel"></i> Xem kết quả kinh doanh
                        </button>
                        <a href="{{ $exportUrl }}" class="btn btn-sm btn-success">
                            <i class="bi bi-file-earmark-excel mr-1"></i> Xuất Excel (.xlsx)
                        </a>
                    </div>
                </form>
            </div>
        </div>

        {{-- KPI Cards --}}
        <div class="row mb-3">
            <div class="col-lg-3 col-md-6 mb-2">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small text-uppercase font-weight-bold">Doanh thu thuần</div>
                        <div class="h4 font-weight-bold text-primary mb-0" data-testid="pnl-net-revenue">{{ format_currency($st['net_revenue']) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-2">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small text-uppercase font-weight-bold">Giá vốn hàng bán thuần</div>
                        <div class="h4 font-weight-bold text-warning mb-0" data-testid="pnl-net-cogs">{{ format_currency($st['net_cogs']) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-2">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small text-uppercase font-weight-bold">Lợi nhuận gộp ({{ number_format($st['gross_margin_percent'], 1, ',', '.') }}%)</div>
                        <div class="h4 font-weight-bold text-info mb-0" data-testid="pnl-gross-profit">{{ format_currency($st['gross_profit']) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-2">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small text-uppercase font-weight-bold">Lãi ròng ({{ number_format($st['net_margin_percent'], 1, ',', '.') }}%)</div>
                        <div class="h4 font-weight-bold {{ $st['net_profit'] >= 0 ? 'text-success' : 'text-danger' }} mb-0" data-testid="pnl-net-profit">
                            {{ format_currency($st['net_profit']) }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Bảng báo cáo kết quả hoạt động kinh doanh --}}
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <strong>Báo cáo kết quả hoạt động kinh doanh (Lãi / Lỗ)</strong>
                <span class="small text-muted">
                    Từ {{ \Illuminate\Support\Carbon::parse($f['start_date'])->format('d/m/Y') }}
                    đến {{ \Illuminate\Support\Carbon::parse($f['end_date'])->format('d/m/Y') }}
                </span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th style="width: 70px;" class="text-center">Mã số</th>
                                <th>Chỉ tiêu kế toán</th>
                                <th>Diễn giải</th>
                                <th class="text-right" style="width: 200px;">Số tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="text-center font-weight-bold">1</td>
                                <td>Doanh thu bán hàng</td>
                                <td class="text-muted small">{{ number_format($st['sales_count']) }} hóa đơn bán hoàn tất</td>
                                <td class="text-right font-weight-bold">{{ format_currency($st['gross_sales_revenue']) }}</td>
                            </tr>
                            <tr>
                                <td class="text-center font-weight-bold">2</td>
                                <td>(-) Giảm trừ doanh thu — Hàng bán bị trả lại</td>
                                <td class="text-muted small">{{ number_format($st['returns_count']) }} phiếu trả hàng hoàn tất</td>
                                <td class="text-right text-danger">-{{ format_currency($st['sales_returns']) }}</td>
                            </tr>
                            <tr class="table-primary font-weight-bold">
                                <td class="text-center">3</td>
                                <td>(=) Doanh thu thuần về bán hàng (1 - 2)</td>
                                <td class="small">Doanh thu bán trừ trả hàng bán</td>
                                <td class="text-right">{{ format_currency($st['net_revenue']) }}</td>
                            </tr>
                            <tr>
                                <td class="text-center font-weight-bold">4</td>
                                <td>Giá vốn hàng xuất bán</td>
                                <td class="text-muted small" title="Dòng bán chưa ghi nhận giá vốn (dữ liệu cũ, giá vốn = 0) sẽ tạm lấy giá vốn hiện tại của sản phẩm, nên có thể lệch so với giá vốn thực tế lúc bán.">Tính từ giá vốn ghi nhận trên từng dòng bán (sale_details.cost_price); dòng chưa có giá vốn tạm dùng giá vốn hiện tại của sản phẩm</td>
                                <td class="text-right">{{ format_currency($st['sold_cogs']) }}</td>
                            </tr>
                            <tr>
                                <td class="text-center font-weight-bold">5</td>
                                <td>(-) Giá vốn hàng bán bị trả lại</td>
                                <td class="text-muted small">Giá vốn thu hồi kho khi khách trả hàng</td>
                                <td class="text-right text-success">-{{ format_currency($st['returned_cogs']) }}</td>
                            </tr>
                            <tr class="bg-light font-weight-bold">
                                <td class="text-center">6</td>
                                <td>(=) Giá vốn hàng bán thuần (4 - 5)</td>
                                <td class="small">COGS ròng của hàng thực bán</td>
                                <td class="text-right text-warning">{{ format_currency($st['net_cogs']) }}</td>
                            </tr>
                            <tr class="table-info font-weight-bold">
                                <td class="text-center">7</td>
                                <td>(=) Lợi nhuận gộp về bán hàng (3 - 6)</td>
                                <td class="small">Tỷ suất lãi gộp: {{ number_format($st['gross_margin_percent'], 2, ',', '.') }}%</td>
                                <td class="text-right">{{ format_currency($st['gross_profit']) }}</td>
                            </tr>
                            <tr class="font-weight-bold">
                                <td class="text-center">8</td>
                                <td>(-) Chi phí hoạt động</td>
                                <td class="text-muted small font-weight-normal">Phiếu chi Sổ quỹ hạch toán KQKD (không trừ trùng chi nhập hàng &amp; hoàn tiền khách trả)</td>
                                <td class="text-right text-danger">-{{ format_currency($st['operating_expenses_total']) }}</td>
                            </tr>
                            @foreach($st['operating_expenses_by_type'] as $exp)
                                <tr class="small text-muted">
                                    <td class="text-center">—</td>
                                    <td class="pl-4">• {{ $exp['type_name'] }}</td>
                                    <td>{{ number_format($exp['vouchers_count']) }} phiếu chi</td>
                                    <td class="text-right">-{{ format_currency($exp['amount']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="font-weight-bold">
                                <td class="text-center">9</td>
                                <td>(+) Thu nhập khác</td>
                                <td class="text-muted small font-weight-normal">Phiếu thu khác hạch toán KQKD (không tính trùng thu bán hàng &amp; hoàn NCC)</td>
                                <td class="text-right text-success">+{{ format_currency($st['other_income_total']) }}</td>
                            </tr>
                            @foreach($st['other_income_by_type'] as $inc)
                                <tr class="small text-muted">
                                    <td class="text-center">—</td>
                                    <td class="pl-4">• {{ $inc['type_name'] }}</td>
                                    <td>{{ number_format($inc['vouchers_count']) }} phiếu thu</td>
                                    <td class="text-right">+{{ format_currency($inc['amount']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="{{ $st['net_profit'] >= 0 ? 'table-success' : 'table-danger' }} font-weight-bold">
                                <td class="text-center">10</td>
                                <td>(=) LỢI NHUẬN THUẦN / LÃI RÒNG (7 - 8 + 9)</td>
                                <td class="small">Tỷ suất lãi ròng: {{ number_format($st['net_margin_percent'], 2, ',', '.') }}%</td>
                                <td class="text-right h5 mb-0 font-weight-bold">{{ format_currency($st['net_profit']) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
