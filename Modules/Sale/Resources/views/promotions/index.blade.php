@extends('layouts.app')

@section('title', 'Chương trình khuyến mãi')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Chương trình khuyến mãi</li>
    </ol>
@endsection

@section('content')
    @php
        $dayLabels = [
            1 => 'T2',
            2 => 'T3',
            3 => 'T4',
            4 => 'T5',
            5 => 'T6',
            6 => 'T7',
            0 => 'CN',
        ];
    @endphp
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0 font-weight-bold">🎁 Chương trình khuyến mãi</h4>
        </div>

        <div class="card mb-3">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('promotions.index') }}" class="form-row align-items-end">
                    <div class="col-md-4 mb-2">
                        <label class="small font-weight-bold mb-1">Tìm kiếm</label>
                        <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Tên hoặc mã chương trình...">
                    </div>
                    <div class="col-md-3 mb-2">
                        <label class="small font-weight-bold mb-1">Loại khuyến mãi</label>
                        <select name="type" class="form-control">
                            <option value="">-- Tất cả loại --</option>
                            @foreach(\Modules\Sale\Entities\Promotion::TYPE_LABELS as $tKey => $tLabel)
                                <option value="{{ $tKey }}" {{ request('type') === $tKey ? 'selected' : '' }}>{{ $tLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Trạng thái</label>
                        <select name="status" class="form-control">
                            <option value="">-- Tất cả --</option>
                            <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Đang kích hoạt</option>
                            <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Tạm ngưng</option>
                        </select>
                    </div>
                    <div class="col-md-3 mb-2 d-flex justify-content-between">
                        <button type="submit" class="btn btn-outline-primary mr-2">
                            <i class="bi bi-search"></i> Lọc
                        </button>
                        @can('manage_promotions')
                            <a href="{{ route('promotions.create') }}" class="btn btn-primary">
                                <i class="bi bi-plus-circle"></i> Tạo khuyến mãi
                            </a>
                        @endcan
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Danh sách chương trình khuyến mãi</strong>
                <span class="badge badge-info">{{ $promotions->total() }} chương trình</span>
            </div>
            <div class="card-body p-0">
                @if($promotions->isEmpty())
                    <div class="p-3">
                        <x-empty-state
                            data-testid="empty-state-promotions"
                            icon="bi bi-gift"
                            title="Chưa có chương trình khuyến mãi nào"
                            description="Tạo chương trình giảm giá theo giá trị đơn hàng, giảm theo mặt hàng hoặc mua X tặng Y để tự động áp dụng tại quầy POS."
                            :action-label="Gate::allows('manage_promotions') ? 'Tạo khuyến mãi đầu tiên' : null"
                            :action-url="Gate::allows('manage_promotions') ? route('promotions.create') : null"
                        />
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Chương trình</th>
                                    <th>Loại</th>
                                    <th>Thời gian &amp; Điều kiện</th>
                                    <th class="text-center">Cộng dồn / Tự động</th>
                                    <th class="text-right">Lượt dùng</th>
                                    <th class="text-center">Trạng thái</th>
                                    @can('manage_promotions')
                                        <th class="text-center">Thao tác</th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($promotions as $promo)
                                    <tr>
                                        <td>
                                            <div class="font-weight-bold">🎁 {{ $promo->name }}</div>
                                            @if($promo->code)
                                                <div class="small text-muted">Mã: <code>{{ $promo->code }}</code></div>
                                            @endif
                                            <div class="small text-muted">Độ ưu tiên: {{ $promo->priority }}</div>
                                        </td>
                                        <td>
                                            <span class="badge badge-primary">{{ $promo->type_label }}</span>
                                        </td>
                                        <td class="small">
                                            <div>
                                                <strong>Hiệu lực:</strong>
                                                {{ $promo->starts_at ? $promo->starts_at->format('d/m/Y H:i') : 'Từ ngay bây giờ' }}
                                                &rarr;
                                                {{ $promo->ends_at ? $promo->ends_at->format('d/m/Y H:i') : 'Không giới hạn' }}
                                            </div>
                                            @if($promo->time_from || $promo->time_to)
                                                <div>
                                                    <strong>Khung giờ:</strong>
                                                    {{ $promo->time_from ?: '00:00' }} - {{ $promo->time_to ?: '23:59' }}
                                                </div>
                                            @endif
                                            @if(!empty($promo->days_of_week))
                                                <div>
                                                    <strong>Thứ:</strong>
                                                    {{ collect($promo->days_of_week)->map(fn ($d) => $dayLabels[(int) $d] ?? $d)->implode(', ') }}
                                                </div>
                                            @endif
                                            @if(!empty($promo->customer_group_ids))
                                                <div>
                                                    <strong>Nhóm khách:</strong>
                                                    {{ collect($promo->customer_group_ids)->map(fn ($gid) => $customerGroupsMap[$gid] ?? ('#' . $gid))->implode(', ') }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="badge {{ $promo->is_stackable ? 'badge-success' : 'badge-secondary' }}">
                                                {{ $promo->is_stackable ? 'Có cộng dồn' : 'Không cộng dồn' }}
                                            </span>
                                            <br>
                                            <span class="badge {{ $promo->auto_apply ? 'badge-info' : 'badge-light border' }} mt-1">
                                                {{ $promo->auto_apply ? 'Tự động POS' : 'Chọn tay' }}
                                            </span>
                                        </td>
                                        <td class="text-right">
                                            <strong>{{ number_format($promo->used_count, 0, ',', '.') }}</strong>
                                            / {{ $promo->usage_limit !== null ? number_format($promo->usage_limit, 0, ',', '.') : '∞' }}
                                        </td>
                                        <td class="text-center">
                                            @if($promo->is_active)
                                                <span class="badge badge-success">Đang bật</span>
                                            @else
                                                <span class="badge badge-secondary">Tạm ngưng</span>
                                            @endif
                                        </td>
                                        @can('manage_promotions')
                                            <td class="text-center text-nowrap">
                                                <a href="{{ route('promotions.edit', $promo->id) }}" class="btn btn-sm btn-outline-primary mr-1" title="Chỉnh sửa">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                <form action="{{ route('promotions.toggle', $promo->id) }}" method="POST" class="d-inline mr-1">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Bật / Tạm ngưng">
                                                        <i class="bi {{ $promo->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                                    </button>
                                                </form>
                                                <form action="{{ route('promotions.destroy', $promo->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Xóa chương trình khuyến mãi này?');">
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
            @if($promotions->hasPages())
                <div class="card-footer">
                    {{ $promotions->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
