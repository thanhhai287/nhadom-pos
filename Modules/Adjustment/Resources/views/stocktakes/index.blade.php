@extends('layouts.app')

@section('title', 'Kiểm kho')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Kiểm kho</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                    <div>
                        <h5 class="mb-1 font-weight-bold">Danh sách phiếu kiểm kho</h5>
                        <div class="text-muted small">Kiểm đếm tồn thực tế, quét mã trên điện thoại và cân bằng kho tự động</div>
                    </div>
                    <div class="mt-2 mt-md-0">
                        @can('create_stocktakes')
                            <a href="{{ route('stocktakes.create') }}" class="btn btn-primary" style="min-height: 44px; display: inline-flex; align-items: center;">
                                <i class="bi bi-plus-circle mr-1"></i> Tạo phiếu kiểm kho
                            </a>
                        @endcan
                    </div>
                </div>

                <form action="{{ route('stocktakes.index') }}" method="GET" class="form-row align-items-end">
                    <div class="col-md-4 mb-2 mb-md-0">
                        <label for="filter-q" class="small font-weight-bold">Mã phiếu / Ghi chú</label>
                        <input type="text" id="filter-q" name="q" value="{{ request('q') }}" class="form-control" placeholder="VD: KK-00001...">
                    </div>
                    <div class="col-md-3 mb-2 mb-md-0">
                        <label for="filter-status" class="small font-weight-bold">Trạng thái</label>
                        <select id="filter-status" name="status" class="form-control">
                            <option value="">-- Tất cả trạng thái --</option>
                            @foreach(\Modules\Adjustment\Entities\Stocktake::STATUS_LABELS as $stKey => $stLabel)
                                <option value="{{ $stKey }}" {{ request('status') === $stKey ? 'selected' : '' }}>
                                    {{ $stLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <button type="submit" class="btn btn-outline-primary mr-1">
                            <i class="bi bi-funnel"></i> Lọc
                        </button>
                        <a href="{{ route('stocktakes.index') }}" class="btn btn-outline-secondary">
                            Đặt lại
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                @if($stocktakes->isEmpty())
                    <div class="p-3">
                        <x-empty-state
                            data-testid="empty-state-stocktakes"
                            icon="bi bi-clipboard-check"
                            title="Chưa có phiếu kiểm kho nào"
                            description="Tạo phiếu kiểm kho để kiểm đếm tồn kho thực tế bằng máy quét hoặc điện thoại và tự động cân bằng số liệu kho."
                            :action-label="Gate::allows('create_stocktakes') ? 'Tạo phiếu kiểm kho đầu tiên' : null"
                            :action-url="Gate::allows('create_stocktakes') ? route('stocktakes.create') : null"
                        />
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mã phiếu</th>
                                    <th>Ngày tạo</th>
                                    <th>Trạng thái</th>
                                    <th class="text-right">Số dòng SP</th>
                                    <th class="text-right">Tổng SL lệch</th>
                                    <th class="text-right">Giá trị chênh lệch</th>
                                    <th>Người tạo / Người chốt</th>
                                    <th>Ghi chú</th>
                                    <th class="text-center">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($stocktakes as $st)
                                    <tr>
                                        <td class="font-weight-bold text-nowrap">
                                            <a href="{{ route('stocktakes.show', $st->id) }}">{{ $st->reference }}</a>
                                        </td>
                                        <td class="text-nowrap">{{ optional($st->created_at)->format('d/m/Y H:i') }}</td>
                                        <td>
                                            <span class="badge badge-{{ $st->status_badge }}">{{ $st->status_label }}</span>
                                        </td>
                                        <td class="text-right">{{ number_format($st->total_items) }}</td>
                                        <td class="text-right font-weight-bold {{ $st->total_difference_qty > 0 ? 'text-success' : ($st->total_difference_qty < 0 ? 'text-danger' : 'text-muted') }}">
                                            {{ $st->total_difference_qty > 0 ? '+' . number_format($st->total_difference_qty) : number_format($st->total_difference_qty) }}
                                        </td>
                                        <td class="text-right font-weight-bold {{ $st->total_difference_value > 0 ? 'text-success' : ($st->total_difference_value < 0 ? 'text-danger' : 'text-muted') }}">
                                            @can('view_cost_and_profit')
                                                {{ $st->total_difference_value > 0 ? '+' . format_currency($st->total_difference_value) : format_currency($st->total_difference_value) }}
                                            @else
                                                —
                                            @endcan
                                        </td>
                                        <td class="small">
                                            <div>Tạo: {{ $st->creator?->name ?? '—' }}</div>
                                            @if($st->balanced_at)
                                                <div class="text-success">Chốt: {{ $st->balancer?->name ?? '—' }} ({{ $st->balanced_at->format('d/m/Y H:i') }})</div>
                                            @endif
                                        </td>
                                        <td>{{ $st->note ?: '—' }}</td>
                                        <td class="text-center text-nowrap">
                                            <a href="{{ route('stocktakes.show', $st->id) }}" class="btn btn-sm btn-primary">
                                                <i class="bi bi-eye"></i> {{ $st->isDraft() ? 'Kiểm đếm' : 'Xem phiếu' }}
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            @if($stocktakes->hasPages())
                <div class="card-footer">
                    {{ $stocktakes->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
