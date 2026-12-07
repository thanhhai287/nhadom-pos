@extends('layouts.app')

@section('title', 'Tra cứu Thẻ kho')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Sản phẩm</a></li>
        <li class="breadcrumb-item active">Thẻ kho</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        <div class="card mb-3">
            <div class="card-body">
                <form action="{{ route('products.stock-card.index') }}" method="GET" class="form-row align-items-end">
                    <div class="col-md-8 mb-2 mb-md-0">
                        <label for="stock-card-product-select" class="font-weight-bold">Chọn sản phẩm để xem Thẻ kho chi tiết</label>
                        <select id="stock-card-product-select" name="product_id" class="form-control" required>
                            <option value="">-- Chọn sản phẩm --</option>
                            @foreach($products as $item)
                                <option value="{{ $item->id }}">
                                    {{ $item->product_name }}
                                    @if($item->product_code) ({{ $item->product_code }}) @endif
                                    — Tồn: {{ number_format((int) $item->product_quantity) }} {{ $item->product_unit }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-card-list"></i> Mở thẻ kho sản phẩm
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Biến động tồn kho gần nhất</strong>
                <span class="text-muted small">Nguồn sự thật duy nhất từ bảng thẻ kho</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Ngày giờ</th>
                                <th>Sản phẩm</th>
                                <th>Loại giao dịch</th>
                                <th>Mã chứng từ</th>
                                <th class="text-right">Nhập</th>
                                <th class="text-right">Xuất</th>
                                <th class="text-right">Tồn sau GD</th>
                                @can('view_cost_and_profit')
                                    <th class="text-right">Giá vốn</th>
                                @endcan
                                <th>Ghi chú / Người thực hiện</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentMovements as $movement)
                                <tr>
                                    <td class="text-nowrap">{{ optional($movement->created_at)->format('d/m/Y H:i') }}</td>
                                    <td>
                                        @if($movement->product)
                                            <a href="{{ route('products.stock-card', $movement->product->id) }}" class="font-weight-bold">
                                                {{ $movement->product->product_name }}
                                            </a>
                                            @if($movement->product->product_code)
                                                <div class="small text-muted">{{ $movement->product->product_code }}</div>
                                            @endif
                                        @else
                                            <span class="text-muted">SP #{{ $movement->product_id }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge badge-{{ $movement->type_badge }}">{{ $movement->type_label }}</span>
                                    </td>
                                    <td class="text-nowrap">{{ $movement->voucher_code }}</td>
                                    <td class="text-right text-success font-weight-bold">
                                        {{ $movement->quantity > 0 ? '+' . number_format($movement->quantity) : '—' }}
                                    </td>
                                    <td class="text-right text-danger font-weight-bold">
                                        {{ $movement->quantity < 0 ? number_format($movement->quantity) : '—' }}
                                    </td>
                                    <td class="text-right font-weight-bold">{{ number_format($movement->quantity_after) }}</td>
                                    @can('view_cost_and_profit')
                                        <td class="text-right">{{ format_currency($movement->unit_cost) }}</td>
                                    @endcan
                                    <td>
                                        <div>{{ $movement->note ?: '—' }}</div>
                                        @if($movement->user)
                                            <div class="small text-muted">Thực hiện: {{ $movement->user->name }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="@can('view_cost_and_profit') 9 @else 8 @endcan" class="text-center text-muted py-4">Chưa có lịch sử biến động tồn kho.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($recentMovements->hasPages())
                <div class="card-footer">
                    {{ $recentMovements->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
