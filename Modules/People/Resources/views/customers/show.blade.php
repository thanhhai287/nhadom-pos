@extends('layouts.app')

@section('title', 'Chi tiết khách hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Khách hàng</a></li>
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
                                    <th>Tên khách hàng</th>
                                    <td>{{ $customer->customer_name }}</td>
                                </tr>
                                <tr>
                                    <th>Số điện thoại</th>
                                    <td>{{ $customer->phone_normalized ?? $customer->customer_phone }}</td>
                                </tr>
                                <tr>
                                    <th>Email</th>
                                    <td>{{ $customer->customer_email ?: '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Tỉnh / Thành phố</th>
                                    <td>{{ $customer->province?->name ?? $customer->city ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Xã / Phường / Đặc khu</th>
                                    <td>{{ $customer->ward?->name ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Số nhà, tên đường</th>
                                    <td>{{ $customer->address ?: '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Ghi chú</th>
                                    <td>{{ $customer->note ?: '—' }}</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
