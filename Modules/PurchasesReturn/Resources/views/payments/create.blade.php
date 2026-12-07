@extends('layouts.app')

@section('title', 'Ghi nhận thanh toán trả hàng nhập')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.index') }}">Trả hàng nhập</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.show', $purchase_return) }}">{{ $purchase_return->reference }}</a></li>
        <li class="breadcrumb-item active">Thêm thanh toán</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <form id="payment-form" action="{{ route('purchase-return-payments.store') }}" method="POST">
            @csrf
            <div class="row">
                <div class="col-lg-12">
                    @include('utils.alerts')
                    <div class="form-group">
                        <button class="btn btn-primary">Lưu thanh toán <i class="bi bi-check"></i></button>
                    </div>
                </div>
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="reference">Mã tham chiếu <span class="text-danger">*</span></label>
                                        <input id="reference" type="text" class="form-control" name="reference" required readonly value="INV/{{ $purchase_return->reference }}">
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="date">Ngày thanh toán <span class="text-danger">*</span></label>
                                        <input id="date" type="date" class="form-control" name="date" required value="{{ now()->format('Y-m-d') }}">
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="due_amount">Số tiền còn lại</label>
                                        <input id="due_amount" type="text" class="form-control" name="due_amount" required value="{{ format_currency($purchase_return->due_amount) }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="amount">Số tiền nhận (₫) <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <input id="amount" type="text" data-money-input class="form-control" name="amount" required value="{{ old('amount') }}">
                                            <div class="input-group-append">
                                                <button id="getTotalAmount" class="btn btn-primary" type="button">
                                                    <i class="bi bi-check-square"></i>
                                                </button>
                                            </div>
                                        </div>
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
                            </div>

                            <div class="form-group mb-0">
                                <label for="note">Ghi chú</label>
                                <textarea id="note" class="form-control" rows="3" name="note">{{ old('note') }}</textarea>
                            </div>

                            <input type="hidden" value="{{ $purchase_return->id }}" name="purchase_return_id">
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('page_scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var btn = document.getElementById('getTotalAmount');
            if (btn) {
                btn.addEventListener('click', function () {
                    var el = document.getElementById('amount');
                    if (window.ndSetMoneyInputValue) {
                        window.ndSetMoneyInputValue(el, {{ (int) round($purchase_return->due_amount) }});
                    }
                });
            }
        });
    </script>
@endpush
