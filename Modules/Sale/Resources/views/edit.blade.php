@extends('layouts.app')

@section('title', 'Chỉnh sửa đơn bán hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Đơn bán hàng</a></li>
        <li class="breadcrumb-item active">Chỉnh sửa</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row">
            <div class="col-md-12">
                <form id="sale-form" action="{{ route('sales.update', $sale) }}" method="POST">
                    @csrf
                    @method('patch')
                    @include('utils.alerts')

                    <div class="alert alert-info" role="alert" data-testid="sale-edit-locked-notice">
                        <i class="bi bi-lock-fill mr-1"></i>
                        Hàng hóa, số lượng, giá và số tiền của đơn đã bán không thể sửa trực tiếp để tránh sai lệch tồn kho, công nợ, sổ quỹ và điểm tích lũy.
                        Để điều chỉnh, vui lòng lập <strong>phiếu trả hàng</strong> theo đơn, ghi nhận <strong>thanh toán</strong>, hoặc <strong>xóa đơn</strong> (hệ thống tự hoàn kho, hoàn điểm và hoàn lượt khuyến mãi).
                    </div>

                    <div class="card mb-3">
                        <div class="card-header">
                            <i class="bi bi-pencil-square text-primary mr-1"></i> Đơn bán hàng {{ $sale->reference }}
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="reference">Mã đơn hàng</label>
                                        <input id="reference" type="text" class="form-control" value="{{ $sale->reference }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="date">Ngày bán</label>
                                        <input id="date" type="text" class="form-control" value="{{ \Carbon\Carbon::parse($sale->date)->format('d/m/Y H:i') }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="customer_name">Khách hàng</label>
                                        <input id="customer_name" type="text" class="form-control" value="{{ $sale->customer_name }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="status">Trạng thái</label>
                                        <input id="status" type="text" class="form-control" value="{{ $sale->status_label_vi }}" readonly>
                                    </div>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-sm table-bordered mb-3">
                                    <thead>
                                    <tr>
                                        <th>Sản phẩm</th>
                                        <th class="text-center">Số lượng</th>
                                        <th class="text-right">Đơn giá</th>
                                        <th class="text-right">Thành tiền</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach($sale->saleDetails as $item)
                                        <tr>
                                            <td>
                                                {{ $item->product_name }}
                                                @if(!empty($item->variant_label))
                                                    <span class="badge badge-info ml-1">{{ $item->variant_label }}</span>
                                                @endif
                                                @if(!empty($item->is_gift))
                                                    <span class="badge badge-success ml-1">Quà tặng</span>
                                                @endif
                                            </td>
                                            <td class="text-center">{{ $item->quantity }}{{ !empty($item->unit_name) ? ' ' . $item->unit_name : '' }}</td>
                                            <td class="text-right">{{ format_currency($item->unit_price) }}</td>
                                            <td class="text-right">{{ format_currency($item->sub_total) }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group mb-lg-0">
                                        <label>Tổng cộng</label>
                                        <input type="text" class="form-control" value="{{ format_currency($sale->total_amount) }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-lg-0">
                                        <label>Đã thanh toán</label>
                                        <input type="text" class="form-control" value="{{ format_currency(max(0, $sale->paid_amount - ($sale->change_amount ?? 0))) }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label>Còn nợ</label>
                                        <input type="text" class="form-control" value="{{ format_currency($sale->due_amount) }}" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="form-group mb-0">
                                <label for="note">Ghi chú đơn hàng</label>
                                <textarea name="note" id="note" rows="3" maxlength="1000" class="form-control">{{ old('note', $sale->note) }}</textarea>
                            </div>
                        </div>
                    </div>

                    <div class="nd-sticky-form-bar" data-testid="sticky-form-bar">
                        <a href="{{ route('sales.show', $sale) }}" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> Quay lại
                        </a>
                        <div class="nd-sticky-form-bar__actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg"></i> Lưu ghi chú
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
