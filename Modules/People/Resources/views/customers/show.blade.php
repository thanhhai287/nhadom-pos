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
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="row">
            <div class="col-lg-6 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                        <strong>Thông tin khách hàng</strong>
                        @can('edit_customers')
                            <a href="{{ route('customers.edit', $customer->id) }}" class="btn btn-sm btn-light">
                                <i class="bi bi-pencil"></i> Sửa
                            </a>
                        @endcan
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered mb-0">
                                <tr>
                                    <th style="width: 38%;">Tên khách hàng</th>
                                    <td class="font-weight-bold">{{ $customer->customer_name }}</td>
                                </tr>
                                <tr>
                                    <th>Nhóm khách hàng</th>
                                    <td>
                                        @if($customer->group)
                                            <span class="badge badge-info">{{ $customer->group->name }}</span>
                                            @if($customer->group->default_discount_percent > 0)
                                                <span class="text-success small ml-1">(-{{ $customer->group->default_discount_percent }}% mặc định)</span>
                                            @endif
                                        @else
                                            <span class="text-muted">Chưa phân nhóm</span>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <th>Điểm tích lũy hiện tại</th>
                                    <td>
                                        <strong class="text-primary">{{ number_format((int) ($customer->points ?? 0), 0, ',', '.') }} điểm</strong>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Tổng chi tiêu thuần</th>
                                    <td><strong>{{ format_currency($netSpendVnd ?? 0) }}</strong></td>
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

            @if((int) $customer->id !== 1)
                <div class="col-lg-6 mb-3">
                    <div class="card h-100">
                        <div class="card-header bg-warning text-dark">
                            <strong>Điều chỉnh điểm tích lũy thủ công</strong>
                        </div>
                        <div class="card-body">
                            @can('adjust_loyalty_points')
                                <form action="{{ route('customers.loyalty.adjust', $customer->id) }}" method="POST">
                                    @csrf
                                    <div class="form-group">
                                        <label for="loyalty_points_input" class="font-weight-bold">
                                            Số điểm cộng / trừ <span class="text-danger">*</span>
                                        </label>
                                        <input
                                            type="number"
                                            step="1"
                                            id="loyalty_points_input"
                                            name="points"
                                            class="form-control"
                                            placeholder="Nhập số dương để cộng (VD: 20), số âm để trừ (VD: -10)"
                                            required
                                        >
                                        <small class="form-text text-muted">
                                            Số dư hiện tại: <strong>{{ number_format((int) ($customer->points ?? 0), 0, ',', '.') }} điểm</strong>. Không thể trừ vượt quá số điểm đang có.
                                        </small>
                                    </div>
                                    <div class="form-group">
                                        <label for="loyalty_note_input" class="font-weight-bold">
                                            Lý do điều chỉnh <span class="text-danger">*</span>
                                        </label>
                                        <textarea
                                            id="loyalty_note_input"
                                            name="note"
                                            rows="3"
                                            class="form-control"
                                            maxlength="500"
                                            placeholder="VD: Tặng điểm tri ân sinh nhật khách hàng..."
                                            required
                                        ></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-warning font-weight-bold">
                                        <i class="bi bi-stars"></i> Xác nhận điều chỉnh điểm
                                    </button>
                                </form>
                            @else
                                <p class="text-muted mb-0">
                                    Tài khoản của bạn không có quyền điều chỉnh điểm tích lũy thủ công.
                                </p>
                            @endcan
                        </div>
                    </div>
                </div>
            @endif
        </div>

        @if((int) $customer->id !== 1)
            <div class="row">
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-header">
                            <strong>Lịch sử biến động điểm tích lũy</strong>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Thời gian</th>
                                            <th>Loại giao dịch</th>
                                            <th class="text-right">Biến động</th>
                                            <th class="text-right">Trước GD</th>
                                            <th class="text-right">Sau GD</th>
                                            <th>Ghi chú</th>
                                            <th>Người thực hiện</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($loyaltyTransactions ?? [] as $tx)
                                            <tr>
                                                <td class="text-nowrap">{{ $tx->created_at?->format('d/m/Y H:i') }}</td>
                                                <td>{{ $tx->type_label }}</td>
                                                <td class="text-right font-weight-bold {{ $tx->points >= 0 ? 'text-success' : 'text-danger' }}">
                                                    {{ $tx->points >= 0 ? '+' . number_format($tx->points, 0, ',', '.') : number_format($tx->points, 0, ',', '.') }}
                                                </td>
                                                <td class="text-right">{{ number_format($tx->balance_before, 0, ',', '.') }}</td>
                                                <td class="text-right font-weight-bold">{{ number_format($tx->balance_after, 0, ',', '.') }}</td>
                                                <td>{{ $tx->note ?: '—' }}</td>
                                                <td>{{ $tx->user?->name ?? 'Hệ thống' }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="7" class="text-center text-muted py-4">Chưa có giao dịch điểm tích lũy nào.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
