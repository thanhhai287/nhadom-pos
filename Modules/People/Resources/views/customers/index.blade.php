@extends('layouts.app')

@section('title', 'Danh sách khách hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Khách hàng</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 8px;">
                            @can('create_customers')
                                <a href="{{ route('customers.create') }}" class="btn btn-primary">
                                    <i class="bi bi-plus-lg"></i> Thêm khách hàng
                                </a>
                                <a href="{{ route('customers.import.index') }}" class="btn btn-outline-primary">
                                    <i class="bi bi-file-earmark-arrow-up"></i> Nhập Excel
                                </a>
                            @endcan
                            <a href="{{ route('customers.export', request()->only(['province_code', 'ward_code', 'customer_group_id', 'q'])) }}" class="btn btn-outline-success">
                                <i class="bi bi-file-earmark-excel"></i> Xuất Excel
                            </a>
                        </div>

                        <form action="{{ route('customers.index') }}" method="GET" class="form-row align-items-end mb-3">
                            <div class="col-md-4 mb-2 mb-md-0">
                                <label for="cust-filter-prov" class="small font-weight-bold">Tỉnh / Thành phố</label>
                                <select name="province_code" id="cust-filter-prov" class="form-control">
                                    <option value="">-- Tất cả Tỉnh/Thành --</option>
                                    @foreach($provinces ?? [] as $prov)
                                        <option value="{{ $prov->code }}" {{ (string) request('province_code') === (string) $prov->code ? 'selected' : '' }}>
                                            {{ $prov->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-2 mb-md-0">
                                <label for="cust-filter-q" class="small font-weight-bold">Từ khóa (Tên / SĐT / Email)</label>
                                <input type="text" name="q" id="cust-filter-q" value="{{ request('q') }}" class="form-control" placeholder="Nhập tên hoặc số điện thoại...">
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-outline-primary mr-1">
                                    <i class="bi bi-funnel"></i> Lọc
                                </button>
                                <a href="{{ route('customers.index') }}" class="btn btn-outline-secondary">Đặt lại</a>
                            </div>
                        </form>

                        <hr>

                        @if(!($hasNamedCustomers ?? true))
                            <div class="mb-3">
                                <x-empty-state
                                    data-testid="empty-state-customers"
                                    icon="bi bi-people"
                                    title="Chưa có khách hàng thân thiết nào"
                                    description="Thêm thông tin khách hàng để tích điểm thưởng, áp dụng ưu đãi theo nhóm khách và theo dõi công nợ rõ ràng."
                                >
                                    @can('create_customers')
                                        <a href="{{ route('customers.create') }}" class="btn btn-primary mr-2">
                                            <i class="bi bi-person-plus mr-1" aria-hidden="true"></i> Thêm khách hàng đầu tiên
                                        </a>
                                        <a href="{{ route('customers.import.index') }}" class="btn btn-outline-primary">
                                            <i class="bi bi-file-earmark-arrow-up mr-1" aria-hidden="true"></i> Nhập từ Excel
                                        </a>
                                    @endcan
                                </x-empty-state>
                            </div>
                        @endif

                        <div class="table-responsive">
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
