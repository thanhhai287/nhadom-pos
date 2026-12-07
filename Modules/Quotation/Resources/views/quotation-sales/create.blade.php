@extends('layouts.app')

@section('title', 'Tạo đơn bán hàng từ báo giá')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('quotations.index') }}">Báo giá</a></li>
        <li class="breadcrumb-item active">Tạo đơn bán</li>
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
                <div class="card">
                    <div class="card-body">
                        @include('utils.alerts')
                        <form id="sale-form" action="{{ route('sales.store') }}" method="POST">
                            @csrf
                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="reference">Mã đơn hàng <span class="text-danger">*</span></label>
                                        <input id="reference" type="text" class="form-control" name="reference" required readonly value="SL">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="customer_id">Khách hàng <span class="text-danger">*</span></label>
                                        <select class="form-control" name="customer_id" id="customer_id" required>
                                            @foreach(\Modules\People\Entities\Customer::all() as $customer)
                                                <option {{ $sale->customer_id == $customer->id ? 'selected' : '' }} value="{{ $customer->id }}">{{ $customer->customer_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="date">Ngày bán <span class="text-danger">*</span></label>
                                        <input id="date" type="date" class="form-control" name="date" required value="{{ now()->format('Y-m-d') }}">
                                    </div>
                                </div>
                            </div>

                            <livewire:product-cart :cartInstance="'sale'" :data="$sale"/>

                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="status">Trạng thái <span class="text-danger">*</span></label>
                                        <select class="form-control" name="status" id="status" required>
                                            <option value="Completed" selected>Hoàn thành</option>
                                            <option value="Pending">Chờ xử lý</option>
                                            <option value="Shipped">Đang giao</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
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
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="paid_amount">Số tiền khách trả (₫) <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <input id="paid_amount" type="text" data-money-input class="form-control" name="paid_amount" required value="0">
                                            <div class="input-group-append">
                                                <button id="getTotalAmount" class="btn btn-primary" type="button">
                                                    <i class="bi bi-check-square"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="note">Ghi chú (nếu có)</label>
                                <textarea name="note" id="note" rows="3" class="form-control"></textarea>
                            </div>

                            <input type="hidden" name="quotation_id" value="{{ $quotation_id }}">

                            <div class="mt-3">
                                <button type="submit" class="btn btn-primary">
                                    Tạo đơn bán hàng <i class="bi bi-check"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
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
