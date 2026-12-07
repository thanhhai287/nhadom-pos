@extends('layouts.app')

@section('title', 'Chi tiết nhà cung cấp')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('suppliers.index') }}">Nhà cung cấp</a></li>
        <li class="breadcrumb-item active">Chi tiết</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <tr>
                                    <th>Tên nhà cung cấp</th>
                                    <td>{{ $supplier->supplier_name }}</td>
                                </tr>
                                <tr>
                                    <th>Số điện thoại</th>
                                    <td>{{ $supplier->supplier_phone }}</td>
                                </tr>
                                <tr>
                                    <th>Email</th>
                                    <td>{{ $supplier->supplier_email ?: '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Tỉnh / Thành phố</th>
                                    <td>{{ $supplier->province?->name ?? $supplier->city ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Xã / Phường / Đặc khu</th>
                                    <td>{{ $supplier->ward?->name ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Số nhà, tên đường</th>
                                    <td>{{ $supplier->address ?: '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Ghi chú</th>
                                    <td>{{ $supplier->note ?: '—' }}</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
