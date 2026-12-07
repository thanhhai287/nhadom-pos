@extends('layouts.app')

@section('title', 'Mã giảm giá (Voucher)')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Mã giảm giá (Voucher)</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
            <h4 class="mb-2 mb-md-0 font-weight-bold">🏷️ Quản lý Mã giảm giá (Voucher)</h4>
            <div class="d-flex flex-wrap">
                <a href="{{ route('vouchers.export', request()->only(['q', 'status', 'discount_type', 'prefix'])) }}" class="btn btn-outline-success mr-2 mb-1">
                    <i class="bi bi-file-earmark-excel"></i> Xuất Excel (.xlsx)
                </a>
                @can('manage_vouchers')
                    <button type="button" class="btn btn-outline-primary mr-2 mb-1" data-toggle="modal" data-target="#bulkVoucherModal">
                        <i class="bi bi-layers"></i> Sinh mã hàng loạt
                    </button>
                    <button type="button" class="btn btn-primary mb-1" data-toggle="modal" data-target="#createVoucherModal">
                        <i class="bi bi-plus-circle"></i> Tạo mã voucher lẻ
                    </button>
                @endcan
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('vouchers.index') }}" class="form-row align-items-end">
                    <div class="col-md-4 mb-2">
                        <label class="small font-weight-bold mb-1">Tìm theo mã hoặc tên</label>
                        <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="VD: TET2026...">
                    </div>
                    <div class="col-md-3 mb-2">
                        <label class="small font-weight-bold mb-1">Tiền tố đợt phát hành</label>
                        <input type="text" name="prefix" value="{{ request('prefix') }}" class="form-control text-uppercase" placeholder="VD: VIP-">
                    </div>
                    <div class="col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Hình thức giảm</label>
                        <select name="discount_type" class="form-control">
                            <option value="">-- Tất cả --</option>
                            <option value="amount" {{ request('discount_type') === 'amount' ? 'selected' : '' }}>Số tiền (₫)</option>
                            <option value="percent" {{ request('discount_type') === 'percent' ? 'selected' : '' }}>Theo %</option>
                        </select>
                    </div>
                    <div class="col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Trạng thái</label>
                        <select name="status" class="form-control">
                            <option value="">-- Tất cả --</option>
                            <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Đang kích hoạt</option>
                            <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Tạm ngưng</option>
                            <option value="expired" {{ request('status') === 'expired' ? 'selected' : '' }}>Đã hết hạn</option>
                            <option value="exhausted" {{ request('status') === 'exhausted' ? 'selected' : '' }}>Hết lượt dùng</option>
                        </select>
                    </div>
                    <div class="col-md-1 mb-2">
                        <button type="submit" class="btn btn-outline-primary btn-block">
                            <i class="bi bi-search"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Danh sách mã giảm giá</strong>
                <span class="badge badge-info">{{ $vouchers->total() }} mã</span>
            </div>
            <div class="card-body p-0">
                @if($vouchers->isEmpty())
                    <div class="p-3">
                        <x-empty-state
                            data-testid="empty-state-vouchers"
                            icon="bi bi-ticket-perforated"
                            title="Chưa có mã giảm giá nào"
                            description="Phát hành mã giảm giá lẻ hoặc sinh hàng loạt mã voucher để tri ân và thu hút khách hàng mua sắm tại cửa hàng."
                        >
                            @can('manage_vouchers')
                                <button type="button" class="btn btn-primary mr-2" data-toggle="modal" data-target="#createVoucherModal">
                                    <i class="bi bi-plus-circle mr-1" aria-hidden="true"></i> Tạo mã voucher đầu tiên
                                </button>
                                <button type="button" class="btn btn-outline-primary" data-toggle="modal" data-target="#bulkVoucherModal">
                                    <i class="bi bi-layers mr-1" aria-hidden="true"></i> Sinh mã hàng loạt
                                </button>
                            @endcan
                        </x-empty-state>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mã Voucher</th>
                                    <th>Tên chương trình</th>
                                    <th class="text-right">Mức giảm</th>
                                    <th class="text-right">Đơn tối thiểu</th>
                                    <th class="text-right">Lượt dùng</th>
                                    <th>Thời hạn</th>
                                    <th class="text-center">Cộng dồn</th>
                                    <th class="text-center">Trạng thái</th>
                                    @can('manage_vouchers')
                                        <th class="text-center">Thao tác</th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($vouchers as $voucher)
                                    @php
                                        $isExpired = $voucher->ends_at !== null && $voucher->ends_at->isPast();
                                        $isExhausted = $voucher->usage_limit_total !== null && (int) $voucher->used_count >= (int) $voucher->usage_limit_total;
                                    @endphp
                                    <tr>
                                        <td class="font-weight-bold">
                                            <code>{{ $voucher->code }}</code>
                                        </td>
                                        <td>{{ $voucher->name }}</td>
                                        <td class="text-right font-weight-bold text-primary">
                                            @if($voucher->discount_type === 'percent')
                                                {{ (int) $voucher->discount_value }}%
                                                @if($voucher->max_discount_amount !== null)
                                                    <div class="small text-muted font-weight-normal">Tối đa {{ format_currency($voucher->max_discount_amount) }}</div>
                                                @endif
                                            @else
                                                {{ format_currency($voucher->discount_value) }}
                                            @endif
                                        </td>
                                        <td class="text-right">{{ format_currency($voucher->min_order_amount) }}</td>
                                        <td class="text-right">
                                            <strong>{{ number_format($voucher->used_count, 0, ',', '.') }}</strong>
                                            / {{ $voucher->usage_limit_total !== null ? number_format($voucher->usage_limit_total, 0, ',', '.') : '∞' }}
                                            @if($voucher->usage_limit_per_customer !== null)
                                                <div class="small text-muted">Tối đa {{ $voucher->usage_limit_per_customer }} lượt/khách</div>
                                            @endif
                                        </td>
                                        <td class="small">
                                            {{ $voucher->starts_at ? $voucher->starts_at->format('d/m/Y H:i') : 'Ngay lập tức' }}
                                            &rarr;
                                            {{ $voucher->ends_at ? $voucher->ends_at->format('d/m/Y H:i') : 'Không giới hạn' }}
                                        </td>
                                        <td class="text-center">
                                            <span class="badge {{ $voucher->is_stackable ? 'badge-info' : 'badge-secondary' }}">
                                                {{ $voucher->is_stackable ? 'Có' : 'Không' }}
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            @if(!$voucher->is_active)
                                                <span class="badge badge-secondary">Tạm ngưng</span>
                                            @elseif($isExpired)
                                                <span class="badge badge-danger">Hết hạn</span>
                                            @elseif($isExhausted)
                                                <span class="badge badge-warning">Hết lượt</span>
                                            @else
                                                <span class="badge badge-success">Hoạt động</span>
                                            @endif
                                        </td>
                                        @can('manage_vouchers')
                                            <td class="text-center text-nowrap">
                                                <button type="button" class="btn btn-sm btn-outline-primary mr-1" data-toggle="modal" data-target="#editVoucherModal-{{ $voucher->id }}" title="Chỉnh sửa">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form action="{{ route('vouchers.toggle', $voucher->id) }}" method="POST" class="d-inline mr-1">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Bật / Tạm ngưng">
                                                        <i class="bi {{ $voucher->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                                    </button>
                                                </form>
                                                <form action="{{ route('vouchers.destroy', $voucher->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Xóa mã voucher {{ $voucher->code }}?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Xóa">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            @if($vouchers->hasPages())
                <div class="card-footer">
                    {{ $vouchers->links() }}
                </div>
            @endif
        </div>
    </div>

    @can('manage_vouchers')
        {{-- Modal Tạo Mã Voucher Lẻ --}}
        <div class="modal fade" id="createVoucherModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <form action="{{ route('vouchers.store') }}" method="POST" class="modal-content">
                    @csrf
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title">Tạo mã giảm giá (Voucher) mới</h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Mã Voucher <span class="text-danger">*</span></label>
                                    <input type="text" name="code" class="form-control text-uppercase" placeholder="VD: TET2026" required>
                                    <small class="form-text text-muted">Tự động chuẩn hóa IN HOA.</small>
                                </div>
                            </div>
                            <div class="col-md-8">
                                <div class="form-group">
                                    <label class="font-weight-bold">Tên chương trình <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control" placeholder="VD: Lì xì đầu xuân giảm 50.000₫" required>
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Loại giảm giá <span class="text-danger">*</span></label>
                                    <select name="discount_type" class="form-control">
                                        <option value="amount">Giảm số tiền cố định (₫)</option>
                                        <option value="percent">Giảm theo phần trăm (%)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Giá trị giảm <span class="text-danger">*</span></label>
                                    <input type="number" min="1" name="discount_value" class="form-control" value="50000" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Giảm tối đa (₫ - khi giảm %)</label>
                                    <input type="number" min="1" name="max_discount_amount" class="form-control" placeholder="Không giới hạn">
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Đơn hàng tối thiểu (₫)</label>
                                    <input type="number" min="0" name="min_order_amount" class="form-control" value="0">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Tổng lượt dùng tối đa</label>
                                    <input type="number" min="1" name="usage_limit_total" class="form-control" placeholder="Để trống = ∞">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Lượt dùng tối đa / 1 khách</label>
                                    <input type="number" min="1" name="usage_limit_per_customer" class="form-control" placeholder="Để trống = ∞">
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="font-weight-bold">Bắt đầu từ</label>
                                    <input type="datetime-local" name="starts_at" class="form-control">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="font-weight-bold">Kết thúc lúc</label>
                                    <input type="datetime-local" name="ends_at" class="form-control">
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-6">
                                <input type="hidden" name="is_stackable" value="0">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="create_v_stackable" name="is_stackable" value="1" checked>
                                    <label class="custom-control-label" for="create_v_stackable">Cộng dồn cùng chương trình khuyến mãi</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <input type="hidden" name="is_active" value="0">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="create_v_active" name="is_active" value="1" checked>
                                    <label class="custom-control-label font-weight-bold" for="create_v_active">Kích hoạt ngay</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary font-weight-bold">Tạo mã Voucher</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Sinh Mã Voucher Hàng Loạt --}}
        <div class="modal fade" id="bulkVoucherModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <form action="{{ route('vouchers.bulk') }}" method="POST" class="modal-content">
                    @csrf
                    <div class="modal-header bg-dark text-white">
                        <h5 class="modal-title">Sinh mã Voucher ngẫu nhiên hàng loạt</h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Tiền tố mã (Prefix)</label>
                                    <input type="text" name="prefix" class="form-control text-uppercase" placeholder="VD: VIP2026" value="ND">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Độ dài ký tự ngẫu nhiên <span class="text-danger">*</span></label>
                                    <input type="number" min="4" max="16" name="random_length" class="form-control" value="6" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Số lượng mã cần sinh <span class="text-danger">*</span></label>
                                    <input type="number" min="1" max="1000" name="quantity" class="form-control" value="20" required>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="font-weight-bold">Tên đợt phát hành <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" placeholder="VD: Phiếu quà tặng tri ân khách hàng thân thiết" required>
                        </div>
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Loại giảm giá <span class="text-danger">*</span></label>
                                    <select name="discount_type" class="form-control">
                                        <option value="amount">Giảm số tiền cố định (₫)</option>
                                        <option value="percent">Giảm theo phần trăm (%)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Giá trị giảm <span class="text-danger">*</span></label>
                                    <input type="number" min="1" name="discount_value" class="form-control" value="30000" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Giảm tối đa (₫)</label>
                                    <input type="number" min="1" name="max_discount_amount" class="form-control" placeholder="Không giới hạn">
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Đơn tối thiểu (₫)</label>
                                    <input type="number" min="0" name="min_order_amount" class="form-control" value="100000">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Lượt dùng / mỗi mã</label>
                                    <input type="number" min="1" name="usage_limit_total" class="form-control" value="1">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold">Lượt dùng / khách</label>
                                    <input type="number" min="1" name="usage_limit_per_customer" class="form-control" value="1">
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="font-weight-bold">Bắt đầu từ</label>
                                    <input type="datetime-local" name="starts_at" class="form-control">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="font-weight-bold">Kết thúc lúc</label>
                                    <input type="datetime-local" name="ends_at" class="form-control">
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="is_stackable" value="1">
                        <input type="hidden" name="is_active" value="1">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-dark font-weight-bold">Sinh mã hàng loạt</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modals Chỉnh Sửa Voucher --}}
        @foreach($vouchers as $voucher)
            <div class="modal fade" id="editVoucherModal-{{ $voucher->id }}" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog modal-lg" role="document">
                    <form action="{{ route('vouchers.update', $voucher->id) }}" method="POST" class="modal-content">
                        @csrf
                        @method('PATCH')
                        <div class="modal-header">
                            <h5 class="modal-title">Cập nhật Voucher: <code>{{ $voucher->code }}</code></h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Đóng">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <div class="form-row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Mã Voucher <span class="text-danger">*</span></label>
                                        <input type="text" name="code" class="form-control text-uppercase" value="{{ $voucher->code }}" required>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Tên chương trình <span class="text-danger">*</span></label>
                                        <input type="text" name="name" class="form-control" value="{{ $voucher->name }}" required>
                                    </div>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Loại giảm giá</label>
                                        <select name="discount_type" class="form-control">
                                            <option value="amount" {{ $voucher->discount_type === 'amount' ? 'selected' : '' }}>Số tiền (₫)</option>
                                            <option value="percent" {{ $voucher->discount_type === 'percent' ? 'selected' : '' }}>Theo %</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Giá trị giảm</label>
                                        <input type="number" min="1" name="discount_value" class="form-control" value="{{ (int) round($voucher->discount_value) }}" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Giảm tối đa (₫)</label>
                                        <input type="number" min="1" name="max_discount_amount" class="form-control" value="{{ $voucher->max_discount_amount !== null ? (int) round($voucher->max_discount_amount) : '' }}">
                                    </div>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Đơn tối thiểu (₫)</label>
                                        <input type="number" min="0" name="min_order_amount" class="form-control" value="{{ (int) round($voucher->min_order_amount ?? 0) }}">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Tổng lượt dùng</label>
                                        <input type="number" min="1" name="usage_limit_total" class="form-control" value="{{ $voucher->usage_limit_total }}">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Lượt dùng / khách</label>
                                        <input type="number" min="1" name="usage_limit_per_customer" class="form-control" value="{{ $voucher->usage_limit_per_customer }}">
                                    </div>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Bắt đầu từ</label>
                                        <input type="datetime-local" name="starts_at" class="form-control" value="{{ $voucher->starts_at?->format('Y-m-d\TH:i') }}">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Kết thúc lúc</label>
                                        <input type="datetime-local" name="ends_at" class="form-control" value="{{ $voucher->ends_at?->format('Y-m-d\TH:i') }}">
                                    </div>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6">
                                    <input type="hidden" name="is_stackable" value="0">
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="edit_v_stack_{{ $voucher->id }}" name="is_stackable" value="1" {{ $voucher->is_stackable ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="edit_v_stack_{{ $voucher->id }}">Cộng dồn cùng khuyến mãi</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <input type="hidden" name="is_active" value="0">
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="edit_v_act_{{ $voucher->id }}" name="is_active" value="1" {{ $voucher->is_active ? 'checked' : '' }}>
                                        <label class="custom-control-label font-weight-bold" for="edit_v_act_{{ $voucher->id }}">Kích hoạt</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Hủy</button>
                            <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    @endcan
@endsection
