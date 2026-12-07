@extends('layouts.app')

@section('title', 'Báo cáo bán hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Báo cáo bán hàng</li>
    </ol>
@endsection

@section('content')
    @php
        $f = $report['filters'];
        $t = $report['totals'];
        $groupBy = $f['group_by'];
        $exportUrl = route('reports.sales.export', [
            'start_date' => $f['start_date'],
            'end_date' => $f['end_date'],
            'group_by' => $groupBy,
            'interval' => $f['interval'],
        ]);
    @endphp

    <div class="container-fluid mb-4">
        @include('reports::partials.nav')

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-3">
                <form action="{{ route('reports.sales') }}" method="GET">
                    <div class="form-row align-items-end">
                        <div class="col-lg-3 col-md-6 mb-2">
                            <label class="small font-weight-bold mb-1">Chiều phân tích</label>
                            <select name="group_by" class="form-control form-control-sm" onchange="this.form.submit()">
                                @foreach($groupByOptions as $gKey => $gLabel)
                                    <option value="{{ $gKey }}" {{ $groupBy === $gKey ? 'selected' : '' }}>{{ $gLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if($groupBy === 'time')
                            <div class="col-lg-2 col-md-6 mb-2">
                                <label class="small font-weight-bold mb-1">Đơn vị thời gian</label>
                                <select name="interval" class="form-control form-control-sm" onchange="this.form.submit()">
                                    <option value="day" {{ $f['interval'] === 'day' ? 'selected' : '' }}>Theo ngày</option>
                                    <option value="month" {{ $f['interval'] === 'month' ? 'selected' : '' }}>Theo tháng</option>
                                </select>
                            </div>
                        @endif
                        <div class="col-lg-2 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Từ ngày</label>
                            <input type="date" name="start_date" value="{{ $f['start_date'] }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-lg-2 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Đến ngày</label>
                            <input type="date" name="end_date" value="{{ $f['end_date'] }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-lg-3 col-md-4 mb-2 d-flex">
                            <button type="submit" class="btn btn-sm btn-primary mr-2">
                                <i class="bi bi-funnel"></i> Lọc dữ liệu
                            </button>
                            <a href="{{ $exportUrl }}" class="btn btn-sm btn-success">
                                <i class="bi bi-file-earmark-excel mr-1"></i> Xuất Excel (.xlsx)
                            </a>
                        </div>
                    </div>
                </form>

                {{-- Tab chuyển nhanh 5 chiều --}}
                <div class="d-flex flex-wrap border-top pt-2 mt-2">
                    @foreach($groupByOptions as $gKey => $gLabel)
                        <a href="{{ route('reports.sales', ['group_by' => $gKey, 'start_date' => $f['start_date'], 'end_date' => $f['end_date'], 'interval' => $f['interval']]) }}"
                           class="badge {{ $groupBy === $gKey ? 'badge-primary' : 'badge-light border text-dark' }} mr-2 mb-1 p-2">
                            {{ $gLabel }}
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center">
                <strong>Báo cáo bán hàng — {{ $report['group_by_label'] }}</strong>
                <span class="small text-muted">
                    Doanh thu thuần toàn kỳ: <strong class="text-success">{{ format_currency($t['net_revenue']) }}</strong>
                </span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-striped mb-0">
                        <thead class="thead-light">
                            <tr>
                                @if($groupBy === 'product')
                                    <th>Mã SP</th>
                                    <th>Sản phẩm</th>
                                    <th>ĐVT</th>
                                    <th class="text-right">Số đơn</th>
                                    <th class="text-right">SL bán</th>
                                    <th class="text-right">SL trả</th>
                                    <th class="text-right">SL thuần</th>
                                @elseif($groupBy === 'category')
                                    <th>Danh mục</th>
                                    <th class="text-right">Số đơn</th>
                                    <th class="text-right">SL bán</th>
                                    <th class="text-right">SL trả</th>
                                    <th class="text-right">SL thuần</th>
                                @elseif($groupBy === 'customer')
                                    <th>Khách hàng</th>
                                    <th>Điện thoại</th>
                                    <th class="text-right">Số đơn</th>
                                    <th class="text-right">Chiết khấu đơn</th>
                                @elseif($groupBy === 'staff')
                                    <th>Nhân viên</th>
                                    <th class="text-right">Số đơn</th>
                                    <th class="text-right">Chiết khấu đơn</th>
                                @else
                                    <th>Thời gian</th>
                                    <th class="text-right">Số đơn</th>
                                    <th class="text-right">Chiết khấu đơn</th>
                                @endif
                                <th class="text-right">Doanh thu bán</th>
                                <th class="text-right">Trả hàng</th>
                                <th class="text-right">Doanh thu thuần</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($report['rows'] as $row)
                                <tr>
                                    @if($groupBy === 'product')
                                        <td class="text-nowrap">{{ $row['product_code'] ?: '—' }}</td>
                                        <td class="font-weight-bold">{{ $row['dimension_label'] }}</td>
                                        <td>{{ $row['unit_name'] }}</td>
                                        <td class="text-right">{{ number_format($row['orders_count']) }}</td>
                                        <td class="text-right">{{ number_format($row['sold_qty']) }}</td>
                                        <td class="text-right text-danger">{{ number_format($row['returned_qty']) }}</td>
                                        <td class="text-right font-weight-bold">{{ number_format($row['net_qty']) }}</td>
                                    @elseif($groupBy === 'category')
                                        <td class="font-weight-bold">{{ $row['dimension_label'] }}</td>
                                        <td class="text-right">{{ number_format($row['orders_count']) }}</td>
                                        <td class="text-right">{{ number_format($row['sold_qty']) }}</td>
                                        <td class="text-right text-danger">{{ number_format($row['returned_qty']) }}</td>
                                        <td class="text-right font-weight-bold">{{ number_format($row['net_qty']) }}</td>
                                    @elseif($groupBy === 'customer')
                                        <td class="font-weight-bold">{{ $row['dimension_label'] }}</td>
                                        <td>{{ $row['customer_phone'] ?: '—' }}</td>
                                        <td class="text-right">{{ number_format($row['orders_count']) }}</td>
                                        <td class="text-right">{{ format_currency($row['discount_amount']) }}</td>
                                    @else
                                        <td class="font-weight-bold">{{ $row['dimension_label'] }}</td>
                                        <td class="text-right">{{ number_format($row['orders_count']) }}</td>
                                        <td class="text-right">{{ format_currency($row['discount_amount']) }}</td>
                                    @endif
                                    <td class="text-right text-primary font-weight-bold">{{ format_currency($row['gross_revenue']) }}</td>
                                    <td class="text-right text-danger">{{ format_currency($row['return_amount']) }}</td>
                                    <td class="text-right text-success font-weight-bold">{{ format_currency($row['net_revenue']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">
                                        Không có dữ liệu bán hàng trong khoảng ngày đã chọn.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if(!empty($report['rows']))
                            <tfoot class="thead-light">
                                <tr class="font-weight-bold">
                                    @if($groupBy === 'product')
                                        <td colspan="3">TỔNG CỘNG</td>
                                        <td class="text-right">—</td>
                                        <td class="text-right">{{ number_format($t['sold_qty']) }}</td>
                                        <td class="text-right text-danger">{{ number_format($t['returned_qty']) }}</td>
                                        <td class="text-right">{{ number_format($t['net_qty']) }}</td>
                                    @elseif($groupBy === 'category')
                                        <td>TỔNG CỘNG</td>
                                        <td class="text-right">—</td>
                                        <td class="text-right">{{ number_format($t['sold_qty']) }}</td>
                                        <td class="text-right text-danger">{{ number_format($t['returned_qty']) }}</td>
                                        <td class="text-right">{{ number_format($t['net_qty']) }}</td>
                                    @elseif($groupBy === 'customer')
                                        <td colspan="2">TỔNG CỘNG</td>
                                        <td class="text-right">{{ number_format($t['orders_count']) }}</td>
                                        <td class="text-right">{{ format_currency($t['discount_amount']) }}</td>
                                    @else
                                        <td>TỔNG CỘNG</td>
                                        <td class="text-right">{{ number_format($t['orders_count']) }}</td>
                                        <td class="text-right">{{ format_currency($t['discount_amount']) }}</td>
                                    @endif
                                    <td class="text-right text-primary">{{ format_currency($t['gross_revenue']) }}</td>
                                    <td class="text-right text-danger">{{ format_currency($t['return_amount']) }}</td>
                                    <td class="text-right text-success">{{ format_currency($t['net_revenue']) }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
