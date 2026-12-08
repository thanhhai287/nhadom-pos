@extends('layouts.app')

@section('title', 'Phiếu kiểm kho ' . $stocktake->reference)

@push('page_css')
<style>
    .st-touch-btn {
        min-width: 44px;
        min-height: 44px;
        font-size: 16px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .st-touch-input {
        min-height: 44px;
        font-size: 16px;
        text-align: center;
        font-weight: 700;
        width: 88px;
    }
    .st-scan-bar {
        position: sticky;
        top: 0;
        z-index: 20;
        background: #ffffff;
        border: 2px solid #321fdb;
        border-radius: 8px;
        padding: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }
    .st-highlight-row {
        animation: stPulse 1.4s ease-out;
    }
    @keyframes stPulse {
        0% { background-color: #d4edda; }
        100% { background-color: transparent; }
    }
    @media (max-width: 767.98px) {
        .st-table thead {
            display: none;
        }
        .st-table tbody tr {
            display: block;
            border: 1px solid #d8dbe0;
            border-radius: 8px;
            margin-bottom: 12px;
            padding: 10px;
            background: #fff;
        }
        .st-table tbody td {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: none;
            padding: 6px 4px;
            text-align: right !important;
        }
        .st-table tbody td::before {
            content: attr(data-label);
            font-weight: 600;
            color: #4f5d73;
            text-align: left;
            margin-right: 8px;
        }
    }
</style>
@endpush

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('stocktakes.index') }}">Kiểm kho</a></li>
        <li class="breadcrumb-item active">{{ $stocktake->reference }}</li>
    </ol>
@endsection

