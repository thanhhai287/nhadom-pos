@extends('layouts.app')

@section('title', 'In tem mã vạch')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Sản phẩm</a></li>
        <li class="breadcrumb-item active">In tem mã vạch</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-5">
        @include('utils.alerts')

        <form action="{{ route('barcode.sheet') }}" method="POST" target="_blank" id="bc-print-form">
            @csrf
            <div class="card mb-3">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="bi bi-upc-scan mr-1"></i> Cấu hình mẫu in tem mã vạch</h5>
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="bc-columns" class="font-weight-bold">Mẫu bố cục số cột <span class="text-danger">*</span></label>
                                <select name="columns" id="bc-columns" class="form-control">
                                    <option value="2" {{ (int) old('columns', 2) === 2 ? 'selected' : '' }}>Mẫu cuộn 2 cột (2 tem / hàng)</option>
                                    <option value="3" {{ (int) old('columns') === 3 ? 'selected' : '' }}>Mẫu cuộn 3 cột (3 tem / hàng)</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-5">
                            <div class="form-group">
                                <label for="bc-paper-size" class="font-weight-bold">Khổ tem mã vạch <span class="text-danger">*</span></label>
                                <select name="paper_size" id="bc-paper-size" class="form-control">
                                    @foreach($paperSizes as $sizeKey => $spec)
                                        <option value="{{ $sizeKey }}" {{ old('paper_size', '35x22') === $sizeKey ? 'selected' : '' }}>
                                            {{ $spec['label'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="col-md-3 d-flex align-items-center">
                            <div class="custom-control custom-switch mt-3">
                                <input type="checkbox" class="custom-control-input" id="bc-autoprint" name="autoprint" value="1" checked>
                                <label class="custom-control-label font-weight-bold" for="bc-autoprint">Mở hộp thoại in ngay</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                    <strong>Chọn sản phẩm, biến thể hoặc đơn vị quy đổi cần in tem</strong>
                    <span class="small text-muted">Hỗ trợ mọi mã chữ &amp; số (Code 128 / EAN-13)</span>
                </div>
                <div class="card-body">
                    <div class="form-row align-items-end mb-3">
                        <div class="col-md-8 mb-2 mb-md-0">
                            <label for="bc-item-selector" class="small font-weight-bold">Tìm chọn mặt hàng</label>
                            <select id="bc-item-selector" class="form-control" style="min-height: 44px;">
                                <option value="">-- Chọn sản phẩm / biến thể / đơn vị tính --</option>
                                @foreach($products as $prod)
                                    @if($prod->activeVariants->isNotEmpty())
                                        @foreach($prod->activeVariants as $var)
                                            @php
                                                $vCode = $var->barcode ?: $var->sku;
                                                $vPrice = $var->getEffectivePrice($prod);
                                            @endphp
                                            <option
                                                value="p{{ $prod->id }}:v{{ $var->id }}:u0"
                                                data-product-id="{{ $prod->id }}"
                                                data-variant-id="{{ $var->id }}"
                                                data-unit-id=""
                                                data-label="{{ $prod->product_name }} — {{ $var->variant_label }}"
                                                data-code="{{ $vCode }}"
                                                data-price="{{ format_currency($vPrice) }}"
                                            >
                                                {{ $prod->product_name }} — {{ $var->variant_label }} [{{ $vCode }}] — {{ format_currency($vPrice) }}
                                            </option>
                                        @endforeach
                                    @else
                                        @php
                                            $baseCode = $prod->product_barcode ?: ($prod->product_code ?: ('SP' . $prod->id));
                                            $basePrice = $prod->getEffectivePrice();
                                        @endphp
                                        <option
                                            value="p{{ $prod->id }}:v0:u0"
                                            data-product-id="{{ $prod->id }}"
                                            data-variant-id=""
                                            data-unit-id=""
                                            data-label="{{ $prod->product_name }} ({{ $prod->product_unit ?: 'Cái' }})"
                                            data-code="{{ $baseCode }}"
                                            data-price="{{ format_currency($basePrice) }}"
                                        >
                                            {{ $prod->product_name }} ({{ $prod->product_unit ?: 'Cái' }}) [{{ $baseCode }}] — {{ format_currency($basePrice) }}
                                        </option>
                                        @foreach($prod->units->where('ratio', '>', 1) as $convUnit)
                                            @php
                                                $uCode = $convUnit->barcode ?: $baseCode;
                                                $uPrice = $prod->getEffectivePriceForUnit($convUnit);
                                            @endphp
                                            <option
                                                value="p{{ $prod->id }}:v0:u{{ $convUnit->id }}"
                                                data-product-id="{{ $prod->id }}"
                                                data-variant-id=""
                                                data-unit-id="{{ $convUnit->id }}"
                                                data-label="{{ $prod->product_name }} ({{ $convUnit->unit_name }} x{{ $convUnit->ratio }})"
                                                data-code="{{ $uCode }}"
                                                data-price="{{ format_currency($uPrice) }}"
                                            >
                                                {{ $prod->product_name }} — ĐVT: {{ $convUnit->unit_name }} (x{{ $convUnit->ratio }}) [{{ $uCode }}] — {{ format_currency($uPrice) }}
                                            </option>
                                        @endforeach
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 mb-2 mb-md-0">
                            <label for="bc-default-qty" class="small font-weight-bold">Số lượng tem</label>
                            <input type="number" id="bc-default-qty" min="1" max="500" value="10" class="form-control text-center font-weight-bold" style="min-height: 44px;">
                        </div>
                        <div class="col-md-2">
                            <button type="button" id="bc-add-btn" class="btn btn-outline-primary btn-block font-weight-bold" style="min-height: 44px;">
                                <i class="bi bi-plus-lg"></i> Thêm dòng
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mặt hàng in trên tem</th>
                                    <th>Chuỗi mã vạch</th>
                                    <th class="text-right">Giá bán in trên tem</th>
                                    <th class="text-center" style="width: 150px;">Số lượng tem</th>
                                    <th class="text-center" style="width: 80px;">Xóa</th>
                                </tr>
                            </thead>
                            <tbody id="bc-lines-tbody">
                                <tr id="bc-empty-row">
                                    <td colspan="5" class="text-center text-muted py-4">Chưa có sản phẩm nào trong danh sách in tem.</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="bg-light font-weight-bold">
                                    <td colspan="3" class="text-right">Tổng số tem sẽ in:</td>
                                    <td class="text-center text-primary" id="bc-total-labels">0</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-end">
                    <button type="submit" id="bc-submit-btn" class="btn btn-primary font-weight-bold px-4" style="min-height: 44px;" disabled>
                        <i class="bi bi-printer mr-1"></i> Xem bản in &amp; In tem mã vạch
                    </button>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('page_scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var selector = document.getElementById('bc-item-selector');
    var defaultQtyInput = document.getElementById('bc-default-qty');
    var addBtn = document.getElementById('bc-add-btn');
    var tbody = document.getElementById('bc-lines-tbody');
    var totalEl = document.getElementById('bc-total-labels');
    var submitBtn = document.getElementById('bc-submit-btn');
    var rowCounter = 0;

    function escapeHtml(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function refreshTotals() {
        var rows = tbody.querySelectorAll('tr.bc-line-row');
        var sum = 0;
        rows.forEach(function (tr) {
            var q = parseInt(tr.querySelector('.bc-qty-input').value, 10) || 0;
            sum += Math.max(0, q);
        });
        totalEl.textContent = sum;
        submitBtn.disabled = rows.length === 0 || sum <= 0;
    }

    addBtn.addEventListener('click', function () {
        var opt = selector.options[selector.selectedIndex];
        if (!opt || !opt.value) return;

        var emptyRow = document.getElementById('bc-empty-row');
        if (emptyRow) emptyRow.remove();

        var qty = Math.max(1, Math.min(500, parseInt(defaultQtyInput.value, 10) || 10));
        var existing = tbody.querySelector('tr.bc-line-row[data-key="' + opt.value + '"]');
        if (existing) {
            var qIn = existing.querySelector('.bc-qty-input');
            qIn.value = Math.min(500, (parseInt(qIn.value, 10) || 0) + qty);
            refreshTotals();
            return;
        }

        var idx = rowCounter++;
        var pId = opt.dataset.productId;
        var vId = opt.dataset.variantId || '';
        var uId = opt.dataset.unitId || '';

        var tr = document.createElement('tr');
        tr.className = 'bc-line-row';
        tr.dataset.key = opt.value;
        tr.innerHTML =
            '<td class="font-weight-bold align-middle">' +
                escapeHtml(opt.dataset.label) +
                '<input type="hidden" name="items[' + idx + '][product_id]" value="' + pId + '">' +
                (vId ? '<input type="hidden" name="items[' + idx + '][variant_id]" value="' + vId + '">' : '') +
                (uId ? '<input type="hidden" name="items[' + idx + '][product_unit_id]" value="' + uId + '">' : '') +
            '</td>' +
            '<td class="align-middle"><code>' + escapeHtml(opt.dataset.code) + '</code></td>' +
            '<td class="text-right align-middle font-weight-bold">' + escapeHtml(opt.dataset.price) + '</td>' +
            '<td class="text-center align-middle">' +
                '<input type="number" min="1" max="500" name="items[' + idx + '][quantity]" value="' + qty + '" class="form-control text-center font-weight-bold bc-qty-input" required>' +
            '</td>' +
            '<td class="text-center align-middle">' +
                '<button type="button" class="btn btn-sm btn-outline-danger bc-remove-btn"><i class="bi bi-trash"></i></button>' +
            '</td>';

        tbody.appendChild(tr);
        selector.value = '';
        refreshTotals();
    });

    tbody.addEventListener('input', function (e) {
        if (e.target.classList.contains('bc-qty-input')) {
            refreshTotals();
        }
    });

    tbody.addEventListener('click', function (e) {
        var btn = e.target.closest('.bc-remove-btn');
        if (btn) {
            var tr = btn.closest('tr');
            if (tr) tr.remove();
            refreshTotals();
        }
    });
});
</script>
@endpush
