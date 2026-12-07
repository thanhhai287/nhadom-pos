@php
    $existingExtraUnits = [];
    $baseDefaultSale = true;
    $baseDefaultPurchase = true;

    if (old('units') && is_array(old('units'))) {
        foreach (old('units') as $oldRow) {
            if (!empty($oldRow['is_base'])) {
                $baseDefaultSale = !empty($oldRow['is_default_sale']);
                $baseDefaultPurchase = !empty($oldRow['is_default_purchase']);
            } else {
                $existingExtraUnits[] = [
                    'id' => $oldRow['id'] ?? '',
                    'unit_name' => $oldRow['unit_name'] ?? '',
                    'ratio' => $oldRow['ratio'] ?? 1,
                    'price' => $oldRow['price'] ?? 0,
                    'barcode' => $oldRow['barcode'] ?? '',
                    'is_default_sale' => !empty($oldRow['is_default_sale']),
                    'is_default_purchase' => !empty($oldRow['is_default_purchase']),
                ];
            }
        }
    } elseif (isset($product) && $product->relationLoaded('units')) {
        foreach ($product->units as $unitRow) {
            if ((int) $unitRow->ratio === 1 && empty($existingExtraUnits) && $unitRow->unit_name === ($product->product_unit ?: 'Cái')) {
                $baseDefaultSale = (bool) $unitRow->is_default_sale;
                $baseDefaultPurchase = (bool) $unitRow->is_default_purchase;
            } elseif ((int) $unitRow->ratio === 1 && $product->units->where('ratio', 1)->first()?->id === $unitRow->id) {
                $baseDefaultSale = (bool) $unitRow->is_default_sale;
                $baseDefaultPurchase = (bool) $unitRow->is_default_purchase;
            } else {
                $existingExtraUnits[] = [
                    'id' => $unitRow->id,
                    'unit_name' => $unitRow->unit_name,
                    'ratio' => (int) $unitRow->ratio,
                    'price' => (int) round($unitRow->price),
                    'barcode' => $unitRow->barcode ?? '',
                    'is_default_sale' => (bool) $unitRow->is_default_sale,
                    'is_default_purchase' => (bool) $unitRow->is_default_purchase,
                ];
            }
        }
    }
@endphp

<div class="card mt-3">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
        <div>
            <strong>Đơn vị quy đổi (Lon / Lốc / Thùng...)</strong>
            <div class="small text-muted">
                Tồn kho được quản lý theo đơn vị cơ bản (hệ số 1). Khi bán hoặc nhập theo đơn vị lớn, tồn kho tự động nhân hệ số quy đổi.
            </div>
        </div>
        <button type="button" id="btn-add-product-unit" class="btn btn-sm btn-outline-primary mt-2 mt-md-0">
            <i class="bi bi-plus-circle"></i> Thêm đơn vị quy đổi
        </button>
    </div>
    <div class="card-body p-0">
        <input type="hidden" name="units_submitted" value="1">
        <div class="table-responsive">
            <table class="table table-bordered mb-0" id="product-units-table">
                <thead class="thead-light">
                    <tr>
                        <th style="min-width: 150px;">Tên đơn vị <span class="text-danger">*</span></th>
                        <th style="width: 140px;">Hệ số quy đổi <span class="text-danger">*</span></th>
                        <th style="min-width: 150px;">Giá bán (₫) <span class="text-danger">*</span></th>
                        <th style="min-width: 180px;">Mã vạch riêng</th>
                        <th class="text-center" style="width: 120px;">Mặc định bán</th>
                        <th class="text-center" style="width: 120px;">Mặc định nhập</th>
                        <th class="text-center" style="width: 70px;">Xóa</th>
                    </tr>
                </thead>
                <tbody id="product-units-tbody">
                    <tr class="bg-light" data-base-unit-row="1">
                        <td class="align-middle">
                            <input type="hidden" name="units[0][is_base]" value="1">
                            <input type="text" id="base-unit-preview-name" name="units[0][unit_name]" class="form-control form-control-sm" readonly
                                   value="{{ old('product_unit', isset($product) ? ($product->product_unit ?: 'Cái') : 'Cái') }}">
                            <small class="text-muted">Đơn vị cơ bản</small>
                        </td>
                        <td class="align-middle">
                            <input type="number" name="units[0][ratio]" class="form-control form-control-sm" readonly value="1">
                        </td>
                        <td class="align-middle">
                            <input type="number" id="base-unit-preview-price" name="units[0][price]" class="form-control form-control-sm" readonly
                                   value="{{ old('product_price', isset($product) ? (int) round($product->product_price) : 0) }}">
                        </td>
                        <td class="align-middle">
                            <input type="text" id="base-unit-preview-barcode" name="units[0][barcode]" class="form-control form-control-sm" readonly
                                   value="{{ old('product_barcode', isset($product) ? ($product->product_barcode ?? '') : '') }}"
                                   placeholder="Theo mã vạch SP">
                        </td>
                        <td class="text-center align-middle">
                            <input type="checkbox" class="js-default-sale-chk" name="units[0][is_default_sale]" value="1" {{ $baseDefaultSale ? 'checked' : '' }}>
                        </td>
                        <td class="text-center align-middle">
                            <input type="checkbox" class="js-default-purchase-chk" name="units[0][is_default_purchase]" value="1" {{ $baseDefaultPurchase ? 'checked' : '' }}>
                        </td>
                        <td class="text-center align-middle text-muted">—</td>
                    </tr>

                    @foreach($existingExtraUnits as $idx => $uRow)
                        @php $rowIndex = $idx + 1; @endphp
                        <tr class="js-extra-unit-row">
                            <td class="align-middle">
                                @if(!empty($uRow['id']))
                                    <input type="hidden" name="units[{{ $rowIndex }}][id]" value="{{ $uRow['id'] }}">
                                @endif
                                <input type="text" name="units[{{ $rowIndex }}][unit_name]" class="form-control form-control-sm" required
                                       placeholder="VD: Lốc, Thùng..." value="{{ $uRow['unit_name'] }}">
                            </td>
                            <td class="align-middle">
                                <input type="number" min="1" step="1" name="units[{{ $rowIndex }}][ratio]" class="form-control form-control-sm" required
                                       value="{{ $uRow['ratio'] }}">
                            </td>
                            <td class="align-middle">
                                <input type="number" min="0" step="1" name="units[{{ $rowIndex }}][price]" class="form-control form-control-sm" required
                                       value="{{ $uRow['price'] }}">
                            </td>
                            <td class="align-middle">
                                <input type="text" name="units[{{ $rowIndex }}][barcode]" class="form-control form-control-sm"
                                       placeholder="Mã vạch đơn vị..." value="{{ $uRow['barcode'] }}">
                            </td>
                            <td class="text-center align-middle">
                                <input type="checkbox" class="js-default-sale-chk" name="units[{{ $rowIndex }}][is_default_sale]" value="1"
                                       {{ !empty($uRow['is_default_sale']) ? 'checked' : '' }}>
                            </td>
                            <td class="text-center align-middle">
                                <input type="checkbox" class="js-default-purchase-chk" name="units[{{ $rowIndex }}][is_default_purchase]" value="1"
                                       {{ !empty($uRow['is_default_purchase']) ? 'checked' : '' }}>
                            </td>
                            <td class="text-center align-middle">
                                <button type="button" class="btn btn-sm btn-outline-danger js-remove-unit-row" title="Xóa đơn vị này">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

