@extends('layouts.app')

@section('title', 'Quản lý chi phí')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Chi phí</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="alert alert-info mb-3" data-testid="expenses-retired-notice">
                            <i class="bi bi-info-circle"></i>
                            Danh sách chi phí cũ chỉ để tra cứu. Các khoản chi mới vui lòng lập <strong>Phiếu chi</strong> trên Sổ quỹ
                            để số dư quỹ và báo cáo luôn khớp.
                            @can('access_cashbook')
                                <a href="{{ route('cashbook.index') }}" class="alert-link ml-1">Mở Sổ quỹ</a>
                            @endcan
                        </div>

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
