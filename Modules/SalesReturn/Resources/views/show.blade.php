@extends('layouts.app')

@section('title', 'Chi tiết phiếu trả hàng ' . $sale_return->reference)

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.index') }}">Trả hàng bán</a></li>
        <li class="breadcrumb-item active">{{ $sale_return->reference }}</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="card">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <div>
                    Mã phiếu trả: <strong>{{ $sale_return->reference }}</strong>
                    @if($sale_return->sale)
                        — Theo hóa đơn gốc:
                        <a href="{{ route('sales.show', $sale_return->sale->id) }}">
                            <strong>{{ $sale_return->sale->reference }}</strong>
                        </a>
                    @endif
                </div>
                <div>
                    <a target="_blank" class="btn btn-sm btn-secondary" href="{{ route('sale-returns.pdf', $sale_return->id) }}">
                        <i class="bi bi-printer"></i> In PDF
                    </a>
                    <a class="btn btn-sm btn-outline-dark ml-1" href="{{ route('sale-returns.index') }}">
                        Quay lại danh sách
                    </a>
                </div>
            </div>

            <div class="card-body">
                <div class="row mb-4">
                    <div class="col-sm-4">
                        <h6 class="font-weight-bold border-bottom pb-2">Cửa hàng</h6>
                        <div><strong>{{ settings()->company_name }}</strong></div>
                        <div>{{ settings()->company_address }}</div>
                        <div>SĐT: {{ settings()->company_phone }}</div>
                    </div>

                    <div class="col-sm-4">
                        <h6 class="font-weight-bold border-bottom pb-2">Khách hàng</h6>
                        <div><strong>{{ $sale_return->customer_name }}</strong></div>
                        @if($customer && !empty($customer->customer_phone))
                            <div>SĐT: {{ $customer->customer_phone }}</div>
                        @endif
                        @if($customer && !empty($customer->address))
                            <div>{{ $customer->address }}</div>
                        @endif
                    </div>

                    <div class="col-sm-4">
                        <h6 class="font-weight-bold border-bottom pb-2">Thông tin phiếu trả</h6>
                        <div>Ngày lập: <strong>{{ \Carbon\Carbon::parse($sale_return->date)->format('d/m/Y H:i') }}</strong></div>
                        <div>Người lập: <strong>{{ $sale_return->user?->name ?? 'Hệ thống' }}</strong></div>
                        <div>
                            Phương thức hoàn:
                            <strong>
                                @php
                                    $methodMap = [
                                        'Cash' => 'Tiền mặt',
                                        'Bank Transfer' => 'Chuyển khoản',
                                        'Debt Credit' => 'Cấn trừ công nợ',
                                    ];
                                    $mKey = $sale_return->refund_method ?: $sale_return->payment_method;
                                @endphp
                                {{ $methodMap[$mKey] ?? $mKey }}
                            </strong>
                        </div>
                        @if(!empty($sale_return->reason ?: $sale_return->note))
                            <div>Lý do: <em>{{ $sale_return->reason ?: $sale_return->note }}</em></div>
                        @endif
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped table-bordered">
                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th class="text-center">Số lượng trả</th>
                                <th class="text-right">Đơn giá hoàn</th>
                                <th class="text-right">CK đơn phân bổ</th>
                                <th class="text-right">Thành tiền hoàn</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sale_return->saleReturnDetails as $item)
                                <tr>
                                    <td>
                                        <strong>{{ $item->product_name }}</strong>
                                        @if(!empty($item->variant_label))
                                            <span class="badge badge-info ml-1">{{ $item->variant_label }}</span>
                                        @endif
                                        @if(!empty($item->product_code))
                                            <span class="badge badge-light ml-1">{{ $item->product_code }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        {{ $item->quantity }}{{ !empty($item->unit_name) ? ' ' . $item->unit_name : '' }}
                                    </td>
                                    <td class="text-right">{{ format_currency($item->unit_price) }}</td>
                                    <td class="text-right">{{ format_currency($item->product_discount_amount) }}</td>
                                    <td class="text-right"><strong>{{ format_currency($item->sub_total) }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="row">
                    <div class="col-lg-4 col-sm-6 ml-auto">
                        <table class="table table-sm">
                            <tbody>
                                <tr>
                                    <td><strong>Tổng giá trị hàng trả</strong></td>
                                    <td class="text-right"><strong>{{ format_currency($sale_return->total_amount) }}</strong></td>
                                </tr>
                                @if($sale_return->sale_id)
                                    @php
                                        $cashRefunded = $sale_return->saleReturnPayments->sum('amount');
                                    @endphp
                                    @if((float) $sale_return->due_reduction_amount > 0)
                                        <tr>
                                            <td>Trừ vào công nợ hóa đơn gốc</td>
                                            <td class="text-right">{{ format_currency($sale_return->due_reduction_amount) }}</td>
                                        </tr>
                                    @endif
                                    @if((int) $sale_return->points_restored > 0)
                                        <tr>
                                            <td>Hoàn điểm tích lũy ({{ number_format((int) $sale_return->points_restored, 0, ',', '.') }} điểm)</td>
                                            <td class="text-right">{{ format_currency($sale_return->points_restored_amount) }}</td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td>Tiền hoàn cho khách</td>
                                        <td class="text-right">{{ format_currency($cashRefunded) }}</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