@push('page_scripts')
<script>
    (function () {
        var nextUnitIdx = {{ count($existingExtraUnits) + 1 }};

        function syncBaseUnitPreview() {
            var uName = $('#product_unit').val() || 'Cái';
            var uPrice = $('#product_price').val() || 0;
            var uBarcode = $('#product_barcode').val() || '';
            $('#base-unit-preview-name').val(uName);
            $('#base-unit-preview-price').val(uPrice);
            $('#base-unit-preview-barcode').val(uBarcode);
        }

        $(document).on('input change', '#product_unit, #product_price, #product_barcode', syncBaseUnitPreview);

        $(document).on('change', '.js-default-sale-chk', function () {
            if ($(this).is(':checked')) {
                $('.js-default-sale-chk').not(this).prop('checked', false);
            } else if ($('.js-default-sale-chk:checked').length === 0) {
                $('tr[data-base-unit-row="1"] .js-default-sale-chk').prop('checked', true);
            }
        });

        $(document).on('change', '.js-default-purchase-chk', function () {
            if ($(this).is(':checked')) {
                $('.js-default-purchase-chk').not(this).prop('checked', false);
            } else if ($('.js-default-purchase-chk:checked').length === 0) {
                $('tr[data-base-unit-row="1"] .js-default-purchase-chk').prop('checked', true);
            }
        });

        $('#btn-add-product-unit').on('click', function () {
            var idx = nextUnitIdx++;
            var basePrice = parseInt($('#product_price').val(), 10) || 0;
            var suggestedRatio = 6;
            var suggestedPrice = basePrice > 0 ? basePrice * suggestedRatio : 0;

            var html = '<tr class="js-extra-unit-row">' +
                '<td class="align-middle">' +
                    '<input type="text" name="units[' + idx + '][unit_name]" class="form-control form-control-sm" required placeholder="VD: Lốc, Thùng...">' +
                '</td>' +
                '<td class="align-middle">' +
                    '<input type="number" min="1" step="1" name="units[' + idx + '][ratio]" class="form-control form-control-sm" required value="' + suggestedRatio + '">' +
                '</td>' +
                '<td class="align-middle">' +
                    '<input type="number" min="0" step="1" name="units[' + idx + '][price]" class="form-control form-control-sm" required value="' + suggestedPrice + '">' +
                '</td>' +
                '<td class="align-middle">' +
                    '<input type="text" name="units[' + idx + '][barcode]" class="form-control form-control-sm" placeholder="Mã vạch đơn vị...">' +
                '</td>' +
                '<td class="text-center align-middle">' +
                    '<input type="checkbox" class="js-default-sale-chk" name="units[' + idx + '][is_default_sale]" value="1">' +
                '</td>' +
                '<td class="text-center align-middle">' +
                    '<input type="checkbox" class="js-default-purchase-chk" name="units[' + idx + '][is_default_purchase]" value="1">' +
                '</td>' +
                '<td class="text-center align-middle">' +
                    '<button type="button" class="btn btn-sm btn-outline-danger js-remove-unit-row" title="Xóa đơn vị này"><i class="bi bi-trash"></i></button>' +
                '</td>' +
            '</tr>';

            $('#product-units-tbody').append(html);
        });

        $(document).on('click', '.js-remove-unit-row', function () {
            $(this).closest('tr').remove();
            if ($('.js-default-sale-chk:checked').length === 0) {
                $('tr[data-base-unit-row="1"] .js-default-sale-chk').prop('checked', true);
            }
            if ($('.js-default-purchase-chk:checked').length === 0) {
                $('tr[data-base-unit-row="1"] .js-default-purchase-chk').prop('checked', true);
            }
        });
    })();
</script>
@endpush
