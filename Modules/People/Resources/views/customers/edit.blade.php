@extends('layouts.app')

@section('title', 'Cập nhật khách hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Khách hàng</a></li>
        <li class="breadcrumb-item active">Chỉnh sửa</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <form action="{{ route('customers.update', $customer) }}" method="POST">
            @csrf
            @method('patch')
            <div class="row">
                <div class="col-lg-12">
                    @include('utils.alerts')
                    <div class="form-group">
                        <button class="btn btn-primary">Cập nhật khách hàng <i class="bi bi-check"></i></button>
                    </div>
                </div>
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="customer_name">Tên khách hàng <span class="text-danger">*</span></label>
                                        <input id="customer_name" type="text" class="form-control" name="customer_name" required value="{{ old('customer_name', $customer->customer_name) }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="customer_phone">Số điện thoại <span class="text-danger">*</span></label>
                                        <input id="customer_phone" type="text" class="form-control" name="customer_phone" required value="{{ old('customer_phone', $customer->customer_phone) }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="customer_email">Email</label>
                                        <input id="customer_email" type="email" class="form-control" name="customer_email" placeholder="Không bắt buộc" value="{{ old('customer_email', $customer->customer_email) }}">
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="gender">Giới tính</label>
                                        @php($currentGender = old('gender', $customer->gender))
                                        <select id="gender" name="gender" class="form-control">
                                            <option value="">-- Chọn --</option>
                                            <option value="male" {{ $currentGender === 'male' ? 'selected' : '' }}>Nam</option>
                                            <option value="female" {{ $currentGender === 'female' ? 'selected' : '' }}>Nữ</option>
                                            <option value="other" {{ $currentGender === 'other' ? 'selected' : '' }}>Khác</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="birthday">Ngày sinh</label>
                                        <input id="birthday" type="date" class="form-control" name="birthday" value="{{ old('birthday', optional($customer->birthday)->format('Y-m-d')) }}">
                                    </div>
                                </div>
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="province_code">Tỉnh / Thành phố</label>
                                        @php($selectedProvince = old('province_code', $customer->province_code))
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
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="ward_code">Xã / Phường / Đặc khu</label>
                                        @php($selectedWard = old('ward_code', $customer->ward_code))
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
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="customer_group_id">Nhóm khách hàng (Giá sỉ / Ưu đãi)</label>
                                        @php($selectedGroup = (int) old('customer_group_id', $customer->customer_group_id))
                                        <select id="customer_group_id" name="customer_group_id" class="form-control">
                                            <option value="">-- Khách thường (Giá lẻ) --</option>
                                            @foreach($customerGroups ?? [] as $cg)
                                                <option value="{{ $cg->id }}" {{ $selectedGroup === (int) $cg->id ? 'selected' : '' }}>
                                                    {{ $cg->name }} ({{ $cg->code }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="address">Số nhà, tên đường</label>
                                        <input id="address" type="text" class="form-control" name="address" value="{{ old('address', $customer->address) }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="note">Ghi chú</label>
                                        <input id="note" type="text" class="form-control" name="note" value="{{ old('note', $customer->note) }}">
                                    </div>
                                </div>
                            </div>

                            @if((int) $customer->id !== 1)
                                <hr>
                                <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
                                    <h6 class="font-weight-bold mb-0">Công nợ hiện tại: <span class="{{ $customer->debt_amount > 0 ? 'text-danger' : 'text-success' }}">{{ format_currency($customer->debt_amount) }}</span></h6>
                                    @can('access_debts')
                                        <a href="{{ route('debts.customers.show', $customer->id) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-journal-check"></i> Xem chi tiết công nợ &amp; Thu nợ
                                        </a>
                                    @endcan
                                </div>

                                @can('manage_credit_limits')
                                    <div class="form-row">
                                        <div class="col-lg-3">
                                            <div class="form-group">
                                                <label for="credit_limit_amount">Hạn mức nợ tối đa (₫)</label>
                                                <input id="credit_limit_amount" type="number" min="0" step="1" class="form-control" name="credit_limit_amount" placeholder="Để trống = theo mặc định cửa hàng" value="{{ old('credit_limit_amount', $customer->credit_limit_amount !== null ? (int) round($customer->credit_limit_amount) : '') }}">
                                            </div>
                                        </div>
                                        <div class="col-lg-3">
                                            <div class="form-group">
                                                <label for="credit_limit_days">Số ngày nợ tối đa (ngày)</label>
                                                <input id="credit_limit_days" type="number" min="0" step="1" class="form-control" name="credit_limit_days" placeholder="Để trống = theo mặc định cửa hàng" value="{{ old('credit_limit_days', $customer->credit_limit_days) }}">
                                            </div>
                                        </div>
                                        <div class="col-lg-3">
                                            <div class="form-group">
                                                <label for="credit_limit_mode">Chế độ kiểm soát hạn mức</label>
                                                @php($selectedMode = old('credit_limit_mode', $customer->credit_limit_mode ?: 'block'))
                                                <select id="credit_limit_mode" name="credit_limit_mode" class="form-control">
                                                    <option value="block" {{ $selectedMode === 'block' ? 'selected' : '' }}>Chặn bán ghi nợ khi vượt hạn mức</option>
                                                    <option value="warn" {{ $selectedMode === 'warn' ? 'selected' : '' }}>Chỉ cảnh báo thu ngân</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-lg-3">
                                            <div class="form-group">
                                                <label for="next_reminder_at">Lịch nhắc nợ tiếp theo</label>
                                                <input id="next_reminder_at" type="datetime-local" class="form-control" name="next_reminder_at" value="{{ old('next_reminder_at', optional($customer->next_reminder_at)->format('Y-m-d\TH:i')) }}">
                                            </div>
                                        </div>
                                    </div>
                                @endcan
                            @endif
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
