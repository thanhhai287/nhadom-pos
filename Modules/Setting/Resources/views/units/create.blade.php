@extends('layouts.app')

@section('title', 'Thêm đơn vị tính')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('units.index') }}">Đơn vị tính</a></li>
        <li class="breadcrumb-item active">Thêm mới</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <form action="{{ route('units.store') }}" method="POST">
            @csrf
            <div class="row">
                <div class="col-lg-12">
                    @include('utils.alerts')
                    <div class="card">
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="name">Tên đơn vị tính <span class="text-danger">*</span></label>
                                        <input id="name" type="text" class="form-control" name="name" required placeholder="VD: Thùng, Hộp, Cái...">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="short_name">Ký hiệu viết tắt <span class="text-danger">*</span></label>
                                        <input id="short_name" type="text" class="form-control" name="short_name" required placeholder="VD: thùng, hộp, cái">
                                    </div>
                                </div>
                                <div class="col-lg-2">
                                    <div class="form-group">
                                        <label for="operator">Phép tính</label>
                                        <input id="operator" type="text" class="form-control" name="operator" placeholder="VD: * hoặc /">
                                    </div>
                                </div>
                                <div class="col-lg-2">
                                    <div class="form-group">
                                        <label for="operation_value">Hệ số quy đổi</label>
                                        <input id="operation_value" type="text" class="form-control" name="operation_value" placeholder="Nhập số">
                                    </div>
                                </div>
                                <div class="col-lg-12 d-flex justify-content-end">
                                    <button class="btn btn-primary">Lưu đơn vị tính <i class="bi bi-check"></i></button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection
