@extends('layouts.app')

@section('title', 'Chỉnh sửa phiếu nhập hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchases.index') }}">Nhập hàng</a></li>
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
                <form id="purchase-form" action="{{ route('purchases.update', $purchase) }}" method="POST">
                    @csrf
                    @method('patch')
                    @include('utils.alerts')

                    <div class="card mb-3">
                        <div class="card-header">
                            <i class="bi bi-pencil-square text-primary mr-1"></i> Cập nhật phiếu nhập {{ $purchase->reference }}
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="supplier_id">Nhà cung cấp <span class="text-danger">*</span></label>
                                        <select class="form-control" name="supplier_id" id="supplier_id" required>
                                            @foreach(\Modules\People\Entities\Supplier::all() as $supplier)
                                                <option {{ $purchase->supplier_id == $supplier->id ? 'selected' : '' }} value="{{ $supplier->id }}">{{ $supplier->supplier_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="date">Ngày nhập <span class="text-danger">*</span></label>
                                        <input id="date" type="date" class="form-control" name="date" required value="{{ \Carbon\Carbon::parse($purchase->date)->format('Y-m-d') }}">
                                    </div>
                                </div>
                            </div>

                            <livewire:product-cart :cartInstance="'purchase'" :data="$purchase"/>

                            <div class="form-row mt-2">
                                <div class="col-lg-4">
                                    <div class="form-group mb-lg-0">
                                        <label for="status">Trạng thái phiếu <span class="text-danger">*</span></label>
                                        <select class="form-control" name="status" id="status" required>
                                            <option {{ $purchase->status == 'Pending' ? 'selected' : '' }} value="Pending">Chờ xử lý</option>
                                            <option {{ $purchase->status == 'Ordered' ? 'selected' : '' }} value="Ordered">Đã đặt hàng</option>
                                            <option {{ $purchase->status == 'Completed' ? 'selected' : '' }} value="Completed">Hoàn thành</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-lg-0">
                                        <label>Phương thức thanh toán</label>
                                        <input type="hidden" name="payment_method" value="{{ $purchase->payment_method }}">
                                        <input type="text" class="form-control" value="{{ format_payment_method_vi($purchase->payment_method) }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label for="paid_amount">Số tiền đã trả (₫)</label>
                                        <input id="paid_amount" type="text" data-money-input class="form-control" name="paid_amount" required value="{{ (int) round($purchase->paid_amount) }}" readonly>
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
                            data-target="#purchase-edit-advanced"
                            aria-expanded="{{ !empty($purchase->note) ? 'true' : 'false' }}"
                            aria-controls="purchase-edit-advanced"
                        >
                            <span><i class="bi bi-sliders text-primary mr-2"></i> Nâng cao (Mã phiếu &amp; Ghi chú)</span>
                            <i class="bi bi-chevron-down nd-advanced-toggle__chevron"></i>
                        </button>
                        <div id="purchase-edit-advanced" class="collapse {{ !empty($purchase->note) ? 'show' : '' }}">
                            <div class="p-3">
                                <div class="form-group">
                                    <label for="reference">Mã phiếu nhập <span class="text-danger">*</span></label>
                                    <input id="reference" type="text" class="form-control" name="reference" required value="{{ $purchase->reference }}" readonly>
                                </div>
                                <div class="form-group mb-0">
                                    <label for="note">Ghi chú (nếu có)</label>
                                    <textarea name="note" id="note" rows="3" class="form-control">{{ $purchase->note }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="nd-sticky-form-bar" data-testid="sticky-form-bar">
                        <a href="{{ route('purchases.index') }}" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> Quay lại
                        </a>
                        <div class="nd-sticky-form-bar__actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg"></i> Cập nhật phiếu nhập
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
