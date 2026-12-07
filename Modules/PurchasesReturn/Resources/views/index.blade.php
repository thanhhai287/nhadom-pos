@extends('layouts.app')

@section('title', 'Trả hàng nhập')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Trả hàng nhập</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <a href="{{ route('purchase-returns.create') }}" class="btn btn-primary">
                            <i class="bi bi-plus-lg"></i> Tạo phiếu trả hàng nhập
                        </a>

                        <hr>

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
