@extends('layouts.app')

@section('title', 'Điều chỉnh kho')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Điều chỉnh kho</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <a href="{{ route('adjustments.create') }}" class="btn btn-primary">
                            <i class="bi bi-plus-lg"></i> Tạo phiếu điều chỉnh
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
