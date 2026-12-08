@extends('layouts.app')

@section('title', 'Đơn bán hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Đơn bán hàng</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="nd-filter-bar mb-3">
                            <form>
                                <div class="form-row align-items-end">
                                    <div class="col-lg-4">
                                        <div class="form-group mb-2 mb-lg-0">
                                            <label for="start_date">Từ ngày <span class="text-danger">*</span></label>
                                            <input type="date" class="form-control" name="start_date" id="start_date" value="{{ $start_date }}"/>
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group mb-2 mb-lg-0">
                                            <label for="end_date">Đến ngày <span class="text-danger">*</span></label>
                                            <input type="date" class="form-control" name="end_date" id="end_date" value="{{ $end_date }}"/>
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-search"></i> Tìm kiếm
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        @if(!($hasAnySales ?? true))
                            <x-empty-state
                                data-testid="empty-state-sales"
                                icon="bi bi-receipt"
                                title="Chưa có đơn bán hàng nào"
                                description="Mở màn hình thu ngân POS để quét mã vạch, thêm sản phẩm vào giỏ và thanh toán đơn hàng đầu tiên."
                            >
                                @can('create_pos_sales')
                                    <a href="{{ route('app.pos.index') }}" class="btn btn-primary mr-2">
                                        <i class="bi bi-shop mr-1" aria-hidden="true"></i> Mở màn hình bán hàng POS
                                    </a>
                                @endcan
                                @can('create_sales')
                                    <a href="{{ route('sales.create') }}" class="btn btn-outline-primary">
                                        <i class="bi bi-plus-lg mr-1" aria-hidden="true"></i> Tạo đơn bán thủ công
                                    </a>
                                @endcan
                            </x-empty-state>
                        @endif

                        <div class="table-responsive {{ !($hasAnySales ?? true) ? 'd-none' : '' }}">
                            {!! $dataTable->table() !!}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('page_scripts')
    {!! $dataTable->scripts() !!}
@endpush
