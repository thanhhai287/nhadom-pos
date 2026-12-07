@extends('layouts.app')

@section('title', 'Chi tiết đơn bán hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Đơn bán hàng</a></li>
        <li class="breadcrumb-item active">Chi tiết</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                        <div>
                            Mã đơn: <strong>{{ $sale->reference }}</strong>
                            @if($sale->hasIssuedEInvoice())
                                <span class="badge badge-success ml-2">
                                    <i class="bi bi-lock-fill"></i> Đã phát hành HĐĐT (Khóa sửa / xóa)
                                </span>
                            @endif
                        </div>
                        <div class="d-flex flex-wrap align-items-center" style="gap: 6px;">
                            @can('create_sale_returns')
                                <a class="btn btn-sm btn-warning" href="{{ route('sale-returns.create', ['sale_id' => $sale->id]) }}">
                                    <i class="bi bi-arrow-return-left"></i> Trả hàng
                                </a>
                            @endcan
                            <a class="btn btn-sm btn-success" target="_blank" rel="noopener" href="{{ route('sales.receipt', ['sale' => $sale->id, 'autoprint' => 1]) }}">
                                <i class="bi bi-printer"></i> In hóa đơn
                            </a>
                            <a class="btn btn-sm btn-secondary" href="{{ route('sales.index') }}">
                                <i class="bi bi-box-arrow-right"></i> Quay lại
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                <tr>
                                    <th class="align-middle">Sản phẩm</th>
                                    <th class="align-middle">Số lượng</th>
                                    <th class="align-middle">Chiết khấu</th>
                                    <th class="align-middle">Thành tiền</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($sale->saleDetails as $item)
                                    <tr>
                                        <td class="align-middle">
                                            {{ $item->product_name }}
                                            @if(!empty($item->variant_label))
                                                <span class="badge badge-info ml-1">{{ $item->variant_label }}</span>
                                            @endif
                                        </td>
                                        <td class="align-middle">
                                            {{ $item->quantity }}{{ !empty($item->unit_name) ? ' ' . $item->unit_name : '' }}
                                        </td>
                                        <td class="align-middle">{{ format_currency($item->product_discount_amount) }}</td>
                                        <td class="align-middle">{{ format_currency($item->sub_total) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="row">
                            <div class="col-lg-4 col-sm-5 ml-md-auto">
                                <table class="table">
                                    <tbody>
                                    <tr>
                                        <td class="left"><strong>Chiết khấu ({{ $sale->discount_percentage }}%)</strong></td>
                                        <td class="right">{{ format_currency($sale->discount_amount) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="left"><strong>Tổng cộng</strong></td>
                                        <td class="right"><strong>{{ format_currency($sale->total_amount) }}</strong></td>
                                    </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-3">
                    @includeIf('sale::shipments._sale-panel', ['sale' => $sale, 'customer' => $customer ?? null])
                </div>
            </div>
        </div>
    </div>
@endsection