@section('content')
    @php
        $canViewCost = auth()->user()?->can('view_cost_and_profit') ?? false;
        $tableColumnCount = 4 + ($canViewCost ? 2 : 0) + ($stocktake->isDraft() ? 1 : 0);
    @endphp
    <div class="container-fluid mb-5">
        @include('utils.alerts')

        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-start">
                    <div>
                        <h4 class="mb-1 font-weight-bold">
                            Phiếu kiểm kho {{ $stocktake->reference }}
                            <span class="badge badge-{{ $stocktake->status_badge }} ml-2">{{ $stocktake->status_label }}</span>
                        </h4>
                        <div class="text-muted small">
                            Người tạo: <strong>{{ $stocktake->creator?->name ?? '—' }}</strong>
                            lúc {{ optional($stocktake->created_at)->format('d/m/Y H:i') }}
                            @if($stocktake->balanced_at)
                                | Đã chốt cân bằng bởi <strong>{{ $stocktake->balancer?->name ?? '—' }}</strong>
                                lúc {{ $stocktake->balanced_at->format('d/m/Y H:i') }}
                            @endif
                            @if($stocktake->cancelled_at)
                                | Đã hủy bởi <strong>{{ $stocktake->canceller?->name ?? '—' }}</strong>
                                lúc {{ $stocktake->cancelled_at->format('d/m/Y H:i') }}
                            @endif
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center mt-2 mt-md-0" style="gap: 8px;">
                        @if($stocktake->isDraft())
                            @can('approve_stocktakes')
                                <form action="{{ route('stocktakes.balance', $stocktake->id) }}" method="POST" onsubmit="return confirm('Xác nhận CÂN BẰNG KHO? Tồn kho hệ thống sẽ được cập nhật khớp số thực đếm và phiếu sẽ bị khóa vĩnh viễn.');">
                                    @csrf
                                    <button type="submit" class="btn btn-success st-touch-btn px-3 font-weight-bold">
                                        <i class="bi bi-check2-circle mr-1"></i> Cân bằng kho
                                    </button>
                                </form>
                            @endcan
                            @canany(['create_stocktakes', 'approve_stocktakes'])
                                <form action="{{ route('stocktakes.cancel', $stocktake->id) }}" method="POST" onsubmit="return confirm('Bạn có chắc chắn muốn HỦY phiếu kiểm kho nháp này?');">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-danger st-touch-btn px-3">
                                        <i class="bi bi-x-circle mr-1"></i> Hủy phiếu
                                    </button>
                                </form>
                            @endcanany
                        @endif
                    </div>
                </div>

                @if($stocktake->isLocked())
                    <div class="alert alert-{{ $stocktake->status === 'balanced' ? 'success' : 'secondary' }} mt-3 mb-0">
                        <i class="bi bi-lock-fill mr-1"></i>
                        <strong>Phiếu đã khóa:</strong>
                        Phiếu kiểm kho này ở trạng thái <strong>{{ $stocktake->status_label }}</strong> nên không thể chỉnh sửa, xóa hay cân bằng lại.
                    </div>
                @endif

                <div class="row mt-3 text-center">
                    <div class="{{ $canViewCost ? 'col-4' : 'col-6' }}">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">Số dòng kiểm</div>
                            <div class="h5 mb-0 font-weight-bold" id="st-total-items">{{ number_format($stocktake->total_items) }}</div>
                        </div>
                    </div>
                    <div class="{{ $canViewCost ? 'col-4' : 'col-6' }}">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">Tổng SL chênh lệch</div>
                            <div class="h5 mb-0 font-weight-bold {{ $stocktake->total_difference_qty > 0 ? 'text-success' : ($stocktake->total_difference_qty < 0 ? 'text-danger' : '') }}" id="st-total-diff-qty">
                                {{ $stocktake->total_difference_qty > 0 ? '+' . number_format($stocktake->total_difference_qty) : number_format($stocktake->total_difference_qty) }}
                            </div>
                        </div>
                    </div>
                    @if($canViewCost)
                    <div class="col-4">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">Giá trị chênh lệch</div>
                            <div class="h5 mb-0 font-weight-bold {{ $stocktake->total_difference_value > 0 ? 'text-success' : ($stocktake->total_difference_value < 0 ? 'text-danger' : '') }}" id="st-total-diff-val">
                                {{ $stocktake->total_difference_value > 0 ? '+' . format_currency($stocktake->total_difference_value) : format_currency($stocktake->total_difference_value) }}
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        @if($stocktake->isDraft())
            @canany(['create_stocktakes', 'approve_stocktakes'])
                {{-- Thanh quét mã nhanh chuẩn Mobile / Máy quét USB --}}
                <div class="st-scan-bar mb-3">
                    <form id="st-scan-form" action="{{ route('stocktakes.scan', $stocktake->id) }}" method="POST" class="form-row align-items-center">
                        @csrf
                        <div class="col-12 col-md-7 mb-2 mb-md-0">
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-primary text-white"><i class="bi bi-upc-scan"></i></span>
                                </div>
                                <input
                                    type="text"
                                    id="st-scan-input"
                                    name="code"
                                    class="form-control"
                                    style="min-height: 44px; font-size: 16px;"
                                    placeholder="Quét mã vạch / nhập mã SP hoặc SKU (mỗi lần quét +1)..."
                                    autocomplete="off"
                                    autofocus
                                >
                            </div>
                        </div>
                        <div class="col-6 col-md-2">
                            <button type="submit" class="btn btn-primary btn-block st-touch-btn font-weight-bold">
                                <i class="bi bi-plus-lg mr-1"></i> Quét (+1)
                            </button>
                        </div>
                        <div class="col-6 col-md-3">
                            <button type="button" id="st-open-camera-btn" class="btn btn-outline-primary btn-block st-touch-btn">
                                <i class="bi bi-camera-video mr-1"></i> Camera ĐT
                            </button>
                        </div>
                    </form>
                    <div id="st-scan-feedback" class="mt-2 small font-weight-bold" style="display:none;"></div>

                    <div id="st-camera-box" class="mt-3 border rounded p-2 bg-dark text-white" style="display:none;">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span><i class="bi bi-camera-video"></i> Đưa mã vạch vào khung camera để cộng +1 tự động</span>
                            <button type="button" id="st-close-camera-btn" class="btn btn-sm btn-light">Đóng camera</button>
                        </div>
                        <video id="st-camera-video" style="width: 100%; max-height: 260px; border-radius: 6px; background: #000;" muted playsinline></video>
                    </div>
                </div>

                {{-- Thêm nhanh theo danh mục / tất cả / chọn lẻ --}}
                <div class="card mb-3">
                    <div class="card-body py-3">
                        <div class="row">
                            <div class="col-lg-5 mb-2 mb-lg-0">
                                <form action="{{ route('stocktakes.items.store', $stocktake->id) }}" method="POST" class="form-row align-items-end">
                                    @csrf
                                    <input type="hidden" name="mode" value="product">
                                    <div class="col-8">
                                        <label class="small font-weight-bold mb-1">Chọn thêm từng sản phẩm / biến thể</label>
                                        <select id="st-manual-selector" class="form-control" style="min-height: 44px;">
                                            <option value="">-- Chọn mặt hàng --</option>
                                            @foreach($products as $prod)
                                                @if($prod->activeVariants->isNotEmpty())
                                                    @foreach($prod->activeVariants as $var)
                                                        <option value="{{ $prod->id }}:{{ $var->id }}">
                                                            {{ $prod->product_name }} — {{ $var->variant_label }} ({{ $var->sku }}) [Tồn: {{ $var->quantity }}]
                                                        </option>
                                                    @endforeach
                                                @else
                                                    <option value="{{ $prod->id }}:">
                                                        {{ $prod->product_name }} ({{ $prod->product_code ?: '—' }}) [Tồn: {{ $prod->product_quantity }}]
                                                    </option>
                                                @endif
                                            @endforeach
                                        </select>
                                        <input type="hidden" name="product_id" id="st-manual-product-id">
                                        <input type="hidden" name="variant_id" id="st-manual-variant-id">
                                    </div>
                                    <div class="col-4">
                                        <button type="submit" id="st-manual-submit" class="btn btn-outline-primary btn-block st-touch-btn" disabled>
                                            Thêm dòng
                                        </button>
                                    </div>
                                </form>
                            </div>

                            <div class="col-lg-4 mb-2 mb-lg-0">
                                <form action="{{ route('stocktakes.items.store', $stocktake->id) }}" method="POST" class="form-row align-items-end">
                                    @csrf
                                    <input type="hidden" name="mode" value="category">
                                    <div class="col-8">
                                        <label class="small font-weight-bold mb-1">Thêm nhanh theo danh mục</label>
                                        <select name="category_id" class="form-control" style="min-height: 44px;" required>
                                            <option value="">-- Chọn danh mục --</option>
                                            @foreach($categories as $cat)
                                                <option value="{{ $cat->id }}">{{ $cat->category_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <button type="submit" class="btn btn-outline-info btn-block st-touch-btn">
                                            Thêm DM
                                        </button>
                                    </div>
                                </form>
                            </div>

                            <div class="col-lg-3 d-flex align-items-end">
                                <form action="{{ route('stocktakes.items.store', $stocktake->id) }}" method="POST" class="w-100">
                                    @csrf
                                    <input type="hidden" name="mode" value="all">
                                    <button type="submit" class="btn btn-outline-dark btn-block st-touch-btn">
                                        <i class="bi bi-Layers mr-1"></i> Thêm tất cả SP
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            @endcanany
        @endif

        {{-- Bảng chi tiết kiểm đếm --}}
        <div class="card">
            <form action="{{ route('stocktakes.update', $stocktake->id) }}" method="POST" id="st-bulk-form">
                @csrf
                @method('PATCH')
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                    <strong>Chi tiết mặt hàng kiểm đếm</strong>
                    @if($stocktake->isDraft())
                        @canany(['create_stocktakes', 'approve_stocktakes'])
                            <button type="submit" class="btn btn-primary st-touch-btn px-3">
                                <i class="bi bi-save mr-1"></i> Lưu nháp số đếm
                            </button>
                        @endcanany
                    @endif
                </div>

                <div class="card-body">
                    <div class="form-group mb-3">
                        <label for="st-note-input" class="small font-weight-bold">Ghi chú phiếu kiểm kho</label>
                        @if($stocktake->isDraft())
                            <input type="text" id="st-note-input" name="note" class="form-control" value="{{ $stocktake->note }}" placeholder="Ghi chú kiểm kho...">
                        @else
                            <div class="form-control-plaintext border rounded px-2 bg-light">{{ $stocktake->note ?: '—' }}</div>
                        @endif
                    </div>

                    @if($stocktake->isDraft())
                        <div class="alert alert-info small py-2">
                            Chỉ những dòng đã <strong>xác nhận đếm</strong> (quét mã, nhập số hoặc tích "Đã đếm") mới được cân bằng.
                            Dòng chưa đếm giữ nguyên tồn kho. Chênh lệch được tính theo tồn hệ thống tại thời điểm đếm,
                            nên hàng bán/nhập sau lúc đếm vẫn được giữ đúng.
                        </div>
                    @endif
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover st-table mb-0" id="st-items-table">
                            <thead class="thead-light">
                                <tr>
                                    <th>Sản phẩm / Biến thể</th>
                                    <th class="text-right">Tồn hệ thống</th>
                                    <th class="text-center">Số đếm thực tế</th>
                                    <th class="text-right">Chênh lệch</th>
                                    @if($canViewCost)
                                        <th class="text-right">Giá vốn</th>
                                        <th class="text-right">Giá trị lệch</th>
                                    @endif
                                    @if($stocktake->isDraft())
                                        <th class="text-center">Xóa</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody id="st-items-tbody">
                                @forelse($stocktake->items as $item)
                                    <tr id="st-row-{{ $item->id }}" data-item-id="{{ $item->id }}" data-sys-qty="{{ $item->system_quantity }}" data-counted="{{ $item->is_counted ? 1 : 0 }}">
                                        <td data-label="Sản phẩm">
                                            <div>
                                                <div class="font-weight-bold">
                                                    {{ $item->product?->product_name ?? ('SP #' . $item->product_id) }}
                                                    @if($item->variant)
                                                        <span class="badge badge-info">{{ $item->variant->variant_label }}</span>
                                                    @endif
                                                </div>
                                                <div class="small text-muted">
                                                    Mã: {{ $item->variant ? $item->variant->sku : ($item->product?->product_code ?: '—') }}
                                                    | ĐVT: {{ $item->product?->product_unit ?? 'Cái' }}
                                                </div>
                                                @if($item->in_progress_delta !== 0)
                                                    <div class="small text-warning font-weight-bold">
                                                        Biến động trong lúc kiểm: {{ $item->in_progress_delta > 0 ? '+' . $item->in_progress_delta : $item->in_progress_delta }} (ban đầu: {{ $item->system_quantity_initial }})
                                                    </div>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="text-right align-middle font-weight-bold st-cell-sys" data-label="Tồn hệ thống">
                                            {{ number_format($item->system_quantity) }}
                                        </td>
                                        <td class="text-center align-middle" data-label="Thực đếm">
                                            @if($stocktake->isDraft())
                                                <div class="d-inline-flex align-items-center" style="gap: 4px;">
                                                    <button
                                                        type="button"
                                                        class="btn btn-outline-secondary st-touch-btn st-step-btn"
                                                        data-delta="-1"
                                                        data-item-id="{{ $item->id }}"
                                                        data-update-url="{{ route('stocktakes.items.update', ['stocktake' => $stocktake->id, 'item' => $item->id], false) }}"
                                                        aria-label="Giảm 1"
                                                    >-</button>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        step="1"
                                                        name="items[{{ $item->id }}][counted_quantity]"
                                                        value="{{ $item->is_counted ? $item->counted_quantity : '' }}"
                                                        placeholder="Chưa đếm"
                                                        class="form-control st-touch-input st-counted-input"
                                                        data-item-id="{{ $item->id }}"
                                                        data-update-url="{{ route('stocktakes.items.update', ['stocktake' => $stocktake->id, 'item' => $item->id], false) }}"
                                                    >
                                                    <button
                                                        type="button"
                                                        class="btn btn-outline-primary st-touch-btn st-step-btn"
                                                        data-delta="1"
                                                        data-item-id="{{ $item->id }}"
                                                        data-update-url="{{ route('stocktakes.items.update', ['stocktake' => $stocktake->id, 'item' => $item->id], false) }}"
                                                        aria-label="Cộng 1"
                                                    >+</button>
                                                </div>
                                                <div class="mt-1 small">
                                                    <input type="hidden" name="items[{{ $item->id }}][is_counted]" value="0">
                                                    <label class="mb-0">
                                                        <input
                                                            type="checkbox"
                                                            class="st-counted-check"
                                                            name="items[{{ $item->id }}][is_counted]"
                                                            value="1"
                                                            data-item-id="{{ $item->id }}"
                                                            data-update-url="{{ route('stocktakes.items.update', ['stocktake' => $stocktake->id, 'item' => $item->id], false) }}"
                                                            {{ $item->is_counted ? 'checked' : '' }}
                                                        > Đã đếm
                                                    </label>
                                                </div>
                                            @else
                                                @if($item->is_counted)
                                                    <strong class="h6 mb-0">{{ number_format($item->counted_quantity) }}</strong>
                                                @else
                                                    <span class="badge badge-secondary">Chưa đếm — không cân bằng</span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="text-right align-middle font-weight-bold st-cell-diff-qty {{ $item->difference_quantity > 0 ? 'text-success' : ($item->difference_quantity < 0 ? 'text-danger' : 'text-muted') }}" data-label="Chênh lệch">
                                            {{ $item->difference_quantity > 0 ? '+' . number_format($item->difference_quantity) : number_format($item->difference_quantity) }}
                                        </td>
                                        @if($canViewCost)
                                            <td class="text-right align-middle st-cell-cost" data-label="Giá vốn">
                                                {{ format_currency($item->unit_cost) }}
                                            </td>
                                            <td class="text-right align-middle font-weight-bold st-cell-diff-val {{ $item->difference_value > 0 ? 'text-success' : ($item->difference_value < 0 ? 'text-danger' : 'text-muted') }}" data-label="Giá trị lệch">
                                                {{ $item->difference_value > 0 ? '+' . format_currency($item->difference_value) : format_currency($item->difference_value) }}
                                            </td>
                                        @endif
                                        @if($stocktake->isDraft())
                                            <td class="text-center align-middle" data-label="Thao tác">
                                                <button
                                                    type="button"
                                                    class="btn btn-outline-danger st-touch-btn st-remove-btn"
                                                    data-remove-url="{{ route('stocktakes.items.destroy', ['stocktake' => $stocktake->id, 'item' => $item->id], false) }}"
                                                    data-item-id="{{ $item->id }}"
                                                    title="Xóa dòng này"
                                                >
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr id="st-empty-row">
                                        <td colspan="{{ $tableColumnCount }}" class="text-center text-muted py-4">
                                            Chưa có mặt hàng nào trong phiếu. Hãy quét mã vạch hoặc chọn thêm sản phẩm ở trên.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@if($stocktake->isDraft())
@push('page_scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
    var canViewCost = @json($canViewCost);
    var vndFormatter = new Intl.NumberFormat('vi-VN');

    function formatVnd(amount) {
        var n = Math.round(Number(amount) || 0);
        var absFormatted = vndFormatter.format(Math.abs(n)) + ' ₫';
        if (n > 0) return '+' + absFormatted;
        if (n < 0) return '-' + absFormatted;
        return '0 ₫';
    }

    function formatCostVnd(amount) {
        return vndFormatter.format(Math.round(Number(amount) || 0)) + ' ₫';
    }

    function formatSignedInt(n) {
        var val = Math.round(Number(n) || 0);
        return val > 0 ? '+' + vndFormatter.format(val) : vndFormatter.format(val);
    }

    function applySignClass(el, val) {
        el.classList.remove('text-success', 'text-danger', 'text-muted');
        if (val > 0) el.classList.add('text-success');
        else if (val < 0) el.classList.add('text-danger');
        else el.classList.add('text-muted');
    }

    function updateHeaderSummary(header) {
        if (!header) return;
        var elItems = document.getElementById('st-total-items');
        var elQty = document.getElementById('st-total-diff-qty');
        var elVal = document.getElementById('st-total-diff-val');
        if (elItems) elItems.textContent = vndFormatter.format(header.total_items || 0);
        if (elQty) {
            elQty.textContent = formatSignedInt(header.total_difference_qty || 0);
            applySignClass(elQty, header.total_difference_qty || 0);
        }
        if (elVal && typeof header.total_difference_value !== 'undefined') {
            elVal.textContent = formatVnd(header.total_difference_value || 0);
            applySignClass(elVal, header.total_difference_value || 0);
        }
    }

    function playShortBeep() {
        try {
            var AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            var ctx = new AudioCtx();
            var osc = ctx.createOscillator();
            var gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = 880;
            gain.gain.value = 0.08;
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            setTimeout(function () {
                osc.stop();
                ctx.close();
            }, 90);
        } catch (e) {}
    }

    var manualSelect = document.getElementById('st-manual-selector');
    var manualProdInput = document.getElementById('st-manual-product-id');
    var manualVarInput = document.getElementById('st-manual-variant-id');
    var manualSubmit = document.getElementById('st-manual-submit');

    if (manualSelect) {
        manualSelect.addEventListener('change', function () {
            var val = manualSelect.value || '';
            if (!val) {
                manualProdInput.value = '';
                manualVarInput.value = '';
                manualSubmit.disabled = true;
                return;
            }
            var parts = val.split(':');
            manualProdInput.value = parts[0] || '';
            manualVarInput.value = parts[1] || '';
            manualSubmit.disabled = !parts[0];
        });
    }

    function upsertRowDom(item) {
        var emptyRow = document.getElementById('st-empty-row');
        if (emptyRow) emptyRow.remove();

        var tbody = document.getElementById('st-items-tbody');
        var existingRow = document.getElementById('st-row-' + item.id);
        if (existingRow) {
            existingRow.dataset.sysQty = item.system_quantity;
            existingRow.dataset.counted = item.is_counted ? '1' : '0';
            existingRow.querySelector('.st-cell-sys').textContent = vndFormatter.format(item.system_quantity);
            var input = existingRow.querySelector('.st-counted-input');
            if (input) input.value = item.is_counted ? item.counted_quantity : '';
            var check = existingRow.querySelector('.st-counted-check');
            if (check) check.checked = !!item.is_counted;
            var diffQtyCell = existingRow.querySelector('.st-cell-diff-qty');
            diffQtyCell.textContent = formatSignedInt(item.difference_quantity);
            applySignClass(diffQtyCell, item.difference_quantity);
            var costCell = existingRow.querySelector('.st-cell-cost');
            if (costCell && typeof item.unit_cost !== 'undefined') costCell.textContent = formatCostVnd(item.unit_cost);
            var diffValCell = existingRow.querySelector('.st-cell-diff-val');
            if (diffValCell && typeof item.difference_value !== 'undefined') {
                diffValCell.textContent = formatVnd(item.difference_value);
                applySignClass(diffValCell, item.difference_value);
            }
            existingRow.classList.remove('st-highlight-row');
            void existingRow.offsetWidth;
            existingRow.classList.add('st-highlight-row');
            return;
        }

        var tr = document.createElement('tr');
        tr.id = 'st-row-' + item.id;
        tr.dataset.itemId = item.id;
        tr.dataset.sysQty = item.system_quantity;
        tr.dataset.counted = item.is_counted ? '1' : '0';
        var variantBadge = item.variant_label ? ' <span class="badge badge-info">' + escapeHtml(item.variant_label) + '</span>' : '';
        var diffClass = item.difference_quantity > 0 ? 'text-success' : (item.difference_quantity < 0 ? 'text-danger' : 'text-muted');

        tr.innerHTML =
            '<td data-label="Sản phẩm">' +
                '<div>' +
                    '<div class="font-weight-bold">' + escapeHtml(item.product_name) + variantBadge + '</div>' +
                    '<div class="small text-muted">Mã: ' + escapeHtml(item.product_code || '—') + ' | ĐVT: ' + escapeHtml(item.unit_name || 'Cái') + '</div>' +
                '</div>' +
            '</td>' +
            '<td class="text-right align-middle font-weight-bold st-cell-sys" data-label="Tồn hệ thống">' + vndFormatter.format(item.system_quantity) + '</td>' +
            '<td class="text-center align-middle" data-label="Thực đếm">' +
                '<div class="d-inline-flex align-items-center" style="gap: 4px;">' +
                    '<button type="button" class="btn btn-outline-secondary st-touch-btn st-step-btn" data-delta="-1" data-item-id="' + item.id + '" data-update-url="' + item.update_url + '">-</button>' +
                    '<input type="number" min="0" step="1" name="items[' + item.id + '][counted_quantity]" value="' + (item.is_counted ? item.counted_quantity : '') + '" placeholder="Chưa đếm" class="form-control st-touch-input st-counted-input" data-item-id="' + item.id + '" data-update-url="' + item.update_url + '">' +
                    '<button type="button" class="btn btn-outline-primary st-touch-btn st-step-btn" data-delta="1" data-item-id="' + item.id + '" data-update-url="' + item.update_url + '">+</button>' +
                '</div>' +
                '<div class="mt-1 small">' +
                    '<input type="hidden" name="items[' + item.id + '][is_counted]" value="0">' +
                    '<label class="mb-0"><input type="checkbox" class="st-counted-check" name="items[' + item.id + '][is_counted]" value="1" data-item-id="' + item.id + '" data-update-url="' + item.update_url + '"' + (item.is_counted ? ' checked' : '') + '> Đã đếm</label>' +
                '</div>' +
            '</td>' +
            '<td class="text-right align-middle font-weight-bold st-cell-diff-qty ' + diffClass + '" data-label="Chênh lệch">' + formatSignedInt(item.difference_quantity) + '</td>' +
            (canViewCost
                ? '<td class="text-right align-middle st-cell-cost" data-label="Giá vốn">' + formatCostVnd(item.unit_cost) + '</td>' +
                  '<td class="text-right align-middle font-weight-bold st-cell-diff-val ' + diffClass + '" data-label="Giá trị lệch">' + formatVnd(item.difference_value) + '</td>'
                : '') +
            '<td class="text-center align-middle" data-label="Thao tác">' +
                '<button type="button" class="btn btn-outline-danger st-touch-btn st-remove-btn" data-remove-url="' + item.remove_url + '" data-item-id="' + item.id + '"><i class="bi bi-trash"></i></button>' +
            '</td>';

        tbody.prepend(tr);
        tr.classList.add('st-highlight-row');
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function showScanFeedback(msg, isError) {
        var fb = document.getElementById('st-scan-feedback');
        if (!fb) return;
        fb.style.display = '';
        fb.className = 'mt-2 small font-weight-bold ' + (isError ? 'text-danger' : 'text-success');
        fb.textContent = msg;
    }

    async function sendScanCode(code) {
        var trimmed = String(code || '').trim();
        if (!trimmed) return;
        var scanForm = document.getElementById('st-scan-form');
        try {
            var res = await fetch(scanForm.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ code: trimmed, step: 1 })
            });
            var data = await res.json();
            if (!res.ok) {
                var errMsg = (data && data.errors && Object.values(data.errors)[0]) ? Object.values(data.errors)[0][0] : (data.message || 'Không tìm thấy mã sản phẩm.');
                showScanFeedback(errMsg, true);
                return;
            }
            playShortBeep();
            upsertRowDom(data.item);
            updateHeaderSummary(data.stocktake);
            showScanFeedback(data.message || 'Đã cộng +1 thành công.', false);
        } catch (err) {
            showScanFeedback('Lỗi kết nối khi quét mã. Vui lòng thử lại.', true);
        }
    }

    var scanFormEl = document.getElementById('st-scan-form');
    var scanInputEl = document.getElementById('st-scan-input');
    if (scanFormEl && scanInputEl) {
        scanFormEl.addEventListener('submit', function (e) {
            e.preventDefault();
            var val = scanInputEl.value;
            scanInputEl.value = '';
            scanInputEl.focus();
            sendScanCode(val);
        });
    }

    async function pushCountUpdate(url, nextCount, isCounted) {
        try {
            var res = await fetch(url, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ counted_quantity: Math.max(0, nextCount), is_counted: isCounted !== false })
            });
            var data = await res.json();
            if (res.ok && data.item) {
                upsertRowDom(data.item);
                updateHeaderSummary(data.stocktake);
            }
        } catch (err) {}
    }

    var tbodyEl = document.getElementById('st-items-tbody');
    if (tbodyEl) {
        tbodyEl.addEventListener('click', async function (e) {
            var stepBtn = e.target.closest('.st-step-btn');
            if (stepBtn) {
                var row = document.getElementById('st-row-' + stepBtn.dataset.itemId);
                var input = row ? row.querySelector('.st-counted-input') : null;
                if (!input) return;
                var delta = parseInt(stepBtn.dataset.delta, 10) || 0;
                // An uncounted line starts counting from 0 (never from the prefilled system quantity).
                var nextVal = Math.max(0, (parseInt(input.value, 10) || 0) + delta);
                input.value = nextVal;
                pushCountUpdate(stepBtn.dataset.updateUrl, nextVal, true);
                return;
            }

            var removeBtn = e.target.closest('.st-remove-btn');
            if (removeBtn) {
                if (!confirm('Xóa dòng sản phẩm này khỏi phiếu kiểm kho?')) return;
                try {
                    var res = await fetch(removeBtn.dataset.removeUrl, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    var data = await res.json();
                    if (res.ok) {
                        var tr = document.getElementById('st-row-' + removeBtn.dataset.itemId);
                        if (tr) tr.remove();
                        updateHeaderSummary(data.stocktake);
                    }
                } catch (err) {}
            }
        });

        tbodyEl.addEventListener('change', function (e) {
            if (e.target.classList.contains('st-counted-input')) {
                if (String(e.target.value).trim() === '') return;
                var nextVal = Math.max(0, parseInt(e.target.value, 10) || 0);
                e.target.value = nextVal;
                pushCountUpdate(e.target.dataset.updateUrl, nextVal, true);
            }
            if (e.target.classList.contains('st-counted-check')) {
                var rowEl = document.getElementById('st-row-' + e.target.dataset.itemId);
                var countInput = rowEl ? rowEl.querySelector('.st-counted-input') : null;
                var rawVal = countInput ? String(countInput.value).trim() : '';
                var sysQty = rowEl ? (parseInt(rowEl.dataset.sysQty, 10) || 0) : 0;
                // Ticking "Đã đếm" on an empty line confirms the shown system quantity as the physical count.
                var countVal = rawVal === '' ? sysQty : Math.max(0, parseInt(rawVal, 10) || 0);
                pushCountUpdate(e.target.dataset.updateUrl, countVal, e.target.checked);
            }
        });
    }

    // Camera scanner using @zxing/browser loaded via window.loadZxingBrowser()
    var openCamBtn = document.getElementById('st-open-camera-btn');
    var closeCamBtn = document.getElementById('st-close-camera-btn');
    var camBox = document.getElementById('st-camera-box');
    var camVideo = document.getElementById('st-camera-video');
    var zxingControls = null;
    var lastScannedCode = '';
    var lastScannedTime = 0;

    function stopCamera() {
        if (zxingControls && typeof zxingControls.stop === 'function') {
            try { zxingControls.stop(); } catch (e) {}
            zxingControls = null;
        }
        if (camVideo && camVideo.srcObject) {
            camVideo.srcObject.getTracks().forEach(function (t) { t.stop(); });
            camVideo.srcObject = null;
        }
        if (camBox) camBox.style.display = 'none';
    }

    if (openCamBtn && camBox && camVideo) {
        openCamBtn.addEventListener('click', async function () {
            camBox.style.display = '';
            try {
                if (typeof window.loadZxingBrowser !== 'function') {
                    showScanFeedback('Không thể khởi tạo trình đọc mã vạch camera.', true);
                    return;
                }
                var zxing = await window.loadZxingBrowser();
                var reader = new zxing.BrowserMultiFormatReader();
                zxingControls = await reader.decodeFromVideoDevice(undefined, camVideo, function (result) {
                    if (result) {
                        var text = result.getText();
                        var now = Date.now();
                        if (text === lastScannedCode && (now - lastScannedTime) < 1300) {
                            return;
                        }
                        lastScannedCode = text;
                        lastScannedTime = now;
                        sendScanCode(text);
                    }
                });
            } catch (err) {
                showScanFeedback('Không mở được camera điện thoại (cần quyền Camera / HTTPS hoặc localhost).', true);
                stopCamera();
            }
        });
    }

    if (closeCamBtn) {
        closeCamBtn.addEventListener('click', stopCamera);
    }
});
</script>
@endpush
@endif
