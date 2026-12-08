@extends('layouts.app')

@section('title', 'Tạo đơn bán hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Đơn bán hàng</a></li>
        <li class="breadcrumb-item active">Thêm mới</li>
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
                <form id="sale-form" action="{{ route('sales.store') }}" method="POST">
                    @csrf
                    @include('utils.alerts')

                    <div class="card mb-3">
                        <div class="card-header">
                            <i class="bi bi-receipt text-primary mr-1"></i> Thông tin đơn bán hàng
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="customer_id">Khách hàng <span class="text-danger">*</span></label>
                                        <select class="form-control" name="customer_id" id="customer_id" required>
                                            @foreach(\Modules\People\Entities\Customer::all() as $customer)
                                                <option value="{{ $customer->id }}">{{ $customer->customer_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="date">Ngày bán <span class="text-danger">*</span></label>
                                        <input id="date" type="date" class="form-control" name="date" required value="{{ now()->format('Y-m-d') }}">
                                    </div>
                                </div>
                            </div>

                            <livewire:product-cart :cartInstance="'sale'"/>

                            <div class="form-row mt-2">
                                <div class="col-lg-6">
                                    <div class="form-group mb-lg-0">
                                        <label for="payment_method">Phương thức thanh toán <span class="text-danger">*</span></label>
                                        <select class="form-control" name="payment_method" id="payment_method" required>
                                            <option value="Cash">Tiền mặt</option>
                                            <option value="Bank Transfer">Chuyển khoản</option>
                                            <option value="Credit Card">Thẻ tín dụng</option>
                                            <option value="Cheque">Séc</option>
                                            <option value="Other">Khác</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group mb-0">
                                        <label for="paid_amount">Số tiền khách trả (₫) <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <input id="paid_amount" type="text" data-money-input class="form-control" name="paid_amount" required value="0">
                                            <div class="input-group-append">
                                                <button id="getTotalAmount" class="btn btn-primary" type="button">
                                                    <i class="bi bi-check-square"></i> Thu đủ
                                                </button>
                                            </div>
                                        </div>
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
                            data-target="#sale-create-advanced"
                            aria-expanded="false"
                            aria-controls="sale-create-advanced"
                        >
                            <span><i class="bi bi-sliders text-primary mr-2"></i> Nâng cao (Mã đơn, Trạng thái &amp; Ghi chú)</span>
                            <i class="bi bi-chevron-down nd-advanced-toggle__chevron"></i>
                        </button>
                        <div id="sale-create-advanced" class="collapse">
                            <div class="p-3">
                                <div class="form-row">
                                    <div class="col-lg-6">
                                        <div class="form-group">
                                            <label for="reference">Mã đơn hàng <span class="text-danger">*</span></label>
                                            <input id="reference" type="text" class="form-control" name="reference" required readonly value="SL">
                                        </div>
                                    </div>
                                    <div class="col-lg-6">
                                        <div class="form-group">
                                            <label for="status">Trạng thái <span class="text-danger">*</span></label>
                                            <select class="form-control" name="status" id="status" required>
                                                <option value="Completed" selected>Hoàn thành</option>
                                                <option value="Pending">Chờ xử lý</option>
                                                <option value="Shipped">Đang giao</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-0">
                                    <label for="note">Ghi chú (nếu có)</label>
                                    <textarea name="note" id="note" rows="3" class="form-control"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="nd-sticky-form-bar" data-testid="sticky-form-bar">
                        <a href="{{ route('sales.index') }}" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> Hủy bỏ
                        </a>
                        <div class="nd-sticky-form-bar__actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg"></i> Lưu đơn bán hàng
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('page_scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var btn = document.getElementById('getTotalAmount');
            if (btn) {
                btn.addEventListener('click', function () {
                    var totalEl = document.querySelector('input[name="total_amount"]');
                    var paidEl = document.getElementById('paid_amount');
                    var totalVal = totalEl ? Math.round(parseFloat(totalEl.value || '0')) : 0;
                    if (window.ndSetMoneyInputValue) {
                        window.ndSetMoneyInputValue(paidEl, totalVal);
                    }
                });
            }
        });
    </script>
@endpush
