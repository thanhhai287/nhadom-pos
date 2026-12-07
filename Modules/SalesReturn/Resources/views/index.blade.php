@extends('layouts.app')

@section('title', 'Trả hàng bán')

@section('third_party_stylesheets')
    <link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/dataTables.bootstrap4.min.css">
@endsection

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Trả hàng bán</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
                            @can('create_sale_returns')
                                <a href="{{ route('sale-returns.create') }}" class="btn btn-primary">
                                    <i class="bi bi-arrow-return-left"></i> Lập phiếu trả hàng theo hóa đơn
                                </a>
                            @endcan

                            <form action="{{ route('sale-returns.create') }}" method="GET" class="form-inline">
                                <input
                                    type="text"
                                    name="reference"
                                    class="form-control mr-2"
                                    placeholder="Nhập mã HĐ gốc (VD: SL-00001)"
                                >
                                <button type="submit" class="btn btn-outline-primary">
                                    <i class="bi bi-search"></i> Tìm hóa đơn trả hàng
                                </button>
                            </form>
                        </div>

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
