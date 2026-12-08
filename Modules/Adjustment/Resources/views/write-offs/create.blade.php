@extends('layouts.app')

@section('title', 'Lập phiếu xuất hủy')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('write-offs.index') }}">Xuất hủy</a></li>
        <li class="breadcrumb-item active">Lập phiếu xuất hủy</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-5">
        @include('utils.alerts')

        <form action="{{ route('write-offs.store') }}" method="POST" id="wo-create-form">
            @csrf
            <div class="card mb-3">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">Thông tin phiếu xuất hủy hàng hóa</h5>
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="reason_category" class="font-weight-bold">Nhóm lý do xuất hủy <span class="text-danger">*</span></label>
                                <select name="reason_category" id="reason_category" class="form-control" required>
                                    @foreach($reasonCategories as $key => $label)
                                        <option value="{{ $key }}" {{ old('reason_category', 'damaged') === $key ? 'selected' : '' }}>
                                            {{ $label }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <div class="form-group">
                                <label for="reason" class="font-weight-bold">Lý do xuất hủy cụ thể <span class="text-danger">*</span></label>
                                <input type="text" name="reason" id="reason" value="{{ old('reason') }}" class="form-control" placeholder="VD: Sữa tươi quá hạn sử dụng đợt kiểm kệ sáng..." required>
                            </div>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="note" class="font-weight-bold">Ghi chú bổ sung</label>
                        <textarea name="note" id="note" rows="2" class="form-control" placeholder="Ghi chú biên bản hủy (nếu có)...">{{ old('note') }}</textarea>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                    <strong>Danh sách mặt hàng xuất hủy</strong>
                    <span class="text-muted small">Tồn kho sẽ được trừ ngay khi xác nhận lập phiếu</span>
                </div>
                <div class="card-body">
                    <div class="form-row align-items-end mb-3">
                        <div class="col-md-9 mb-2 mb-md-0">
                            <label for="wo-item-picker" class="small font-weight-bold">Chọn sản phẩm / biến thể cần xuất hủy</label>
                            <select id="wo-item-picker" class="form-control" style="min-height: 44px;">
                                <option value="">-- Tìm &amp; chọn sản phẩm --</option>
                                @php $canViewCost = auth()->user()?->can('view_cost_and_profit') ?? false; @endphp
                                @foreach($products as $prod)
                                    @if($prod->activeVariants->isNotEmpty())
                                        @foreach($prod->activeVariants as $var)
                                            @php
                                                $vCost = ((float) $var->cost) > 0 ? (int) round($var->cost) : (int) round($prod->product_cost);
                                            @endphp
                                            <option
                                                value="{{ $prod->id }}:{{ $var->id }}"
                                                data-product-id="{{ $prod->id }}"
                                                data-variant-id="{{ $var->id }}"
                                                data-name="{{ $prod->product_name }} ({{ $var->variant_label }})"
                                                data-code="{{ $var->sku }}"
                                                data-unit="{{ $prod->product_unit ?: 'Cái' }}"
                                                data-stock="{{ (int) $var->quantity }}"
                                                data-cost="{{ $canViewCost ? $vCost : 0 }}"
                                            >
                                                {{ $prod->product_name }} — {{ $var->variant_label }} ({{ $var->sku }}) | Tồn: {{ $var->quantity }}@if($canViewCost) | Giá vốn: {{ format_currency($vCost) }}@endif
                                            </option>
                                        @endforeach
                                    @else
                                        @php
                                            $pCost = (int) round($prod->product_cost);
                                        @endphp
                                        <option
                                            value="{{ $prod->id }}:0"
                                            data-product-id="{{ $prod->id }}"
                                            data-variant-id=""
                                            data-name="{{ $prod->product_name }}"
                                            data-code="{{ $prod->product_code ?: '—' }}"
                                            data-unit="{{ $prod->product_unit ?: 'Cái' }}"
                                            data-stock="{{ (int) $prod->product_quantity }}"
                                            data-cost="{{ $canViewCost ? $pCost : 0 }}"
                                        >
                                            {{ $prod->product_name }} ({{ $prod->product_code ?: '—' }}) | Tồn: {{ $prod->product_quantity }}@if($canViewCost) | Giá vốn: {{ format_currency($pCost) }}@endif
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="button" id="wo-add-line-btn" class="btn btn-outline-danger btn-block" style="min-height: 44px;">
                                <i class="bi bi-plus-lg"></i> Thêm vào danh sách hủy
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Sản phẩm</th>
                                    <th class="text-right">Tồn hiện tại</th>
                                    <th class="text-right">Giá vốn</th>
                                    <th class="text-center" style="width: 140px;">SL xuất hủy</th>
                                    <th class="text-right">Thành tiền hủy</th>
                                    <th>Ghi chú dòng</th>
                                    <th class="text-center">Xóa</th>
                                </tr>
                            </thead>
                            <tbody id="wo-lines-tbody">
                                <tr id="wo-empty-row">
                                    <td colspan="7" class="text-center text-muted py-4">Chưa có sản phẩm nào được chọn.</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="bg-light font-weight-bold">
                                    <td colspan="3" class="text-right">Tổng cộng xuất hủy:</td>
                                    <td class="text-center text-danger" id="wo-total-qty">0</td>
                                    <td class="text-right text-danger" id="wo-total-amount">{{ (auth()->user()?->can('view_cost_and_profit') ?? false) ? '0 ₫' : '—' }}</td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <a href="{{ route('write-offs.index') }}" class="btn btn-outline-secondary" style="min-height: 44px; display: inline-flex; align-items: center;">
                        Quay lại
                    </a>
                    <button type="submit" id="wo-submit-btn" class="btn btn-danger font-weight-bold" style="min-height: 44px;" onclick="return confirm('Xác nhận LẬP PHIẾU XUẤT HỦY? Tồn kho sẽ được trừ ngay lập tức.');">
                        <i class="bi bi-check2-circle mr-1"></i> Xác nhận xuất hủy &amp; trừ kho
                    </button>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('page_scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var picker = document.getElementById('wo-item-picker');
    var addBtn = document.getElementById('wo-add-line-btn');
    var tbody = document.getElementById('wo-lines-tbody');
    var totalQtyEl = document.getElementById('wo-total-qty');
    var totalAmtEl = document.getElementById('wo-total-amount');
    var vndFmt = new Intl.NumberFormat('vi-VN');
    var rowIdx = 0;
    var canViewCost = @json(auth()->user()?->can('view_cost_and_profit') ?? false);

    function fmtVnd(val) {
        if (!canViewCost) return '—';
        return vndFmt.format(Math.round(Number(val) || 0)) + ' ₫';
    }

    function escapeHtml(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function recomputeTotals() {
        var rows = tbody.querySelectorAll('tr.wo-line-row');
        var sumQty = 0;
        var sumAmt = 0;
        rows.forEach(function (tr) {
            var cost = parseInt(tr.dataset.cost, 10) || 0;
            var qtyInput = tr.querySelector('.wo-qty-input');
            var qty = Math.max(1, parseInt(qtyInput ? qtyInput.value : '1', 10) || 1);
            var sub = qty * cost;
            sumQty += qty;
            sumAmt += sub;
            var subCell = tr.querySelector('.wo-sub-cell');
            if (subCell) subCell.textContent = fmtVnd(sub);
        });
        totalQtyEl.textContent = vndFmt.format(sumQty);
        totalAmtEl.textContent = fmtVnd(sumAmt);
    }

    addBtn.addEventListener('click', function () {
        var opt = picker.options[picker.selectedIndex];
        if (!opt || !opt.value) return;

        var emptyRow = document.getElementById('wo-empty-row');
        if (emptyRow) emptyRow.remove();

        var existing = tbody.querySelector('tr.wo-line-row[data-key="' + opt.value + '"]');
        if (existing) {
            var qInput = existing.querySelector('.wo-qty-input');
            qInput.value = (parseInt(qInput.value, 10) || 1) + 1;
            recomputeTotals();
            return;
        }

        var idx = rowIdx++;
        var pId = opt.dataset.productId;
        var vId = opt.dataset.variantId || '';
        var cost = parseInt(opt.dataset.cost, 10) || 0;
        var stock = parseInt(opt.dataset.stock, 10) || 0;

        var tr = document.createElement('tr');
        tr.className = 'wo-line-row';
        tr.dataset.key = opt.value;
        tr.dataset.cost = cost;
        tr.innerHTML =
            '<td>' +
                '<div class="font-weight-bold">' + escapeHtml(opt.dataset.name) + '</div>' +
                '<div class="small text-muted">Mã: ' + escapeHtml(opt.dataset.code) + ' | ĐVT: ' + escapeHtml(opt.dataset.unit) + '</div>' +
                '<input type="hidden" name="items[' + idx + '][product_id]" value="' + pId + '">' +
                (vId ? '<input type="hidden" name="items[' + idx + '][variant_id]" value="' + vId + '">' : '') +
            '</td>' +
            '<td class="text-right align-middle">' + vndFmt.format(stock) + '</td>' +
            '<td class="text-right align-middle">' + fmtVnd(cost) + '</td>' +
            '<td class="text-center align-middle">' +
                '<input type="number" min="1" step="1" name="items[' + idx + '][quantity]" value="1" class="form-control text-center font-weight-bold wo-qty-input" required>' +
            '</td>' +
            '<td class="text-right align-middle font-weight-bold text-danger wo-sub-cell">' + fmtVnd(cost) + '</td>' +
            '<td class="align-middle">' +
                '<input type="text" name="items[' + idx + '][item_reason]" class="form-control form-control-sm" placeholder="Ghi chú riêng...">' +
            '</td>' +
            '<td class="text-center align-middle">' +
                '<button type="button" class="btn btn-sm btn-outline-danger wo-remove-row"><i class="bi bi-trash"></i></button>' +
            '</td>';

        tbody.appendChild(tr);
        picker.value = '';
        recomputeTotals();
    });

    tbody.addEventListener('input', function (e) {
        if (e.target.classList.contains('wo-qty-input')) {
            recomputeTotals();
        }
    });

    tbody.addEventListener('click', function (e) {
        var btn = e.target.closest('.wo-remove-row');
        if (btn) {
            var tr = btn.closest('tr');
            if (tr) tr.remove();
            recomputeTotals();
        }
    });
});
</script>
@endpush
