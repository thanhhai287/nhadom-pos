@extends('layouts.app')

@section('title', 'Sales Details')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Sales</a></li>
        <li class="breadcrumb-item active">Details</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between ">
                        <div>
                            Mã đơn: <strong>{{ $sale->reference }}</strong>
                            @if($sale->hasIssuedEInvoice())
                                <span class="badge badge-success ml-2">
                                    <i class="bi bi-lock-fill"></i> Đã phát hành HĐĐT (Khóa sửa / xóa)
                                </span>
                            @endif
                        </div>
                        <div class="d-flex align-items-center">
                            @can('create_sale_returns')
                                <a class="btn btn-sm btn-warning mr-2" href="{{ route('sale-returns.create', ['sale_id' => $sale->id]) }}">
                                    <i class="bi bi-arrow-return-left"></i> Trả hàng
                                </a>
                            @endcan
                            <a class="btn btn-sm btn-success mr-2" target="_blank" rel="noopener" href="{{ route('sales.receipt', ['sale' => $sale->id, 'autoprint' => 1]) }}">
                                <i class="bi bi-printer"></i> In hóa đơn
                            </a>
                            <a class="btn btn-sm btn-secondary" href="{{ route('sales.index') }}">
                                <i class="bi bi-box-arrow-right"></i> Thoát
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive-sm">
                            <table class="table table-striped">
                                <thead>
                                <tr>
                                    <th class="align-middle">Product</th>
                                    <th class="align-middle">Quantity</th>
                                    <th class="align-middle">Discount</th>
                                    <th class="align-middle">Sub Total</th>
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
                                            <br>
                                        </td>

                                        <td class="align-middle">
                                            {{ $item->quantity }}{{ !empty($item->unit_name) ? ' ' . $item->unit_name : '' }}
                                        </td>

                                        <td class="align-middle">
                                            {{ format_currency($item->product_discount_amount) }}
                                        </td>

                                        <td class="align-middle">
                                            {{ format_currency($item->sub_total) }}
                                        </td>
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
                                        <td class="left"><strong>Discount ({{ $sale->discount_percentage }}%)</strong></td>
                                        <td class="right">{{ format_currency($sale->discount_amount) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="left"><strong>Total</strong></td>
                                        <td class="right"><strong>{{ format_currency($sale->total_amount) }}</strong></td>
                                    </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

