@extends('layouts.app')

@section('title', 'Thêm khách hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Khách hàng</a></li>
        <li class="breadcrumb-item active">Thêm mới</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <form action="{{ route('customers.store') }}" method="POST">
            @csrf
            <div class="row">
                <div class="col-lg-12">
                    @include('utils.alerts')
                    <div class="form-group">
                        <button class="btn btn-primary">Lưu khách hàng <i class="bi bi-check"></i></button>
                    </div>
                </div>
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="customer_name">Tên khách hàng <span class="text-danger">*</span></label>
                                        <input id="customer_name" type="text" class="form-control" name="customer_name" required value="{{ old('customer_name') }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="customer_phone">Số điện thoại <span class="text-danger">*</span></label>
                                        <input id="customer_phone" type="text" class="form-control" name="customer_phone" required placeholder="VD: 0912345678" value="{{ old('customer_phone') }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="customer_email">Email</label>
                                        <input id="customer_email" type="email" class="form-control" name="customer_email" placeholder="Không bắt buộc" value="{{ old('customer_email') }}">
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="gender">Giới tính</label>
                                        <select id="gender" name="gender" class="form-control">
                                            <option value="">-- Chọn --</option>
                                            <option value="male" {{ old('gender') === 'male' ? 'selected' : '' }}>Nam</option>
                                            <option value="female" {{ old('gender') === 'female' ? 'selected' : '' }}>Nữ</option>
                                            <option value="other" {{ old('gender') === 'other' ? 'selected' : '' }}>Khác</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="birthday">Ngày sinh</label>
                                        <input id="birthday" type="date" class="form-control" name="birthday" value="{{ old('birthday') }}">
                                    </div>
                                </div>
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="province_code">Tỉnh / Thành phố</label>
                                        <select id="province_code" name="province_code" class="form-control">
                                            <option value="">-- Chọn Tỉnh / Thành phố --</option>
                                            @foreach($provinces as $province)
                                                <option value="{{ $province->code }}" {{ old('province_code') === $province->code ? 'selected' : '' }}>
                                                    {{ $province->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="ward_code">Xã / Phường / Đặc khu</label>
                                        <select id="ward_code" name="ward_code" class="form-control">
                                            <option value="">-- Chọn Xã / Phường / Đặc khu --</option>
                                            @foreach($wards as $ward)
                                                <option value="{{ $ward->code }}" {{ old('ward_code') === $ward->code ? 'selected' : '' }}>
                                                    {{ $ward->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="customer_group_id">Nhóm khách hàng (Giá sỉ / Ưu đãi)</label>
                                        <select id="customer_group_id" name="customer_group_id" class="form-control">
                                            <option value="">-- Khách thường (Giá lẻ) --</option>
                                            @foreach($customerGroups ?? [] as $cg)
                                                <option value="{{ $cg->id }}" {{ (int) old('customer_group_id') === (int) $cg->id ? 'selected' : '' }}>
                                                    {{ $cg->name }} ({{ $cg->code }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="address">Số nhà, tên đường</label>
                                        <input id="address" type="text" class="form-control" name="address" placeholder="VD: 123 Nguyễn Huệ" value="{{ old('address') }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="note">Ghi chú</label>
                                        <input id="note" type="text" class="form-control" name="note" value="{{ old('note') }}">
                                    </div>
                                </div>
                            </div>

                            @can('manage_credit_limits')
                                <hr>
                                <h6 class="font-weight-bold mb-3">Hạn mức công nợ &amp; Lịch nhắc nợ</h6>
                                <div class="form-row">
                                    <div class="col-lg-3">
                                        <div class="form-group">
                                            <label for="credit_limit_amount">Hạn mức nợ tối đa (₫)</label>
                                            <input id="credit_limit_amount" type="number" min="0" step="1" class="form-control" name="credit_limit_amount" placeholder="Để trống = theo mặc định cửa hàng" value="{{ old('credit_limit_amount') }}">
                                        </div>
                                    </div>
                                    <div class="col-lg-3">
                                        <div class="form-group">
                                            <label for="credit_limit_days">Số ngày nợ tối đa (ngày)</label>
                                            <input id="credit_limit_days" type="number" min="0" step="1" class="form-control" name="credit_limit_days" placeholder="Để trống = theo mặc định cửa hàng" value="{{ old('credit_limit_days') }}">
                                        </div>
                                    </div>
                                    <div class="col-lg-3">
                                        <div class="form-group">
                                            <label for="credit_limit_mode">Chế độ kiểm soát hạn mức</label>
                                            <select id="credit_limit_mode" name="credit_limit_mode" class="form-control">
                                                <option value="block" {{ old('credit_limit_mode', 'block') === 'block' ? 'selected' : '' }}>Chặn bán ghi nợ khi vượt hạn mức</option>
                                                <option value="warn" {{ old('credit_limit_mode') === 'warn' ? 'selected' : '' }}>Chỉ cảnh báo thu ngân</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-lg-3">
                                        <div class="form-group">
                                            <label for="next_reminder_at">Lịch nhắc nợ tiếp theo</label>
                                            <input id="next_reminder_at" type="datetime-local" class="form-control" name="next_reminder_at" value="{{ old('next_reminder_at') }}">
                                        </div>
                                    </div>
                                </div>
                            @endcan
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('page_scripts')
    @include('people::includes.vn-address-script')
@endpush
