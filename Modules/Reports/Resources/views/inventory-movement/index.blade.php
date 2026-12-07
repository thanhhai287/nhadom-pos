@extends('layouts.app')

@section('title', 'Báo cáo xuất nhập tồn')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Báo cáo xuất nhập tồn</li>
    </ol>
@endsection

@section('content')
    @php
        $f = $report['filters'];
        $t = $report['totals'];
        $exportUrl = route('reports.inventory-movement.export', array_filter([
            'start_date' => $f['start_date'],
            'end_date' => $f['end_date'],
            'category_id' => $f['category_id'],
            'q' => $f['q'],
        ], static fn ($v) => $v !== null && $v !== ''));
    @endphp

    <div class="container-fluid mb-4">
        @include('reports::partials.nav')

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-3">
                <form action="{{ route('reports.inventory-movement') }}" method="GET" class="form-row align-items-end">
                    <div class="col-lg-2 col-md-4 mb-2">
                        <label class="small font-weight-bold mb-1">Từ ngày</label>
                        <input type="date" name="start_date" value="{{ $f['start_date'] }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-lg-2 col-md-4 mb-2">
                        <label class="small font-weight-bold mb-1">Đến ngày</label>
                        <input type="date" name="end_date" value="{{ $f['end_date'] }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-lg-3 col-md-4 mb-2">
                        <label class="small font-weight-bold mb-1">Danh mục</label>
                        <select name="category_id" class="form-control form-control-sm">
                            <option value="">-- Tất cả danh mục --</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" {{ (int) ($f['category_id'] ?? 0) === (int) $cat->id ? 'selected' : '' }}>
                                    {{ $cat->category_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6 mb-2">
                        <label class="small font-weight-bold mb-1">Tìm sản phẩm</label>
                        <input type="text" name="q" value="{{ $f['q'] }}" class="form-control form-control-sm" placeholder="Tên, mã SP, barcode...">
                    </div>
                    <div class="col-lg-3 col-md-6 mb-2 d-flex">
                        <button type="submit" class="btn btn-sm btn-primary mr-2">
                            <i class="bi bi-funnel"></i> Xem báo cáo
                        </button>
                        <a href="{{ $exportUrl }}" class="btn btn-sm btn-success">
                            <i class="bi bi-file-earmark-excel mr-1"></i> Xuất Excel (.xlsx)
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center">
                <strong>Báo cáo xuất nhập tồn (từ Sổ cái Thẻ kho)</strong>
                @if($canViewCost && isset($t['closing_value']))
                    <span class="small text-muted">
                        Tổng giá trị tồn cuối kỳ: <strong class="text-primary">{{ format_currency($t['closing_value']) }}</strong>
                    </span>
                @endif
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-striped mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Mã SP</th>
                                <th>Tên sản phẩm</th>
                                <th>Danh mục</th>
                                <th>ĐVT</th>
                                <th class="text-right">Tồn đầu kỳ</th>
                                <th class="text-right">Nhập trong kỳ</th>
                                <th class="text-right">Xuất trong kỳ</th>
                                <th class="text-right">Tồn cuối kỳ</th>
                                @if($canViewCost)
                                    <th class="text-right">Giá vốn ĐV</th>
                                    <th class="text-right">Giá trị tồn cuối kỳ</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($report['rows'] as $row)
                                <tr>
                                    <td class="text-nowrap">{{ $row['product_code'] ?: '—' }}</td>
                                    <td>
                                        <a href="{{ route('products.stock-card', $row['product_id']) }}" class="font-weight-bold text-dark">
                                            {{ $row['product_name'] }}
                                        </a>
                                    </td>
                                    <td>{{ $row['category_name'] }}</td>
                                    <td>{{ $row['unit_name'] }}</td>
                                    <td class="text-right">{{ number_format($row['opening_qty']) }}</td>
                                    <td class="text-right text-success font-weight-bold">+{{ number_format($row['in_qty']) }}</td>
                                    <td class="text-right text-danger font-weight-bold">-{{ number_format($row['out_qty']) }}</td>
                                    <td class="text-right font-weight-bold text-primary">{{ number_format($row['closing_qty']) }}</td>
                                    @if($canViewCost)
                                        <td class="text-right">{{ format_currency($row['unit_cost'] ?? 0) }}</td>
                                        <td class="text-right font-weight-bold">{{ format_currency($row['closing_value'] ?? 0) }}</td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canViewCost ? 10 : 8 }}" class="text-center text-muted py-4">
                                        Chưa có sản phẩm phù hợp với bộ lọc.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if(!empty($report['rows']))
                            <tfoot class="thead-light">
                                <tr class="font-weight-bold">
                                    <td colspan="4">TỔNG CỘNG</td>
                                    <td class="text-right">{{ number_format($t['opening_qty']) }}</td>
                                    <td class="text-right text-success">+{{ number_format($t['in_qty']) }}</td>
                                    <td class="text-right text-danger">-{{ number_format($t['out_qty']) }}</td>
                                    <td class="text-right text-primary">{{ number_format($t['closing_qty']) }}</td>
                                    @if($canViewCost)
                                        <td class="text-right">—</td>
                                        <td class="text-right text-primary">{{ format_currency($t['closing_value'] ?? 0) }}</td>
                                    @endif
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
