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
            <div class="col-12">
                <livewire:search-product/>
            </div>
        </div>

        <div class="row mt-3">
            <div class="col-md-12">
                <form id="sale-form" action="{{ route('sales.update', $sale) }}" method="POST">
                    @csrf
                    @method('patch')
                    @include('utils.alerts')

                    <div class="card mb-3">
                        <div class="card-header">
                            <i class="bi bi-pencil-square text-primary mr-1"></i> Cập nhật đơn bán hàng {{ $sale->reference }}
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="reference">Mã đơn hàng <span class="text-danger">*</span></label>
                                        <input id="reference" type="text" class="form-control" name="reference" required value="{{ $sale->reference }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="date">Ngày bán <span class="text-danger">*</span></label>
                                        <input id="date" type="date" class="form-control" name="date" required value="{{ \Carbon\Carbon::parse($sale->date)->format('Y-m-d') }}">
                                    </div>
                                </div>
                            </div>

                            <livewire:product-cart :cartInstance="'sale'" :data="$sale"/>

                            <div class="form-row mt-2">
                                <div class="col-lg-4 d-none">
                                    <div class="form-group">
                                        <label for="status">Trạng thái <span class="text-danger">*</span></label>
                                        <select class="form-control" name="status" id="status" required>
                                            <option {{ $sale->status == 'Pending' ? 'selected' : '' }} value="Pending">Chờ xử lý</option>
                                            <option {{ $sale->status == 'Shipped' ? 'selected' : '' }} value="Shipped">Đang giao</option>
                                            <option {{ $sale->status == 'Completed' ? 'selected' : '' }} value="Completed">Hoàn thành</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group mb-lg-0">
                                        <label for="payment_method">Phương thức thanh toán <span class="text-danger">*</span></label>
                                        <select class="form-control" name="payment_method" id="payment_method" required>
                                            <option {{ $sale->payment_method == 'Cash' ? 'selected' : '' }} value="Cash">Tiền mặt</option>
                                            <option {{ $sale->payment_method == 'Bank Transfer' ? 'selected' : '' }} value="Bank Transfer">Chuyển khoản</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group mb-0">
                                        <label for="paid_amount">Số tiền đã thanh toán (₫) <span class="text-danger">*</span></label>
                                        <input id="paid_amount" type="text" data-money-input class="form-control" name="paid_amount" required value="{{ (int) round($sale->paid_amount) }}" @cannot('access_user_management') readonly @endcannot>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="nd-advanced-card">
                        <button
                            class="nd-advanced-toggle"
                            type="button"
                            data-toggle="collapse"
                            data-target="#sale-edit-advanced"
                            aria-expanded="{{ !empty($sale->note) ? 'true' : 'false' }}"
                            aria-controls="sale-edit-advanced"
                        >
                            <span><i class="bi bi-sliders text-primary mr-2"></i> Nâng cao (Ghi chú đơn hàng)</span>
                            <i class="bi bi-chevron-down nd-advanced-toggle__chevron"></i>
                        </button>
                        <div id="sale-edit-advanced" class="collapse {{ !empty($sale->note) ? 'show' : '' }}">
                            <div class="p-3">
                                <div class="form-group mb-0">
                                    <label for="note">Ghi chú (nếu có)</label>
                                    <textarea name="note" id="note" rows="3" class="form-control">{{ $sale->note }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end" style="gap: 8px;">
                        <a href="{{ route('sales.index') }}" class="btn btn-outline-secondary">Quay lại</a>
                        <button type="submit" class="btn btn-primary">
                            Cập nhật đơn hàng <i class="bi bi-check"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
