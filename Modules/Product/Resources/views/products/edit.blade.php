@extends('layouts.app')

@section('title', 'Chỉnh sửa sản phẩm')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Sản phẩm</a></li>
        <li class="breadcrumb-item active">Chỉnh sửa</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <x-page-header
            :title="'Chỉnh sửa: ' . $product->product_name"
            subtitle="Cập nhật giá bán, phân loại, ảnh sản phẩm hoặc mở mục Nâng cao để chỉnh đơn vị quy đổi và biến thể."
            icon="bi bi-pencil-square"
        />

        <form id="product-form" action="{{ route('products.update', $product->id) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('patch')
            @include('utils.alerts')

            {{-- Nhóm 1: Thông tin cơ bản & Giá bán --}}
            <div class="card mb-3">
                <div class="card-header">
                    <i class="bi bi-box-seam text-primary mr-1"></i> Thông tin cơ bản &amp; Giá bán
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="product_name">Tên sản phẩm <span class="text-danger">*</span></label>
                                <input id="product_name" type="text" class="form-control" name="product_name" required value="{{ old('product_name', $product->product_name) }}">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="category_id">Phân loại <span class="text-danger">*</span></label>
                                <select class="form-control" name="category_id" id="category_id" required>
                                    @foreach(\Modules\Product\Entities\Category::all() as $category)
                                        <option {{ (int) old('category_id', $product->category_id) === (int) $category->id ? 'selected' : '' }} value="{{ $category->id }}">
                                            {{ $category->category_name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        @can('view_cost_and_profit')
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="product_cost">Giá vốn (₫) <span class="text-danger">*</span></label>
                                    <input id="product_cost" type="text" data-money-input class="form-control" name="product_cost" required value="{{ old('product_cost', (int) round($product->product_cost)) }}">
                                </div>
                            </div>
                        @endcan
                        <div class="@can('view_cost_and_profit') col-md-6 @else col-md-12 @endcan">
                            <div class="form-group">
                                <label for="product_price">Giá bán lẻ (₫) <span class="text-danger">*</span></label>
                                <input id="product_price" type="text" data-money-input class="form-control" name="product_price" required value="{{ old('product_price', (int) round($product->product_price)) }}">
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="col-md-6">
                            <div class="form-group mb-md-0">
                                <label for="product_unit">Đơn vị cơ bản</label>
                                <input id="product_unit" type="text" class="form-control" name="product_unit" value="{{ old('product_unit', $product->product_unit ?: 'Cái') }}">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label>Tồn kho hiện tại</label>
                                <div class="d-flex align-items-center">
                                    <input type="text" class="form-control mr-2" readonly value="{{ $product->formatted_stock }} ({{ number_format((int) $product->product_quantity, 0, ',', '.') }} {{ $product->product_unit ?: 'Cái' }})">
                                    <a href="{{ route('products.stock-card', $product->id) }}" class="btn btn-outline-primary text-nowrap">
                                        <i class="bi bi-card-list"></i> Thẻ kho
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3 pt-2 border-top">
                        <input type="hidden" name="is_online" value="0">
                        <div class="custom-control custom-switch">
                            <input
                                type="checkbox"
                                class="custom-control-input"
                                id="is_online"
                                name="is_online"
                                value="1"
                                {{ old('is_online', $product->is_online ? 1 : 0) ? 'checked' : '' }}
                            >
                            <label class="custom-control-label font-weight-bold" for="is_online">
                                Bán trên cửa hàng online (/shop)
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Nhóm 2: Ảnh sản phẩm --}}
            <div class="card mb-3">
                <div class="card-header">
                    <i class="bi bi-image text-primary mr-1"></i> Ảnh sản phẩm
                </div>
                <div class="card-body">
                    <div class="form-group mb-0">
                        <label for="document-dropzone">
                            Tải ảnh minh họa
                            <i class="bi bi-question-circle-fill text-info ml-1" data-toggle="tooltip" data-placement="top" title="Tối đa 3 ảnh, dung lượng mỗi ảnh dưới 1MB, kích thước gợi ý 400x400"></i>
                        </label>
                        <div class="dropzone d-flex flex-wrap align-items-center justify-content-center" id="document-dropzone">
                            <div class="dz-message" data-dz-message>
                                <i class="bi bi-cloud-arrow-up"></i>
                                <div class="mt-2">Kéo thả ảnh vào đây hoặc bấm để chọn tệp</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Nhóm 3: Nâng cao --}}
            @php
                $hasAdvancedData = $product->units->isNotEmpty()
                    || $product->variants->isNotEmpty()
                    || (int) $product->product_is_discount === 1
                    || !empty($product->tax_industry_group_id)
                    || !empty($product->product_note);
                $productTaxGroups = \Illuminate\Support\Facades\Schema::hasTable('tax_industry_groups')
                    ? \Modules\Setting\Entities\TaxIndustryGroup::query()
                        ->where(function ($q) use ($product) {
                            $q->where('is_active', true);
                            if (!empty($product->tax_industry_group_id)) {
                                $q->orWhere('id', $product->tax_industry_group_id);
                            }
                        })
                        ->orderByDesc('is_default')
                        ->orderBy('code')
                        ->get()
                    : collect();
            @endphp
            <div class="nd-advanced-card" data-testid="product-advanced-group">
                <button
                    class="nd-advanced-toggle"
                    type="button"
                    data-toggle="collapse"
                    data-target="#product-advanced-collapse"
                    aria-expanded="{{ $hasAdvancedData ? 'true' : 'false' }}"
                    aria-controls="product-advanced-collapse"
                >
                    <span>
                        <i class="bi bi-sliders text-primary mr-2"></i>
                        Nâng cao (Mã SP, Mã vạch, Cảnh báo tồn, Thuế, Giảm giá, Đơn vị quy đổi &amp; Biến thể)
                    </span>
                    <i class="bi bi-chevron-down nd-advanced-toggle__chevron"></i>
                </button>
                <div id="product-advanced-collapse" class="collapse {{ $hasAdvancedData ? 'show' : '' }}">
                    <div class="p-3">
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="product_code">Mã sản phẩm</label>
                                    <input id="product_code" type="text" class="form-control" name="product_code" placeholder="VD: SP-001" value="{{ old('product_code', $product->product_code) }}">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="product_barcode">Mã vạch (Barcode)</label>
                                    <input id="product_barcode" type="text" class="form-control" name="product_barcode" placeholder="Quét hoặc nhập mã vạch EAN/UPC..." value="{{ old('product_barcode', $product->product_barcode) }}">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="product_stock_alert">Cảnh báo tồn tối thiểu</label>
                                    <input id="product_stock_alert" type="number" min="0" class="form-control" name="product_stock_alert" value="{{ old('product_stock_alert', $product->product_stock_alert ?? 5) }}">
                                </div>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="tax_industry_group_id">Nhóm ngành thuế</label>
                                    <select class="form-control" name="tax_industry_group_id" id="tax_industry_group_id">
                                        <option value="">-- Kế thừa từ danh mục / nhóm mặc định --</option>
                                        @foreach($productTaxGroups as $tg)
                                            <option value="{{ $tg->id }}" {{ (int) old('tax_industry_group_id', $product->tax_industry_group_id) === (int) $tg->id ? 'selected' : '' }}>
                                                {{ $tg->display_label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="product_note">Ghi chú sản phẩm</label>
                                    <textarea name="product_note" id="product_note" rows="2" class="form-control">{{ old('product_note', $product->product_note) }}</textarea>
                                </div>
                            </div>
                        </div>

                        <div class="border rounded p-3 mb-3 bg-light">
                            <div class="custom-control custom-switch mb-2">
                                <input @if($product->product_is_discount == 1) checked @endif type="checkbox" class="custom-control-input" id="product_is_discount" name="product_is_discount" value="1">
                                <label class="custom-control-label font-weight-bold" for="product_is_discount">Áp dụng giảm giá trực tiếp trên sản phẩm</label>
                            </div>
                            <div class="form-row discount" id="discount">
                                <div class="col-md-6">
                                    <div class="form-group mb-2">
                                        <label for="product_discount_percentage">Phần trăm giảm (%)</label>
                                        <input id="product_discount_percentage" type="number" min="0" max="100" class="form-control" name="product_discount_percentage" value="{{ $product->product_discount_percentage }}">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group mb-2">
                                        <label for="product_discount_amount">Số tiền giảm (₫)</label>
                                        <input id="product_discount_amount" type="text" data-money-input class="form-control" name="product_discount_amount" value="{{ (int) round($product->product_discount_amount ?? 0) }}">
                                    </div>
                                </div>
                                <div class="col-12 small text-muted">
                                    Lưu ý: Hệ thống ưu tiên tính theo phần trăm khi cả phần trăm và số tiền đều lớn hơn 0.
                                </div>
                            </div>
                        </div>

                        @include('product::includes.units-editor', ['product' => $product])
                        @include('product::includes.variants-editor', ['product' => $product])
                    </div>
                </div>
            </div>

            <div class="nd-sticky-form-bar" data-testid="sticky-form-bar">
                <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Quay lại
                </a>
                <div class="nd-sticky-form-bar__actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg"></i> Cập nhật sản phẩm
                    </button>
                </div>
            </div>
        </form>
    </div>
@endsection

@section('third_party_scripts')
    <script src="{{ asset('js/dropzone.js') }}"></script>
@endsection

@push('page_scripts')
    <script>
        var uploadedDocumentMap = {};
        Dropzone.options.documentDropzone = {
            url: '{{ route('dropzone.upload') }}',
            maxFilesize: 1,
            acceptedFiles: '.jpg, .jpeg, .png',
            maxFiles: 3,
            addRemoveLinks: true,
            dictRemoveFile: "<i class='bi bi-x-circle text-danger'></i> Gỡ ảnh",
            headers: {
                'X-CSRF-TOKEN': "{{ csrf_token() }}"
            },
            success: function (file, response) {
                $('<input>', {type: 'hidden', name: 'document[]', value: response.name}).appendTo('form');
                uploadedDocumentMap[file.name] = response.name;
            },
            removedfile: function (file) {
                file.previewElement.remove();
                var name = typeof file.file_name !== 'undefined' ? file.file_name : uploadedDocumentMap[file.name];
                $('form').find('input[name="document[]"]').filter(function () { return this.value === name; }).remove();
            },
            init: function () {
                @if(isset($product) && $product->getMedia('images'))
                var files = {!! json_encode($product->getMedia('images')) !!};
                for (var i in files) {
                    var file = files[i];
                    this.options.addedfile.call(this, file);
                    this.options.thumbnail.call(this, file, file.original_url);
                    file.previewElement.classList.add('dz-complete');
                    $('<input>', {type: 'hidden', name: 'document[]', value: file.file_name}).appendTo('form');
                }
                @endif
            }
        };
    </script>
@endpush
