@extends('layouts.app')

@section('title', $priceList ? 'Chỉnh sửa bảng giá' : 'Tạo bảng giá mới')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('price-lists.index') }}">Bảng giá &amp; Giá sỉ</a></li>
        <li class="breadcrumb-item active">{{ $priceList ? 'Chỉnh sửa' : 'Tạo mới' }}</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-5">
        @include('utils.alerts')

        <form action="{{ $priceList ? route('price-lists.update', $priceList->id) : route('price-lists.store') }}" method="POST">
            @csrf
            @if($priceList)
                @method('PATCH')
            @endif

            <div class="card mb-3">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">{{ $priceList ? 'Cập nhật bảng giá: ' . $priceList->name : 'Thông tin bảng giá mới' }}</h5>
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="col-md-5">
                            <div class="form-group">
                                <label for="pl-name" class="font-weight-bold">Tên bảng giá <span class="text-danger">*</span></label>
                                <input type="text" id="pl-name" name="name" class="form-control" required value="{{ old('name', $priceList?->name) }}" placeholder="VD: Bảng giá sỉ Đại lý Q4...">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="pl-group" class="font-weight-bold">Nhóm khách hàng áp dụng</label>
                                @php($selectedGroup = (int) old('customer_group_id', $priceList?->customer_group_id))
                                <select id="pl-group" name="customer_group_id" class="form-control">
                                    <option value="">-- Áp dụng cho mọi nhóm khách sỉ --</option>
                                    @foreach($customerGroups as $cg)
                                        <option value="{{ $cg->id }}" {{ $selectedGroup === (int) $cg->id ? 'selected' : '' }}>
                                            {{ $cg->name }} ({{ $cg->code }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label for="pl-priority" class="font-weight-bold">Độ ưu tiên (cao hơn ưu tiên trước)</label>
                                <input type="number" id="pl-priority" name="priority" min="0" class="form-control" value="{{ old('priority', $priceList?->priority ?? 10) }}">
                            </div>
                        </div>
                    </div>

                    <div class="form-row align-items-center">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="pl-starts" class="font-weight-bold">Hiệu lực từ ngày giờ</label>
                                <input type="datetime-local" id="pl-starts" name="starts_at" class="form-control" value="{{ old('starts_at', $priceList?->starts_at?->format('Y-m-d\TH:i')) }}">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="pl-ends" class="font-weight-bold">Hiệu lực đến ngày giờ</label>
                                <input type="datetime-local" id="pl-ends" name="ends_at" class="form-control" value="{{ old('ends_at', $priceList?->ends_at?->format('Y-m-d\TH:i')) }}">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <input type="hidden" name="is_active" value="0">
                            <div class="custom-control custom-switch mt-3">
                                <input type="checkbox" class="custom-control-input" id="pl-active" name="is_active" value="1" {{ old('is_active', $priceList ? $priceList->is_active : true) ? 'checked' : '' }}>
                                <label class="custom-control-label font-weight-bold" for="pl-active">Kích hoạt bảng giá</label>
                            </div>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="pl-note" class="font-weight-bold">Ghi chú</label>
                        <input type="text" id="pl-note" name="note" class="form-control" value="{{ old('note', $priceList?->note) }}" placeholder="Ghi chú điều kiện áp dụng...">
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                    <strong>Danh sách mặt hàng &amp; đơn giá sỉ trong bảng giá</strong>
                    <span class="small text-muted">Có thể thiết lập nhiều bậc số lượng tối thiểu (SL từ 1, từ 10, từ 50...)</span>
                </div>
                <div class="card-body">
                    <div class="form-row align-items-end mb-3">
                        <div class="col-md-6 mb-2 mb-md-0">
                            <label for="pl-prod-picker" class="small font-weight-bold">Chọn sản phẩm / biến thể / đơn vị tính</label>
                            <select id="pl-prod-picker" class="form-control">
                                <option value="">-- Tìm chọn mặt hàng --</option>
                                @foreach($products as $prod)
                                    @if($prod->activeVariants->isNotEmpty())
                                        @foreach($prod->activeVariants as $var)
                                            <option
                                                value="p{{ $prod->id }}:v{{ $var->id }}:u"
                                                data-product-id="{{ $prod->id }}"
                                                data-variant-id="{{ $var->id }}"
                                                data-unit-id=""
                                                data-label="{{ $prod->product_name }} — {{ $var->variant_label }}"
                                                data-retail="{{ (int) round($var->price) }}"
                                            >
                                                {{ $prod->product_name }} — {{ $var->variant_label }} (Giá lẻ: {{ format_currency($var->price) }})
                                            </option>
                                        @endforeach
                                    @else
                                        <option
                                            value="p{{ $prod->id }}:v:u"
                                            data-product-id="{{ $prod->id }}"
                                            data-variant-id=""
                                            data-unit-id=""
                                            data-label="{{ $prod->product_name }} ({{ $prod->product_unit ?: 'Cái' }})"
                                            data-retail="{{ (int) round($prod->product_price) }}"
                                        >
                                            {{ $prod->product_name }} ({{ $prod->product_unit ?: 'Cái' }}) — Giá lẻ: {{ format_currency($prod->product_price) }}
                                        </option>
                                        @foreach($prod->units->where('ratio', '>', 1) as $u)
                                            <option
                                                value="p{{ $prod->id }}:v:u{{ $u->id }}"
                                                data-product-id="{{ $prod->id }}"
                                                data-variant-id=""
                                                data-unit-id="{{ $u->id }}"
                                                data-label="{{ $prod->product_name }} (ĐVT: {{ $u->unit_name }} x{{ $u->ratio }})"
                                                data-retail="{{ (int) round($u->price) }}"
                                            >
                                                {{ $prod->product_name }} — ĐVT: {{ $u->unit_name }} (x{{ $u->ratio }}) — Giá lẻ: {{ format_currency($u->price) }}
                                            </option>
                                        @endforeach
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 mb-2 mb-md-0">
                            <label for="pl-min-qty" class="small font-weight-bold">SL tối thiểu</label>
                            <input type="number" id="pl-min-qty" min="1" value="1" class="form-control text-center">
                        </div>
                        <div class="col-md-2 mb-2 mb-md-0">
                            <label for="pl-price-val" class="small font-weight-bold">Đơn giá sỉ (VND)</label>
                            <input type="number" id="pl-price-val" min="0" step="100" class="form-control text-right" placeholder="VD: 20000">
                        </div>
                        <div class="col-md-2">
                            <button type="button" id="pl-add-row-btn" class="btn btn-outline-primary btn-block font-weight-bold">
                                <i class="bi bi-plus-lg"></i> Thêm dòng
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mặt hàng áp dụng</th>
                                    <th class="text-center" style="width: 150px;">SL tối thiểu</th>
                                    <th class="text-right" style="width: 220px;">Đơn giá bảng giá (VND)</th>
                                    <th class="text-center" style="width: 80px;">Xóa</th>
                                </tr>
                            </thead>
                            <tbody id="pl-items-tbody">
                                @if($priceList && $priceList->items->isNotEmpty())
                                    @foreach($priceList->items as $idx => $item)
                                        <tr class="pl-item-row">
                                            <td class="align-middle font-weight-bold">
                                                {{ $item->product?->product_name ?? ('SP #' . $item->product_id) }}
                                                @if($item->variant)
                                                    <span class="badge badge-info">{{ $item->variant->variant_label }}</span>
                                                @endif
                                                @if($item->unit)
                                                    <span class="badge badge-secondary">ĐVT: {{ $item->unit->unit_name }}</span>
                                                @endif
                                                <input type="hidden" name="items[{{ $idx }}][product_id]" value="{{ $item->product_id }}">
                                                @if($item->variant_id)
                                                    <input type="hidden" name="items[{{ $idx }}][variant_id]" value="{{ $item->variant_id }}">
                                                @endif
                                                @if($item->product_unit_id)
                                                    <input type="hidden" name="items[{{ $idx }}][product_unit_id]" value="{{ $item->product_unit_id }}">
                                                @endif
                                            </td>
                                            <td class="align-middle">
                                                <input type="number" min="1" name="items[{{ $idx }}][min_quantity]" value="{{ $item->min_quantity }}" class="form-control text-center" required>
                                            </td>
                                            <td class="align-middle">
                                                <input type="number" min="0" name="items[{{ $idx }}][price]" value="{{ (int) round($item->price) }}" class="form-control text-right font-weight-bold" required>
                                            </td>
                                            <td class="text-center align-middle">
                                                <button type="button" class="btn btn-sm btn-outline-danger pl-remove-row"><i class="bi bi-trash"></i></button>
                                            </td>
                                        </tr>
                                    @endforeach
                                @else
                                    <tr id="pl-empty-row">
                                        <td colspan="4" class="text-center text-muted py-4">Chưa có mặt hàng nào trong bảng giá.</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <a href="{{ route('price-lists.index') }}" class="btn btn-outline-secondary">Quay lại</a>
                    @can('manage_price_lists')
                        <button type="submit" class="btn btn-primary font-weight-bold px-4">
                            <i class="bi bi-check2-circle mr-1"></i> Lưu bảng giá
                        </button>
                    @endcan
                </div>
            </div>
        </form>
    </div>
@endsection

@push('page_scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var picker = document.getElementById('pl-prod-picker');
    var minQtyInput = document.getElementById('pl-min-qty');
    var priceInput = document.getElementById('pl-price-val');
    var addBtn = document.getElementById('pl-add-row-btn');
    var tbody = document.getElementById('pl-items-tbody');
    var nextIdx = {{ $priceList ? $priceList->items->count() : 0 }};

    picker.addEventListener('change', function () {
        var opt = picker.options[picker.selectedIndex];
        if (opt && opt.dataset.retail && !priceInput.value) {
            priceInput.value = opt.dataset.retail;
        }
    });

    function escapeHtml(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    addBtn.addEventListener('click', function () {
        var opt = picker.options[picker.selectedIndex];
        if (!opt || !opt.value) return;

        var emptyRow = document.getElementById('pl-empty-row');
        if (emptyRow) emptyRow.remove();

        var idx = nextIdx++;
        var pId = opt.dataset.productId;
        var vId = opt.dataset.variantId || '';
        var uId = opt.dataset.unitId || '';
        var minQ = Math.max(1, parseInt(minQtyInput.value, 10) || 1);
        var pr = Math.max(0, parseInt(priceInput.value || opt.dataset.retail || '0', 10) || 0);

        var tr = document.createElement('tr');
        tr.className = 'pl-item-row';
        tr.innerHTML =
            '<td class="align-middle font-weight-bold">' +
                escapeHtml(opt.dataset.label) +
                '<input type="hidden" name="items[' + idx + '][product_id]" value="' + pId + '">' +
                (vId ? '<input type="hidden" name="items[' + idx + '][variant_id]" value="' + vId + '">' : '') +
                (uId ? '<input type="hidden" name="items[' + idx + '][product_unit_id]" value="' + uId + '">' : '') +
            '</td>' +
            '<td class="align-middle">' +
                '<input type="number" min="1" name="items[' + idx + '][min_quantity]" value="' + minQ + '" class="form-control text-center" required>' +
            '</td>' +
            '<td class="align-middle">' +
                '<input type="number" min="0" name="items[' + idx + '][price]" value="' + pr + '" class="form-control text-right font-weight-bold" required>' +
            '</td>' +
            '<td class="text-center align-middle">' +
                '<button type="button" class="btn btn-sm btn-outline-danger pl-remove-row"><i class="bi bi-trash"></i></button>' +
            '</td>';

        tbody.appendChild(tr);
        picker.value = '';
        priceInput.value = '';
        minQtyInput.value = 1;
    });

    tbody.addEventListener('click', function (e) {
        var btn = e.target.closest('.pl-remove-row');
        if (btn) {
            var tr = btn.closest('tr');
            if (tr) tr.remove();
        }
    });
});
</script>
@endpush
