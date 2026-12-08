@extends('layouts.app')

@section('title', 'Phiếu xuất hủy ' . $writeOff->reference)

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('write-offs.index') }}">Xuất hủy</a></li>
        <li class="breadcrumb-item active">{{ $writeOff->reference }}</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-start">
                    <div>
                        <h4 class="mb-1 font-weight-bold">
                            Phiếu xuất hủy {{ $writeOff->reference }}
                            <span class="badge badge-danger ml-2">{{ $writeOff->reason_category_label }}</span>
                        </h4>
                        <div class="text-muted small">
                            Ngày xuất hủy: <strong>{{ optional($writeOff->write_off_date)->format('d/m/Y H:i') }}</strong>
                            | Người lập: <strong>{{ $writeOff->user?->name ?? '—' }}</strong>
                        </div>
                    </div>
                    <a href="{{ route('write-offs.index') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Danh sách phiếu xuất hủy
                    </a>
                </div>

                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="border rounded p-3 bg-light h-100">
                            <div class="small text-muted">Lý do xuất hủy</div>
                            <div class="font-weight-bold">{{ $writeOff->reason }}</div>
                            @if($writeOff->note)
                                <div class="small text-muted mt-1">Ghi chú: {{ $writeOff->note }}</div>
                            @endif
                        </div>
                    </div>
                    <div class="col-md-3 mt-2 mt-md-0">
                        <div class="border rounded p-3 bg-light text-center h-100">
                            <div class="small text-muted">Tổng số lượng hủy</div>
                            <div class="h4 mb-0 font-weight-bold text-danger">-{{ number_format($writeOff->total_quantity) }}</div>
                        </div>
                    </div>
                    <div class="col-md-3 mt-2 mt-md-0">
                        <div class="border rounded p-3 bg-light text-center h-100">
                            <div class="small text-muted">Tổng giá trị hủy (theo giá vốn)</div>
                            <div class="h4 mb-0 font-weight-bold text-danger">@can('view_cost_and_profit'){{ format_currency($writeOff->total_amount) }}@else — @endcan</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <strong>Chi tiết mặt hàng đã xuất hủy</strong>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>#</th>
                                <th>Sản phẩm / Biến thể</th>
                                <th class="text-right">Số lượng hủy</th>
                                <th class="text-right">Đơn giá vốn</th>
                                <th class="text-right">Thành tiền hủy</th>
                                <th>Ghi chú dòng</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($writeOff->items as $idx => $item)
                                <tr>
                                    <td>{{ $idx + 1 }}</td>
                                    <td>
                                        <div class="font-weight-bold">
                                            @if($item->product)
                                                <a href="{{ route('products.stock-card', $item->product->id) }}">{{ $item->product->product_name }}</a>
                                            @else
                                                SP #{{ $item->product_id }}
                                            @endif
                                            @if($item->variant_label)
                                                <span class="badge badge-info">{{ $item->variant_label }}</span>
                                            @endif
                                        </div>
                                        <div class="small text-muted">
                                            Mã: {{ $item->variant?->sku ?? ($item->product?->product_code ?: '—') }}
                                        </div>
                                    </td>
                                    <td class="text-right font-weight-bold text-danger">-{{ number_format($item->quantity) }} {{ $item->product?->product_unit ?? '' }}</td>
                                    <td class="text-right">@can('view_cost_and_profit'){{ format_currency($item->unit_cost) }}@else — @endcan</td>
                                    <td class="text-right font-weight-bold text-danger">@can('view_cost_and_profit'){{ format_currency($item->sub_total) }}@else — @endcan</td>
                                    <td>{{ $item->item_reason ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
