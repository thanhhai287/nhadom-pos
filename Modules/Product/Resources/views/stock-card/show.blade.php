@extends('layouts.app')

@section('title', 'Thẻ kho — ' . $product->product_name)

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Sản phẩm</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.stock-card.index') }}">Thẻ kho</a></li>
        <li class="breadcrumb-item active">{{ $product->product_name }}</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <div>
                <h4 class="mb-1">
                    Thẻ kho: <strong>{{ $product->product_name }}</strong>
                    @if($product->product_code)
                        <span class="badge badge-light border ml-1">{{ $product->product_code }}</span>
                    @endif
                </h4>
                <div class="text-muted small">
                    Đơn vị cơ bản: <strong>{{ $product->product_unit ?: 'Cái' }}</strong>
                    @can('view_cost_and_profit')
                        · Giá vốn hiện tại: <strong>{{ format_currency($product->product_cost) }}</strong>
                    @endcan
                    · Giá bán: <strong>{{ format_currency($product->product_price) }}</strong>
                </div>
            </div>
            <div class="mt-2 mt-md-0 d-flex align-items-center">
                <form action="{{ route('products.stock-card.index') }}" method="GET" class="form-inline mr-2">
                    <select name="product_id" class="form-control form-control-sm" onchange="if(this.value) this.form.submit()">
                        @foreach($allProducts as $pItem)
                            <option value="{{ $pItem->id }}" {{ (int) $pItem->id === (int) $product->id ? 'selected' : '' }}>
                                {{ $pItem->product_name }} @if($pItem->product_code) ({{ $pItem->product_code }}) @endif
                            </option>
                        @endforeach
                    </select>
                </form>
                @can('show_products')
                    <a href="{{ route('products.show', $product->id) }}" class="btn btn-sm btn-outline-secondary mr-2">
                        <i class="bi bi-eye"></i> Chi tiết SP
                    </a>
                @endcan
                @can('edit_products')
                    <a href="{{ route('products.edit', $product->id) }}" class="btn btn-sm btn-outline-info">
                        <i class="bi bi-pencil"></i> Sửa SP
                    </a>
                @endcan
            </div>
        </div>

        <div class="row mb-3">
            <div class="col-md-3 col-sm-6 mb-2">
                <div class="card border-primary h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small text-uppercase">Tồn kho hiện tại</div>
                        <div class="h4 mb-0 font-weight-bold text-primary">
                            {{ $product->formatted_stock }}
                        </div>
                        @if($product->units->count() > 1)
                            <div class="small text-muted">({{ number_format((int) $product->product_quantity) }} {{ $product->product_unit ?: 'Cái' }})</div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-2">
                <div class="card h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small text-uppercase">Tổng nhập (theo bộ lọc)</div>
                        <div class="h4 mb-0 font-weight-bold text-success">
                            +{{ number_format($totalIn) }} {{ $product->product_unit }}
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-2">
                <div class="card h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small text-uppercase">Tổng xuất (theo bộ lọc)</div>
                        <div class="h4 mb-0 font-weight-bold text-danger">
                            -{{ number_format($totalOut) }} {{ $product->product_unit }}
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-2">
                <div class="card h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small text-uppercase">Tổng lũy kế thẻ kho</div>
                        <div class="h4 mb-0 font-weight-bold {{ $netLedgerBalance === (int) $product->product_quantity ? 'text-dark' : 'text-warning' }}">
                            {{ number_format($netLedgerBalance) }} {{ $product->product_unit }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if($product->variants->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header py-2">
                <strong>Tồn kho theo từng biến thể</strong>
            </div>
            <div class="card-body py-2">
                <div class="d-flex flex-wrap">
                    @foreach($product->variants as $varItem)
                        <a href="{{ route('products.stock-card', ['product' => $product->id, 'variant_id' => $varItem->id]) }}"
                           class="badge {{ (int) ($selectedVariantId ?? 0) === (int) $varItem->id ? 'badge-primary' : 'badge-light border' }} mr-2 mb-1 p-2">
                            {{ $varItem->variant_label }} ({{ $varItem->sku }}):
                            <strong>{{ number_format((int) $varItem->quantity) }}</strong>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
        @endif

        <div class="card nd-filter-bar mb-3">
            <div class="card-body py-3">
                <form action="{{ route('products.stock-card', $product->id) }}" method="GET" class="form-row align-items-end">
                    @if($product->variants->isNotEmpty())
                        <div class="col-md-3 mb-2 mb-md-0">
                            <label for="filter-variant" class="small font-weight-bold mb-1">Biến thể</label>
                            <select id="filter-variant" name="variant_id" class="form-control form-control-sm">
                                <option value="">-- Tất cả biến thể --</option>
                                @foreach($product->variants as $vOpt)
                                    <option value="{{ $vOpt->id }}" {{ (int) ($selectedVariantId ?? 0) === (int) $vOpt->id ? 'selected' : '' }}>
                                        {{ $vOpt->variant_label }} ({{ $vOpt->sku }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-md-3 mb-2 mb-md-0">
                        <label for="filter-type" class="small font-weight-bold mb-1">Loại giao dịch</label>
                        <select id="filter-type" name="type" class="form-control form-control-sm">
                            <option value="">-- Tất cả loại giao dịch --</option>
                            @foreach($typeLabels as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}" {{ $selectedType === $typeKey ? 'selected' : '' }}>
                                    {{ $typeLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-2 mb-md-0">
                        <label for="filter-start-date" class="small font-weight-bold mb-1">Từ ngày</label>
                        <input id="filter-start-date" type="date" name="start_date" value="{{ $startDate }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3 mb-2 mb-md-0">
                        <label for="filter-end-date" class="small font-weight-bold mb-1">Đến ngày</label>
                        <input id="filter-end-date" type="date" name="end_date" value="{{ $endDate }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3 d-flex">
                        <button type="submit" class="btn btn-sm btn-primary mr-2">
                            <i class="bi bi-funnel"></i> Lọc thẻ kho
                        </button>
                        <a href="{{ route('products.stock-card', $product->id) }}" class="btn btn-sm btn-outline-secondary">
                            Đặt lại
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <strong>Lịch sử thẻ kho chi tiết</strong>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Ngày giờ</th>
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
                            @forelse($movements as $movement)
                                @php
                                    $voucherUrl = null;
                                    if ($movement->reference_type === \Modules\Sale\Entities\Sale::class && $movement->reference_id) {
                                        $voucherUrl = route('sales.show', $movement->reference_id);
                                    } elseif ($movement->reference_type === \Modules\SalesReturn\Entities\SaleReturn::class && $movement->reference_id) {
                                        $voucherUrl = route('sale-returns.show', $movement->reference_id);
                                    } elseif ($movement->reference_type === \Modules\Purchase\Entities\Purchase::class && $movement->reference_id) {
                                        $voucherUrl = route('purchases.show', $movement->reference_id);
                                    } elseif ($movement->reference_type === \Modules\PurchasesReturn\Entities\PurchaseReturn::class && $movement->reference_id) {
                                        $voucherUrl = route('purchase-returns.show', $movement->reference_id);
                                    } elseif ($movement->reference_type === \Modules\Adjustment\Entities\Adjustment::class && $movement->reference_id) {
                                        $voucherUrl = route('adjustments.show', $movement->reference_id);
                                    }
                                @endphp
                                <tr>
                                    <td class="text-nowrap align-middle">
                                        {{ optional($movement->created_at)->format('d/m/Y H:i') }}
                                    </td>
                                    <td class="align-middle">
                                        <span class="badge badge-{{ $movement->type_badge }}">
                                            {{ $movement->type_label }}
                                        </span>
                                        @if($movement->variant)
                                            <div class="small text-primary font-weight-bold mt-1">{{ $movement->variant->variant_label }}</div>
                                        @endif
                                    </td>
                                    <td class="text-nowrap align-middle">
                                        @if($voucherUrl)
                                            <a href="{{ $voucherUrl }}" class="font-weight-bold">{{ $movement->voucher_code }}</a>
                                        @else
                                            <span>{{ $movement->voucher_code }}</span>
                                        @endif
                                    </td>
                                    <td class="text-right align-middle text-success font-weight-bold">
                                        {{ $movement->quantity > 0 ? '+' . number_format($movement->quantity) : '—' }}
                                    </td>
                                    <td class="text-right align-middle text-danger font-weight-bold">
                                        {{ $movement->quantity < 0 ? number_format($movement->quantity) : '—' }}
                                    </td>
                                    <td class="text-right align-middle">
                                        <strong>{{ number_format($movement->quantity_after) }}</strong>
                                        <div class="small text-muted">Trước: {{ number_format($movement->quantity_before) }}</div>
                                    </td>
                                    @can('view_cost_and_profit')
                                        <td class="text-right align-middle text-nowrap">
                                            {{ format_currency($movement->unit_cost) }}
                                        </td>
                                    @endcan
                                    <td class="align-middle">
                                        <div>{{ $movement->note ?: '—' }}</div>
                                        @if($movement->user)
                                            <div class="small text-muted">Người thực hiện: {{ $movement->user->name }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="@can('view_cost_and_profit') 8 @else 7 @endcan" class="text-center text-muted py-4">
                                        Không có bản ghi thẻ kho nào phù hợp với điều kiện lọc.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($movements->hasPages())
                <div class="card-footer">
                    {{ $movements->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
