@extends('layouts.app')

@section('title', 'Quản lý ca bán hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Ca bán hàng</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @include('utils.alerts')

        @if(!$currentOpenShift)
            <div class="card mb-3 border-success">
                <div class="card-header bg-success text-white">
                    <strong>Mở ca bán hàng mới</strong>
                </div>
                <div class="card-body">
                    <form action="{{ route('cash-shifts.store') }}" method="POST" class="form-row align-items-end">
                        @csrf
                        <div class="col-md-4 form-group mb-2">
                            <label for="opening_cash">Tiền mặt đầu ca (₫) <span class="text-danger">*</span></label>
                            <input
                                type="number"
                                min="0"
                                step="1000"
                                class="form-control"
                                id="opening_cash"
                                name="opening_cash"
                                value="{{ old('opening_cash', 0) }}"
                                required
                            >
                        </div>
                        <div class="col-md-5 form-group mb-2">
                            <label for="note">Ghi chú mở ca</label>
                            <input
                                type="text"
                                class="form-control"
                                id="note"
                                name="note"
                                placeholder="VD: Ca sáng bàn giao đủ tiền lẻ..."
                                value="{{ old('note') }}"
                            >
                        </div>
                        <div class="col-md-3 form-group mb-2">
                            <button type="submit" class="btn btn-success btn-block">
                                <i class="bi bi-play-circle"></i> Mở ca làm việc
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @else
            <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap">
                <div>
                    <strong>Bạn đang trong Ca #{{ $currentOpenShift->id }}</strong>
                    (mở lúc {{ $currentOpenShift->opened_at->format('d/m/Y H:i') }}, tiền đầu ca {{ format_currency($currentOpenShift->opening_cash) }}).
                </div>
                <a href="{{ route('cash-shifts.show', $currentOpenShift->id) }}" class="btn btn-sm btn-primary">
                    Xem chi tiết &amp; Kết ca
                </a>
            </div>
        @endif

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <strong>Danh sách ca bán hàng</strong>
                <form method="GET" action="{{ route('cash-shifts.index') }}" class="form-inline">
                    @if($canViewAll)
                        <select name="user_id" class="form-control form-control-sm mr-2">
                            <option value="">-- Tất cả thu ngân --</option>
                            @foreach($cashiers as $cashier)
                                <option value="{{ $cashier->id }}" {{ (string) request('user_id') === (string) $cashier->id ? 'selected' : '' }}>
                                    {{ $cashier->name }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                    <select name="status" class="form-control form-control-sm mr-2">
                        <option value="">-- Mọi trạng thái --</option>
                        <option value="open" {{ request('status') === 'open' ? 'selected' : '' }}>Đang mở</option>
                        <option value="closed" {{ request('status') === 'closed' ? 'selected' : '' }}>Đã kết ca</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-primary">Lọc</button>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Mã ca</th>
                                <th>Thu ngân</th>
                                <th>Giờ mở ca</th>
                                <th>Giờ kết ca</th>
                                <th class="text-right">Tiền đầu ca</th>
                                <th class="text-right">Tiền dự kiến</th>
                                <th class="text-right">Tiền đếm thực tế</th>
                                <th class="text-right">Chênh lệch</th>
                                <th class="text-center">Trạng thái</th>
                                <th class="text-center">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($shifts as $shift)
                                <tr>
                                    <td><strong>#{{ $shift->id }}</strong></td>
                                    <td>{{ $shift->user?->name ?? 'N/A' }}</td>
                                    <td>{{ $shift->opened_at?->format('d/m/Y H:i') }}</td>
                                    <td>{{ $shift->closed_at ? $shift->closed_at->format('d/m/Y H:i') : '—' }}</td>
                                    <td class="text-right">{{ format_currency($shift->opening_cash) }}</td>
                                    <td class="text-right">{{ $shift->expected_cash !== null ? format_currency($shift->expected_cash) : '—' }}</td>
                                    <td class="text-right">{{ $shift->counted_cash !== null ? format_currency($shift->counted_cash) : '—' }}</td>
                                    <td class="text-right">
                                        @if($shift->difference !== null)
                                            <span class="{{ $shift->difference < 0 ? 'text-danger font-weight-bold' : ($shift->difference > 0 ? 'text-primary font-weight-bold' : 'text-success') }}">
                                                {{ $shift->difference > 0 ? '+' : '' }}{{ format_currency($shift->difference) }}
                                            </span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($shift->status === 'open')
                                            <span class="badge badge-success">Đang mở</span>
                                        @else
                                            <span class="badge badge-secondary">Đã đóng</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('cash-shifts.show', $shift->id) }}" class="btn btn-sm btn-outline-info">
                                            Chi tiết
                                        </a>
                                        <a href="{{ route('cash-shifts.print', ['shift' => $shift->id, 'size' => 'k80']) }}" target="_blank" class="btn btn-sm btn-outline-secondary">
                                            In K80
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center py-4 text-muted">Chưa có ca bán hàng nào.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($shifts->hasPages())
                <div class="card-footer">
                    {{ $shifts->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
