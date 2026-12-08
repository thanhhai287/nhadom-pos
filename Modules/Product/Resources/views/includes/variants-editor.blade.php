@php
    $initialHasVariants = false;
    $initialAttributes = [];
    $initialVariants = [];

    if (old('variants') !== null || old('variant_attributes') !== null) {
        $initialHasVariants = (bool) old('has_variants', !empty(old('variants')));
        foreach ((array) old('variant_attributes', []) as $attrItem) {
            if (!is_array($attrItem)) {
                continue;
            }
            $vals = $attrItem['values'] ?? '';
            if (is_array($vals)) {
                $vals = implode(', ', $vals);
            }
            $initialAttributes[] = [
                'name' => $attrItem['name'] ?? '',
                'values' => (string) $vals,
            ];
        }
        foreach ((array) old('variants', []) as $vItem) {
            if (!is_array($vItem)) {
                continue;
            }
            $attrsVal = $vItem['attributes'] ?? [];
            if (is_array($attrsVal)) {
                $attrsJson = json_encode($attrsVal, JSON_UNESCAPED_UNICODE);
            } else {
                $attrsJson = (string) $attrsVal;
            }
            $initialVariants[] = [
                'id' => $vItem['id'] ?? '',
                'variant_label' => $vItem['variant_label'] ?? '',
                'sku' => $vItem['sku'] ?? '',
                'barcode' => $vItem['barcode'] ?? '',
                'cost' => $vItem['cost'] ?? 0,
                'price' => $vItem['price'] ?? 0,
                'quantity' => $vItem['quantity'] ?? 0,
                'is_active' => !empty($vItem['is_active']),
                'attributes_json' => $attrsJson,
            ];
        }
    } elseif (isset($product)) {
        if ($product->relationLoaded('productAttributes') && $product->productAttributes->isNotEmpty()) {
            foreach ($product->productAttributes as $attrModel) {
                $initialAttributes[] = [
                    'name' => $attrModel->name,
                    'values' => $attrModel->values->pluck('value')->implode(', '),
                ];
            }
        }
        if ($product->relationLoaded('variants') && $product->variants->isNotEmpty()) {
            $initialHasVariants = true;
            foreach ($product->variants as $vModel) {
                $initialVariants[] = [
                    'id' => $vModel->id,
                    'variant_label' => $vModel->variant_label,
                    'sku' => $vModel->sku,
                    'barcode' => $vModel->barcode ?? '',
                    'cost' => (int) round($vModel->cost),
                    'price' => (int) round($vModel->price),
                    'quantity' => (int) $vModel->quantity,
                    'is_active' => (bool) $vModel->is_active,
                    'attributes_json' => json_encode($vModel->getAttribute('attributes') ?: [], JSON_UNESCAPED_UNICODE),
                ];
            }
        }
    }

    if (empty($initialAttributes)) {
        $initialAttributes = [
            ['name' => 'Màu sắc', 'values' => ''],
            ['name' => 'Size', 'values' => ''],
        ];
    }
@endphp

