@extends('layouts.app')

@section('title', 'Xuất hủy hàng hóa')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Xuất hủy hàng hóa</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                    <div>
                        <h5 class="mb-1 font-weight-bold">Danh sách phiếu xuất hủy</h5>
                        <div class="text-muted small">Ghi nhận hàng hỏng, vỡ, hết hạn sử dụng và trừ tồn kho minh bạch</div>
                    </div>
                    <div class="mt-2 mt-md-0">
                        @can('create_write_offs')
                            <a href="{{ route('write-offs.create') }}" class="btn btn-danger" style="min-height: 44px; display: inline-flex; align-items: center;">
                                <i class="bi bi-plus-circle mr-1"></i> Lập phiếu xuất hủy
                            </a>
                        @endcan
                    </div>
                </div>

                <form action="{{ route('write-offs.index') }}" method="GET" class="form-row align-items-end">
                    <div class="col-md-4 mb-2 mb-md-0">
                        <label for="wo-q" class="small font-weight-bold">Mã phiếu / Lý do</label>
                        <input type="text" id="wo-q" name="q" value="{{ request('q') }}" class="form-control" placeholder="VD: XH-00001, hết hạn...">
                    </div>
                    <div class="col-md-3 mb-2 mb-md-0">
                        <label for="wo-cat" class="small font-weight-bold">Nhóm lý do</label>
                        <select id="wo-cat" name="reason_category" class="form-control">
                            <option value="">-- Tất cả nhóm lý do --</option>
                            @foreach(\Modules\Adjustment\Entities\StockWriteOff::REASON_LABELS as $rKey => $rLabel)
                                <option value="{{ $rKey }}" {{ request('reason_category') === $rKey ? 'selected' : '' }}>
                                    {{ $rLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <button type="submit" class="btn btn-outline-primary mr-1">
                            <i class="bi bi-funnel"></i> Lọc
                        </button>
                        <a href="{{ route('write-offs.index') }}" class="btn btn-outline-secondary">Đặt lại</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Mã phiếu</th>
                                <th>Ngày xuất hủy</th>
                                <th>Nhóm lý do</th>
                                <th>Lý do chi tiết</th>
                                <th class="text-right">Số dòng</th>
                                <th class="text-right">Tổng SL hủy</th>
                                <th class="text-right">Tổng giá trị hủy</th>
                                <th>Người lập</th>
                                <th class="text-center">Chi tiết</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($writeOffs as $wo)
                                <tr>
                                    <td class="font-weight-bold text-nowrap">
                                        <a href="{{ route('write-offs.show', $wo->id) }}">{{ $wo->reference }}</a>
                                    </td>
                                    <td class="text-nowrap">{{ optional($wo->write_off_date)->format('d/m/Y H:i') }}</td>
                                    <td><span class="badge badge-danger">{{ $wo->reason_category_label }}</span></td>
                                    <td>{{ $wo->reason }}</td>
                                    <td class="text-right">{{ number_format($wo->items_count ?? 0) }}</td>
                                    <td class="text-right font-weight-bold text-danger">-{{ number_format($wo->total_quantity) }}</td>
                                    <td class="text-right font-weight-bold text-danger">@can('view_cost_and_profit'){{ format_currency($wo->total_amount) }}@else — @endcan</td>
                                    <td>{{ $wo->user?->name ?? '—' }}</td>
                                    <td class="text-center">
                                        <a href="{{ route('write-offs.show', $wo->id) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-eye"></i> Xem
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">Chưa có phiếu xuất hủy nào.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($writeOffs->hasPages())
                <div class="card-footer">
                    {{ $writeOffs->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
