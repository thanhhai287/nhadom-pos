@extends('layouts.app')

@section('title', 'Danh sách nhà cung cấp')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Nhà cung cấp</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        @can('create_suppliers')
                            <a href="{{ route('suppliers.create') }}" class="btn btn-primary">
                                Thêm nhà cung cấp <i class="bi bi-plus"></i>
                            </a>
                            <hr>
                        @endcan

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