<div class="card mt-3">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
        <div>
            <strong>Biến thể sản phẩm (Thuộc tính Màu sắc, Size...)</strong>
            <div class="small text-muted">
                Khi bật biến thể, tồn kho được quản lý theo từng tổ hợp và tổng tồn sản phẩm cha tự động bằng tổng tồn các biến thể.
            </div>
        </div>
        <div class="custom-control custom-switch mt-2 mt-md-0">
            <input type="hidden" name="variants_submitted" value="1">
            <input type="checkbox" class="custom-control-input" id="has_variants_switch" name="has_variants" value="1"
                   {{ $initialHasVariants ? 'checked' : '' }}>
            <label class="custom-control-label font-weight-bold" for="has_variants_switch">Sản phẩm có biến thể</label>
        </div>
    </div>

    <div class="card-body {{ $initialHasVariants ? '' : 'd-none' }}" id="variants-editor-panel">
        <div class="mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="font-weight-bold mb-0">1. Khai báo thuộc tính & giá trị</label>
                <div>
                    <button type="button" id="btn-add-variant-attr" class="btn btn-sm btn-outline-secondary mr-1">
                        <i class="bi bi-plus"></i> Thêm thuộc tính
                    </button>
                    <button type="button" id="btn-generate-variants" class="btn btn-sm btn-primary">
                        <i class="bi bi-magic"></i> Sinh tự động mọi tổ hợp
                    </button>
                </div>
            </div>

            <div id="variant-attributes-container">
                @foreach($initialAttributes as $aIdx => $aRow)
                    <div class="form-row align-items-center mb-2 js-variant-attr-row">
                        <div class="col-md-4 mb-1 mb-md-0">
                            <input type="text" class="form-control form-control-sm js-attr-name"
                                   name="variant_attributes[{{ $aIdx }}][name]"
                                   placeholder="Tên thuộc tính (VD: Màu sắc, Size)"
                                   value="{{ $aRow['name'] }}">
                        </div>
                        <div class="col-md-7 mb-1 mb-md-0">
                            <input type="text" class="form-control form-control-sm js-attr-values"
                                   name="variant_attributes[{{ $aIdx }}][values]"
                                   placeholder="Các giá trị cách nhau dấu phẩy (VD: Đỏ, Xanh, Đen)"
                                   value="{{ $aRow['values'] }}">
                        </div>
                        <div class="col-md-1 text-right">
                            <button type="button" class="btn btn-sm btn-outline-danger js-remove-attr-row" title="Xóa thuộc tính">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <hr>

        <div class="mb-3 bg-light border rounded p-2">
            <div class="small font-weight-bold mb-2">2. Thiết lập nhanh hàng loạt cho danh sách biến thể</div>
            <div class="form-row align-items-end">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small mb-1">Tiền tố SKU</label>
                    <div class="input-group input-group-sm">
                        <input type="text" id="bulk-sku-prefix" class="form-control" placeholder="VD: AO-POLO">
                        <div class="input-group-append">
                            <button type="button" id="btn-bulk-apply-sku" class="btn btn-outline-primary">Đánh SKU</button>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small mb-1">Tiền tố Barcode</label>
                    <div class="input-group input-group-sm">
                        <input type="text" id="bulk-barcode-prefix" class="form-control" placeholder="VD: 893888">
                        <div class="input-group-append">
                            <button type="button" id="btn-bulk-apply-barcode" class="btn btn-outline-primary">Đánh mã</button>
                        </div>
                    </div>
                </div>
                @can('view_cost_and_profit')
                    <div class="col-md-3 mb-2 mb-md-0">
                        <label class="small mb-1">Giá vốn đồng loạt (₫)</label>
                        <div class="input-group input-group-sm">
                            <input type="number" min="0" id="bulk-variant-cost" class="form-control" placeholder="Giá vốn...">
                            <div class="input-group-append">
                                <button type="button" id="btn-bulk-apply-cost" class="btn btn-outline-primary">Áp vốn</button>
                            </div>
                        </div>
                    </div>
                @endcan
                <div class="@can('view_cost_and_profit') col-md-3 @else col-md-6 @endcan">
                    <label class="small mb-1">Giá bán đồng loạt (₫)</label>
                    <div class="input-group input-group-sm">
                        <input type="number" min="0" id="bulk-variant-price" class="form-control" placeholder="Giá bán...">
                        <div class="input-group-append">
                            <button type="button" id="btn-bulk-apply-price" class="btn btn-outline-primary">Áp giá</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-sm mb-0" id="product-variants-table">
                <thead class="thead-light">
                    <tr>
                        <th style="min-width: 150px;">Tổ hợp biến thể</th>
                        <th style="min-width: 150px;">Mã SKU <span class="text-danger">*</span></th>
                        <th style="min-width: 150px;">Mã vạch (Barcode)</th>
                        @can('view_cost_and_profit')
                            <th style="width: 130px;">Giá vốn (₫)</th>
                        @endcan
                        <th style="width: 130px;">Giá bán (₫)</th>
                        <th style="width: 110px;">Tồn kho</th>
                        <th class="text-center" style="width: 85px;">Đang bán</th>
                        <th class="text-center" style="width: 60px;">Xóa</th>
                    </tr>
                </thead>
                <tbody id="product-variants-tbody">
                    @foreach($initialVariants as $vIdx => $vRow)
                        <tr class="js-variant-row" data-variant-slug="{{ \Illuminate\Support\Str::slug($vRow['variant_label'], '-') }}">
                            <td class="align-middle">
                                @if(!empty($vRow['id']))
                                    <input type="hidden" name="variants[{{ $vIdx }}][id]" value="{{ $vRow['id'] }}">
                                @endif
                                <input type="hidden" class="js-variant-attrs-json" name="variants[{{ $vIdx }}][attributes]" value="{{ $vRow['attributes_json'] }}">
                                <input type="text" class="form-control form-control-sm js-variant-label" name="variants[{{ $vIdx }}][variant_label]" required value="{{ $vRow['variant_label'] }}">
                            </td>
                            <td class="align-middle">
                                <input type="text" class="form-control form-control-sm js-variant-sku" name="variants[{{ $vIdx }}][sku]" required value="{{ $vRow['sku'] }}">
                            </td>
                            <td class="align-middle">
                                <input type="text" class="form-control form-control-sm js-variant-barcode" name="variants[{{ $vIdx }}][barcode]" value="{{ $vRow['barcode'] }}" placeholder="Tùy chọn">
                            </td>
                            @can('view_cost_and_profit')
                                <td class="align-middle">
                                    <input type="number" min="0" step="1" class="form-control form-control-sm js-variant-cost" name="variants[{{ $vIdx }}][cost]" required value="{{ $vRow['cost'] }}">
                                </td>
                            @endcan
                            <td class="align-middle">
                                <input type="number" min="0" step="1" class="form-control form-control-sm js-variant-price" name="variants[{{ $vIdx }}][price]" required value="{{ $vRow['price'] }}">
                            </td>
                            <td class="align-middle">
                                <input type="number" min="0" step="1" class="form-control form-control-sm js-variant-qty" name="variants[{{ $vIdx }}][quantity]" value="{{ $vRow['quantity'] }}" @if(!empty($vRow['id'])) readonly title="Tồn kho biến thể đã có chỉ thay đổi qua Điều chỉnh kho / Kiểm kho" @endif>
                            </td>
                            <td class="text-center align-middle">
                                <input type="hidden" name="variants[{{ $vIdx }}][is_active]" value="0">
                                <input type="checkbox" name="variants[{{ $vIdx }}][is_active]" value="1" {{ $vRow['is_active'] ? 'checked' : '' }}>
                            </td>
                            <td class="text-center align-middle">
                                <button type="button" class="btn btn-sm btn-outline-danger js-remove-variant-row" title="Xóa biến thể">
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
        var canViewCost = @json(auth()->check() && auth()->user()->can('view_cost_and_profit'));
        var nextAttrIdx = {{ count($initialAttributes) }};
        var nextVarIdx = {{ count($initialVariants) }};

        function slugifySegment(str) {
            return String(str || '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/đ/g, 'd')
                .replace(/Đ/g, 'D')
                .replace(/[^A-Za-z0-9]+/g, '')
                .toUpperCase();
        }

        function setVariantsInputsDisabled(disabled) {
            $('#variants-editor-panel').find('input, select, textarea, button').prop('disabled', disabled);
        }

        function syncVariantsPanelVisibility() {
            var enabled = $('#has_variants_switch').is(':checked');
            if (enabled) {
                $('#variants-editor-panel').removeClass('d-none');
                setVariantsInputsDisabled(false);
                $('#product_quantity').prop('readonly', true);
            } else {
                $('#variants-editor-panel').addClass('d-none');
                setVariantsInputsDisabled(true);
                $('#product_quantity').prop('readonly', false);
            }
        }

        syncVariantsPanelVisibility();
        $('#has_variants_switch').on('change', syncVariantsPanelVisibility);

        $('#btn-add-variant-attr').on('click', function () {
            var idx = nextAttrIdx++;
            var html = '<div class="form-row align-items-center mb-2 js-variant-attr-row">' +
                '<div class="col-md-4 mb-1 mb-md-0">' +
                    '<input type="text" class="form-control form-control-sm js-attr-name" name="variant_attributes[' + idx + '][name]" placeholder="Tên thuộc tính">' +
                '</div>' +
                '<div class="col-md-7 mb-1 mb-md-0">' +
                    '<input type="text" class="form-control form-control-sm js-attr-values" name="variant_attributes[' + idx + '][values]" placeholder="Giá trị 1, Giá trị 2...">' +
                '</div>' +
                '<div class="col-md-1 text-right">' +
                    '<button type="button" class="btn btn-sm btn-outline-danger js-remove-attr-row"><i class="bi bi-x-lg"></i></button>' +
                '</div>' +
            '</div>';
            $('#variant-attributes-container').append(html);
        });

        $(document).on('click', '.js-remove-attr-row', function () {
            if ($('.js-variant-attr-row').length > 1) {
                $(this).closest('.js-variant-attr-row').remove();
            } else {
                $(this).closest('.js-variant-attr-row').find('input').val('');
            }
        });

        $('#btn-generate-variants').on('click', function () {
            var attrs = [];
            $('.js-variant-attr-row').each(function () {
                var name = $.trim($(this).find('.js-attr-name').val());
                var rawVals = String($(this).find('.js-attr-values').val() || '').split(',');
                var cleanVals = [];
                var seen = {};
                for (var i = 0; i < rawVals.length; i++) {
                    var v = $.trim(rawVals[i]);
                    if (v && !seen[v.toLowerCase()]) {
                        seen[v.toLowerCase()] = true;
                        cleanVals.push(v);
                    }
                }
                if (name && cleanVals.length > 0) {
                    attrs.push({ name: name, values: cleanVals });
                }
            });

            if (attrs.length === 0) {
                alert('Vui lòng nhập ít nhất 1 thuộc tính và các giá trị (cách nhau dấu phẩy) trước khi sinh tổ hợp.');
                return;
            }

            // Preserve existing rows keyed by normalized variant_label so prices/stock aren't lost on regenerate
            var existingMap = {};
            $('#product-variants-tbody .js-variant-row').each(function () {
                var lbl = $.trim($(this).find('.js-variant-label').val()).toLowerCase();
                if (lbl) {
                    existingMap[lbl] = {
                        id: $(this).find('input[name$="[id]"]').val() || '',
                        sku: $(this).find('.js-variant-sku').val() || '',
                        barcode: $(this).find('.js-variant-barcode').val() || '',
                        cost: $(this).find('.js-variant-cost').val() || '',
                        price: $(this).find('.js-variant-price').val() || '',
                        qty: $(this).find('.js-variant-qty').val() || 0,
                        active: $(this).find('input[type="checkbox"][name$="[is_active]"]').is(':checked'),
                    };
                }
            });

            var combos = [{ labels: [], map: {}, slugs: [] }];
            for (var a = 0; a < attrs.length; a++) {
                var next = [];
                for (var c = 0; c < combos.length; c++) {
                    for (var vIdx = 0; vIdx < attrs[a].values.length; vIdx++) {
                        var val = attrs[a].values[vIdx];
                        var clonedMap = $.extend({}, combos[c].map);
                        clonedMap[attrs[a].name] = val;
                        next.push({
                            labels: combos[c].labels.concat([val]),
                            map: clonedMap,
                            slugs: combos[c].slugs.concat([slugifySegment(val)]),
                        });
                    }
                }
                combos = next;
            }

            var baseCode = $.trim($('#bulk-sku-prefix').val() || $('#product_code').val() || 'SP');
            var defaultCost = parseInt($('#product_cost').val(), 10) || 0;
            var defaultPrice = parseInt($('#product_price').val(), 10) || 0;

            $('#product-variants-tbody').empty();

            for (var k = 0; k < combos.length; k++) {
                var rowIdx = nextVarIdx++;
                var label = combos[k].labels.join(' / ');
                var prev = existingMap[label.toLowerCase()] || null;
                var suffix = combos[k].slugs.filter(Boolean).join('-') || String(k + 1);
                var sku = prev && prev.sku ? prev.sku : (baseCode.toUpperCase() + '-' + suffix);
                var barcode = prev ? prev.barcode : '';
                var cost = prev && prev.cost !== '' ? prev.cost : defaultCost;
                var price = prev && prev.price !== '' ? prev.price : defaultPrice;
                var qty = prev ? prev.qty : 0;
                var isActive = prev ? prev.active : true;
                var attrsJson = $('<div>').text(JSON.stringify(combos[k].map)).html();

                var idField = (prev && prev.id)
                    ? '<input type="hidden" name="variants[' + rowIdx + '][id]" value="' + prev.id + '">'
                    : '';

                var costCell = canViewCost
                    ? ('<td class="align-middle">' +
                        '<input type="number" min="0" step="1" class="form-control form-control-sm js-variant-cost" name="variants[' + rowIdx + '][cost]" required value="' + cost + '">' +
                    '</td>')
                    : '';

                var tr = '<tr class="js-variant-row" data-variant-slug="' + suffix + '">' +
                    '<td class="align-middle">' +
                        idField +
                        '<input type="hidden" class="js-variant-attrs-json" name="variants[' + rowIdx + '][attributes]" value=\'' + attrsJson + '\'>' +
                        '<input type="text" class="form-control form-control-sm js-variant-label" name="variants[' + rowIdx + '][variant_label]" required value="' + $('<div>').text(label).html() + '">' +
                    '</td>' +
                    '<td class="align-middle">' +
                        '<input type="text" class="form-control form-control-sm js-variant-sku" name="variants[' + rowIdx + '][sku]" required value="' + $('<div>').text(sku).html() + '">' +
                    '</td>' +
                    '<td class="align-middle">' +
                        '<input type="text" class="form-control form-control-sm js-variant-barcode" name="variants[' + rowIdx + '][barcode]" value="' + $('<div>').text(barcode).html() + '" placeholder="Tùy chọn">' +
                    '</td>' +
                    costCell +
                    '<td class="align-middle">' +
                        '<input type="number" min="0" step="1" class="form-control form-control-sm js-variant-price" name="variants[' + rowIdx + '][price]" required value="' + price + '">' +
                    '</td>' +
                    '<td class="align-middle">' +
                        '<input type="number" min="0" step="1" class="form-control form-control-sm js-variant-qty" name="variants[' + rowIdx + '][quantity]" value="' + qty + '"' + (idField ? ' readonly title="Tồn kho biến thể đã có chỉ thay đổi qua Điều chỉnh kho / Kiểm kho"' : '') + '>' +
                    '</td>' +
                    '<td class="text-center align-middle">' +
                        '<input type="hidden" name="variants[' + rowIdx + '][is_active]" value="0">' +
                        '<input type="checkbox" name="variants[' + rowIdx + '][is_active]" value="1" ' + (isActive ? 'checked' : '') + '>' +
                    '</td>' +
                    '<td class="text-center align-middle">' +
                        '<button type="button" class="btn btn-sm btn-outline-danger js-remove-variant-row"><i class="bi bi-trash"></i></button>' +
                    '</td>' +
                '</tr>';

                $('#product-variants-tbody').append(tr);
            }
        });

        $('#btn-bulk-apply-sku').on('click', function () {
            var prefix = $.trim($('#bulk-sku-prefix').val() || $('#product_code').val() || 'SP').toUpperCase();
            $('#product-variants-tbody .js-variant-row').each(function (index) {
                var lbl = $(this).find('.js-variant-label').val() || '';
                var parts = String(lbl).split('/').map(slugifySegment).filter(Boolean);
                var suffix = parts.join('-') || String(index + 1);
                $(this).find('.js-variant-sku').val(prefix + '-' + suffix);
            });
        });

        $('#btn-bulk-apply-barcode').on('click', function () {
            var prefix = $.trim($('#bulk-barcode-prefix').val());
            if (!prefix) {
                return;
            }
            $('#product-variants-tbody .js-variant-row').each(function (index) {
                var seq = String(index + 1).padStart(3, '0');
                $(this).find('.js-variant-barcode').val(prefix + seq);
            });
        });

        $('#btn-bulk-apply-cost').on('click', function () {
            var val = $('#bulk-variant-cost').val();
            if (val !== '') {
                $('#product-variants-tbody .js-variant-cost').val(val);
            }
        });

        $('#btn-bulk-apply-price').on('click', function () {
            var val = $('#bulk-variant-price').val();
            if (val !== '') {
                $('#product-variants-tbody .js-variant-price').val(val);
            }
        });

        $(document).on('click', '.js-remove-variant-row', function () {
            $(this).closest('tr').remove();
        });
    })();
</script>
@endpush
