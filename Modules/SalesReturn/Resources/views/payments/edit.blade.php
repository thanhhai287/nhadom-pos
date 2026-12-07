@extends('layouts.app')

@section('title', 'Chỉnh sửa hoàn tiền trả hàng bán')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.index') }}">Trả hàng bán</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.show', $sale_return) }}">{{ $sale_return->reference }}</a></li>
        <li class="breadcrumb-item active">Sửa hoàn tiền</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <form id="payment-form" action="{{ route('sale-return-payments.update', $saleReturnPayment) }}" method="POST">
            @csrf
            @method('patch')
            <div class="row">
                <div class="col-lg-12">
                    @include('utils.alerts')
                    <div class="form-group">
                        <button class="btn btn-primary">Cập nhật hoàn tiền <i class="bi bi-check"></i></button>
                    </div>
                </div>
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="reference">Mã tham chiếu <span class="text-danger">*</span></label>
                                        <input id="reference" type="text" class="form-control" name="reference" required readonly value="{{ $saleReturnPayment->reference }}">
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="date">Ngày hoàn tiền <span class="text-danger">*</span></label>
                                        <input id="date" type="date" class="form-control" name="date" required value="{{ \Carbon\Carbon::parse($saleReturnPayment->getAttributes()['date'])->format('Y-m-d') }}">
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="due_amount">Số tiền còn phải hoàn</label>
                                        <input id="due_amount" type="text" class="form-control" name="due_amount" required value="{{ format_currency($sale_return->due_amount) }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="amount">Số tiền hoàn (₫) <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <input id="amount" type="text" data-money-input class="form-control" name="amount" required value="{{ old('amount', (int) round($saleReturnPayment->amount)) }}">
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
                                        <label for="payment_method">Phương thức hoàn tiền <span class="text-danger">*</span></label>
                                        <select class="form-control" name="payment_method" id="payment_method" required>
                                            <option {{ $saleReturnPayment->payment_method == 'Cash' ? 'selected' : '' }} value="Cash">Tiền mặt</option>
                                            <option {{ $saleReturnPayment->payment_method == 'Bank Transfer' ? 'selected' : '' }} value="Bank Transfer">Chuyển khoản</option>
                                            <option {{ $saleReturnPayment->payment_method == 'Credit Card' ? 'selected' : '' }} value="Credit Card">Thẻ tín dụng</option>
                                            <option {{ $saleReturnPayment->payment_method == 'Cheque' ? 'selected' : '' }} value="Cheque">Séc</option>
                                            <option {{ $saleReturnPayment->payment_method == 'Other' ? 'selected' : '' }} value="Other">Khác</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <label for="note">Ghi chú</label>
                                <textarea id="note" class="form-control" rows="3" name="note">{{ old('note') ?? $saleReturnPayment->note }}</textarea>
                            </div>

                            <input type="hidden" value="{{ $sale_return->id }}" name="sale_return_id">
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
                        window.ndSetMoneyInputValue(el, {{ (int) round($sale_return->due_amount) }});
                    }
                });
            }
        });
    </script>
@endpush
