@extends('layouts.app')

@section('title', $promotion->exists ? 'Chỉnh sửa khuyến mãi' : 'Tạo chương trình khuyến mãi')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('promotions.index') }}">Chương trình khuyến mãi</a></li>
        <li class="breadcrumb-item active">{{ $promotion->exists ? 'Chỉnh sửa' : 'Tạo mới' }}</li>
    </ol>
@endsection

@section('content')
    @php
        $currentType = old('type', $promotion->type ?: \Modules\Sale\Entities\Promotion::TYPE_ORDER_DISCOUNT);
        $rules = is_array($promotion->rules) ? $promotion->rules : [];
        $tiers = !empty($rules['tiers']) && is_array($rules['tiers'])
            ? $rules['tiers']
            : [
                ['min_order_amount' => 300000, 'discount_type' => 'percent', 'discount_value' => 5, 'max_discount_amount' => null],
            ];
        $selectedDays = array_map('intval', (array) old('days_of_week', $promotion->days_of_week ?? []));
        $selectedGroups = array_map('intval', (array) old('customer_group_ids', $promotion->customer_group_ids ?? []));
        $dayOptions = [
            1 => 'Thứ 2',
            2 => 'Thứ 3',
            3 => 'Thứ 4',
            4 => 'Thứ 5',
            5 => 'Thứ 6',
            6 => 'Thứ 7',
            0 => 'Chủ nhật',
        ];
    @endphp
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0 font-weight-bold">
                {{ $promotion->exists ? 'Chỉnh sửa khuyến mãi: ' . $promotion->name : 'Tạo chương trình khuyến mãi' }}
            </h4>
            <a href="{{ route('promotions.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Quay lại danh sách
            </a>
        </div>

        <form action="{{ $promotion->exists ? route('promotions.update', $promotion->id) : route('promotions.store') }}" method="POST">
            @csrf
            @if($promotion->exists)
                @method('PUT')
            @endif

            <div class="row">
                <div class="col-lg-8">
                    <div class="card mb-3">
                        <div class="card-header bg-primary text-white">
                            <strong>1. Thông tin chung &amp; Loại khuyến mãi</strong>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-8">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Tên chương trình khuyến mãi <span class="text-danger">*</span></label>
                                        <input type="text" name="name" class="form-control" value="{{ old('name', $promotion->name) }}" placeholder="VD: Giờ vàng sáng giảm 15% đồ uống" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Mã chương trình (tùy chọn)</label>
                                        <input type="text" name="code" class="form-control text-uppercase" value="{{ old('code', $promotion->code) }}" placeholder="VD: GIO_VANG_15">
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-md-8">
                                    <div class="form-group mb-0">
                                        <label class="font-weight-bold">Loại khuyến mãi <span class="text-danger">*</span></label>
                                        <select name="type" id="promotion_type_select" class="form-control">
                                            @foreach(\Modules\Sale\Entities\Promotion::TYPE_LABELS as $typeKey => $typeLabel)
                                                <option value="{{ $typeKey }}" {{ $currentType === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group mb-0">
                                        <label class="font-weight-bold">Độ ưu tiên (cao áp trước)</label>
                                        <input type="number" name="priority" class="form-control" value="{{ old('priority', $promotion->priority ?? 0) }}">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-3" id="panel_order_discount" style="{{ $currentType === 'order_discount' ? '' : 'display:none;' }}">
                        <div class="card-header">
                            <strong>2. Quy tắc giảm giá theo tổng đơn (bậc thang)</strong>
                        </div>
                        <div class="card-body">
                            <p class="text-muted small">Hệ thống tự động chọn bậc chi tiêu cao nhất mà giỏ hàng đạt được.</p>
                            <div id="order_tiers_container">
                                @foreach($tiers as $idx => $tier)
                                    <div class="form-row align-items-end mb-2 order-tier-row">
                                        <div class="col-md-3">
                                            <label class="small font-weight-bold">Đơn tối thiểu (₫)</label>
                                            <input type="number" min="0" name="tiers[{{ $idx }}][min_order_amount]" class="form-control" value="{{ $tier['min_order_amount'] ?? 0 }}">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="small font-weight-bold">Hình thức giảm</label>
                                            <select name="tiers[{{ $idx }}][discount_type]" class="form-control">
                                                <option value="percent" {{ ($tier['discount_type'] ?? 'percent') === 'percent' ? 'selected' : '' }}>Theo %</option>
                                                <option value="amount" {{ ($tier['discount_type'] ?? '') === 'amount' ? 'selected' : '' }}>Số tiền (₫)</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="small font-weight-bold">Giá trị giảm</label>
                                            <input type="number" min="0" step="0.01" name="tiers[{{ $idx }}][discount_value]" class="form-control" value="{{ $tier['discount_value'] ?? 0 }}">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="small font-weight-bold">Giảm tối đa (₫)</label>
                                            <input type="number" min="0" name="tiers[{{ $idx }}][max_discount_amount]" class="form-control" value="{{ $tier['max_discount_amount'] ?? '' }}" placeholder="Không giới hạn">
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="add_tier_btn">
                                <i class="bi bi-plus"></i> Thêm bậc giảm giá
                            </button>
                        </div>
                    </div>

                    <div class="card mb-3" id="panel_product_discount" style="{{ $currentType === 'product_discount' ? '' : 'display:none;' }}">
                        <div class="card-header">
                            <strong>2. Quy tắc giảm giá theo Sản phẩm / Danh mục</strong>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Danh mục áp dụng (giữ Ctrl để chọn nhiều)</label>
                                        @php($pdCats = array_map('intval', (array) ($rules['category_ids'] ?? [])))
                                        <select name="pd_category_ids[]" class="form-control" multiple size="5">
                                            @foreach($categories as $cat)
                                                <option value="{{ $cat->id }}" {{ in_array((int) $cat->id, $pdCats, true) ? 'selected' : '' }}>
                                                    {{ $cat->category_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Hoặc sản phẩm cụ thể</label>
                                        @php($pdProds = array_map('intval', (array) ($rules['product_ids'] ?? [])))
                                        <select name="pd_product_ids[]" class="form-control" multiple size="5">
                                            @foreach($products as $prod)
                                                <option value="{{ $prod->id }}" {{ in_array((int) $prod->id, $pdProds, true) ? 'selected' : '' }}>
                                                    {{ $prod->product_name }} ({{ $prod->product_code }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">SL tối thiểu</label>
                                        <input type="number" min="1" name="pd_min_quantity" class="form-control" value="{{ $rules['min_quantity'] ?? 1 }}">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">Hình thức giảm</label>
                                        <select name="pd_discount_type" class="form-control">
                                            <option value="percent" {{ ($rules['discount_type'] ?? 'percent') === 'percent' ? 'selected' : '' }}>Theo %</option>
                                            <option value="amount" {{ ($rules['discount_type'] ?? '') === 'amount' ? 'selected' : '' }}>Số tiền (₫)</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">Giá trị giảm</label>
                                        <input type="number" min="0" step="0.01" name="pd_discount_value" class="form-control" value="{{ $rules['discount_value'] ?? 10 }}">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">Giảm tối đa (₫)</label>
                                        <input type="number" min="0" name="pd_max_discount_amount" class="form-control" value="{{ $rules['max_discount_amount'] ?? '' }}" placeholder="Không giới hạn">
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" name="pd_apply_per_unit" value="1">
                        </div>
                    </div>

                    <div class="card mb-3" id="panel_buy_x_get_y" style="{{ $currentType === 'buy_x_get_y' ? '' : 'display:none;' }}">
                        <div class="card-header">
                            <strong>2. Quy tắc Mua X tặng Y (Hàng tặng giá 0đ, vẫn trừ tồn kho)</strong>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Sản phẩm cần mua (X)</label>
                                        @php($bxProds = array_map('intval', (array) ($rules['buy_product_ids'] ?? (isset($rules['buy_product_id']) ? [$rules['buy_product_id']] : []))))
                                        <select name="bx_buy_product_ids[]" class="form-control" multiple size="5">
                                            @foreach($products as $prod)
                                                <option value="{{ $prod->id }}" {{ in_array((int) $prod->id, $bxProds, true) ? 'selected' : '' }}>
                                                    {{ $prod->product_name }} ({{ format_currency($prod->product_price) }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="font-weight-bold">Hoặc danh mục cần mua (X)</label>
                                        @php($bxCats = array_map('intval', (array) ($rules['buy_category_ids'] ?? [])))
                                        <select name="bx_buy_category_ids[]" class="form-control" multiple size="5">
                                            @foreach($categories as $cat)
                                                <option value="{{ $cat->id }}" {{ in_array((int) $cat->id, $bxCats, true) ? 'selected' : '' }}>
                                                    {{ $cat->category_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">Số lượng mua (X)</label>
                                        <input type="number" min="1" name="bx_buy_quantity" class="form-control" value="{{ $rules['buy_quantity'] ?? 2 }}">
                                    </div>
                                </div>
                                <div class="col-md-5">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">Sản phẩm tặng kèm (Y - Giá 0đ)</label>
                                        @php($giftPid = (int) ($rules['gift_product_id'] ?? 0))
                                        <select name="bx_gift_product_id" class="form-control">
                                            <option value="">-- Chọn sản phẩm tặng --</option>
                                            @foreach($products as $prod)
                                                <option value="{{ $prod->id }}" {{ $giftPid === (int) $prod->id ? 'selected' : '' }}>
                                                    {{ $prod->product_name }} (Giá gốc {{ format_currency($prod->product_price) }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">SL tặng (Y)</label>
                                        <input type="number" min="1" name="bx_gift_quantity" class="form-control" value="{{ $rules['gift_quantity'] ?? 1 }}">
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">Tối đa lần tặng</label>
                                        <input type="number" min="1" name="bx_max_cycles" class="form-control" value="{{ $rules['max_cycles'] ?? '' }}" placeholder="∞">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card mb-3">
                        <div class="card-header">
                            <strong>3. Điều kiện áp dụng &amp; Giới hạn</strong>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="small font-weight-bold">Bắt đầu từ</label>
                                <input type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at', $promotion->starts_at?->format('Y-m-d\TH:i')) }}">
                            </div>
                            <div class="form-group">
                                <label class="small font-weight-bold">Kết thúc lúc</label>
                                <input type="datetime-local" name="ends_at" class="form-control" value="{{ old('ends_at', $promotion->ends_at?->format('Y-m-d\TH:i')) }}">
                            </div>
                            <div class="form-row">
                                <div class="col-6">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">Từ giờ (HH:MM)</label>
                                        <input type="time" name="time_from" class="form-control" value="{{ old('time_from', $promotion->time_from) }}">
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">Đến giờ (HH:MM)</label>
                                        <input type="time" name="time_to" class="form-control" value="{{ old('time_to', $promotion->time_to) }}">
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="small font-weight-bold d-block">Các thứ trong tuần (để trống = mọi ngày)</label>
                                <div class="d-flex flex-wrap">
                                    @foreach($dayOptions as $dVal => $dText)
                                        <div class="custom-control custom-checkbox mr-3 mb-1">
                                            <input type="checkbox" class="custom-control-input" id="dow_{{ $dVal }}" name="days_of_week[]" value="{{ $dVal }}" {{ in_array($dVal, $selectedDays, true) ? 'checked' : '' }}>
                                            <label class="custom-control-label small" for="dow_{{ $dVal }}">{{ $dText }}</label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="small font-weight-bold">Nhóm khách hàng (để trống = tất cả khách)</label>
                                <select name="customer_group_ids[]" class="form-control" multiple size="3">
                                    @foreach($customerGroups as $cg)
                                        <option value="{{ $cg->id }}" {{ in_array((int) $cg->id, $selectedGroups, true) ? 'selected' : '' }}>
                                            {{ $cg->name }} ({{ $cg->code }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="small font-weight-bold">Giới hạn tổng số lượt áp dụng</label>
                                <input type="number" min="1" name="usage_limit" class="form-control" value="{{ old('usage_limit', $promotion->usage_limit) }}" placeholder="Để trống = không giới hạn">
                            </div>

                            <hr>

                            <div class="form-group mb-2">
                                <input type="hidden" name="is_stackable" value="0">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="is_stackable" name="is_stackable" value="1" {{ old('is_stackable', $promotion->is_stackable) ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="is_stackable">Cho phép cộng dồn với khuyến mãi khác</label>
                                </div>
                            </div>

                            <div class="form-group mb-2">
                                <input type="hidden" name="auto_apply" value="0">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="auto_apply" name="auto_apply" value="1" {{ old('auto_apply', $promotion->auto_apply ?? true) ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="auto_apply">Tự động áp dụng trên màn hình POS</label>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <input type="hidden" name="is_active" value="0">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="is_active" name="is_active" value="1" {{ old('is_active', $promotion->is_active ?? true) ? 'checked' : '' }}>
                                    <label class="custom-control-label font-weight-bold" for="is_active">Kích hoạt chương trình ngay</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="nd-sticky-form-bar" data-testid="sticky-form-bar">
                <a href="{{ route('promotions.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Quay lại danh sách
                </a>
                <div class="nd-sticky-form-bar__actions">
                    <button type="submit" class="btn btn-primary font-weight-bold">
                        <i class="bi bi-check-circle"></i> {{ $promotion->exists ? 'Lưu cập nhật khuyến mãi' : 'Tạo chương trình khuyến mãi' }}
                    </button>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('page_scripts')
<script>
    (function () {
        var selectEl = document.getElementById('promotion_type_select');
        var panels = {
            order_discount: document.getElementById('panel_order_discount'),
            product_discount: document.getElementById('panel_product_discount'),
            buy_x_get_y: document.getElementById('panel_buy_x_get_y')
        };
        function syncTypePanels() {
            var val = selectEl ? selectEl.value : 'order_discount';
            Object.keys(panels).forEach(function (k) {
                if (panels[k]) {
                    panels[k].style.display = (k === val) ? '' : 'none';
                }
            });
        }
        if (selectEl) {
            selectEl.addEventListener('change', syncTypePanels);
        }

        var addBtn = document.getElementById('add_tier_btn');
        var container = document.getElementById('order_tiers_container');
        if (addBtn && container) {
            addBtn.addEventListener('click', function () {
                var nextIdx = container.querySelectorAll('.order-tier-row').length;
                var row = document.createElement('div');
                row.className = 'form-row align-items-end mb-2 order-tier-row';
                row.innerHTML =
                    '<div class="col-md-3"><input type="number" min="0" name="tiers[' + nextIdx + '][min_order_amount]" class="form-control" placeholder="Đơn tối thiểu (₫)" value="0"></div>' +
                    '<div class="col-md-3"><select name="tiers[' + nextIdx + '][discount_type]" class="form-control"><option value="percent">Theo %</option><option value="amount">Số tiền (₫)</option></select></div>' +
                    '<div class="col-md-3"><input type="number" min="0" step="0.01" name="tiers[' + nextIdx + '][discount_value]" class="form-control" placeholder="Giá trị giảm" value="0"></div>' +
                    '<div class="col-md-3"><input type="number" min="0" name="tiers[' + nextIdx + '][max_discount_amount]" class="form-control" placeholder="Giảm tối đa (₫)"></div>';
                container.appendChild(row);
            });
        }
    })();
</script>
@endpush
