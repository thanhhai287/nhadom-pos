@extends('layouts.app')

@section('title', 'Cập nhật nhà cung cấp')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('suppliers.index') }}">Nhà cung cấp</a></li>
        <li class="breadcrumb-item active">Chỉnh sửa</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <form action="{{ route('suppliers.update', $supplier) }}" method="POST">
            @csrf
            @method('patch')
            <div class="row">
                <div class="col-lg-12">
                    @include('utils.alerts')
                    <div class="form-group">
                        <button class="btn btn-primary">Cập nhật nhà cung cấp <i class="bi bi-check"></i></button>
                    </div>
                </div>
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="supplier_name">Tên nhà cung cấp <span class="text-danger">*</span></label>
                                        <input id="supplier_name" type="text" class="form-control" name="supplier_name" required value="{{ old('supplier_name', $supplier->supplier_name) }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="supplier_phone">Số điện thoại <span class="text-danger">*</span></label>
                                        <input id="supplier_phone" type="text" class="form-control" name="supplier_phone" required value="{{ old('supplier_phone', $supplier->supplier_phone) }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="supplier_email">Email</label>
                                        <input id="supplier_email" type="email" class="form-control" name="supplier_email" placeholder="Không bắt buộc" value="{{ old('supplier_email', $supplier->supplier_email) }}">
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="province_code">Tỉnh / Thành phố</label>
                                        @php($selectedProvince = old('province_code', $supplier->province_code))
                                        <select id="province_code" name="province_code" class="form-control">
                                            <option value="">-- Chọn Tỉnh / Thành phố --</option>
                                            @foreach($provinces as $province)
                                                <option value="{{ $province->code }}" {{ $selectedProvince === $province->code ? 'selected' : '' }}>
                                                    {{ $province->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="ward_code">Xã / Phường / Đặc khu</label>
                                        @php($selectedWard = old('ward_code', $supplier->ward_code))
                                        <select id="ward_code" name="ward_code" class="form-control">
                                            <option value="">-- Chọn Xã / Phường / Đặc khu --</option>
                                            @foreach($wards as $ward)
                                                <option value="{{ $ward->code }}" {{ $selectedWard === $ward->code ? 'selected' : '' }}>
                                                    {{ $ward->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="address">Số nhà, tên đường</label>
                                        <input id="address" type="text" class="form-control" name="address" value="{{ old('address', $supplier->address) }}">
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="note">Ghi chú</label>
                                        <input id="note" type="text" class="form-control" name="note" value="{{ old('note', $supplier->note) }}">
                                    </div>
                                </div>
                            </div>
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
