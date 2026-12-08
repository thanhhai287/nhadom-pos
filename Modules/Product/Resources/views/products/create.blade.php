@extends('layouts.app')

@section('title', 'Thêm sản phẩm mới')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Sản phẩm</a></li>
        <li class="breadcrumb-item active">Thêm mới</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <x-page-header
            title="Thêm sản phẩm mới"
            subtitle="Nhập thông tin cơ bản và giá bán; các thiết lập mã vạch, đơn vị quy đổi, biến thể nằm trong mục Nâng cao."
            icon="bi bi-journal-plus"
        />

        <form id="product-form" action="{{ route('products.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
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
                                <input id="product_name" type="text" class="form-control" name="product_name" required value="{{ old('product_name') }}" placeholder="Nhập tên sản phẩm...">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="category_id">Phân loại <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <select class="form-control" name="category_id" id="category_id" required>
                                        <option value="" selected disabled>-- Chọn phân loại --</option>
                                        @foreach(\Modules\Product\Entities\Category::all() as $category)
                                            <option value="{{ $category->id }}" {{ (string) old('category_id') === (string) $category->id ? 'selected' : '' }}>
                                                {{ $category->category_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <div class="input-group-append d-flex">
                                        <button data-toggle="modal" data-target="#categoryCreateModal" class="btn btn-outline-primary" type="button">
                                            <i class="bi bi-plus-lg"></i> Thêm
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        @can('view_cost_and_profit')
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="product_cost">Giá vốn (₫) <span class="text-danger">*</span></label>
                                    <input id="product_cost" type="text" data-money-input class="form-control" name="product_cost" required value="{{ old('product_cost') }}" placeholder="0">
                                </div>
                            </div>
                        @endcan
                        <div class="@can('view_cost_and_profit') col-md-6 @else col-md-12 @endcan">
                            <div class="form-group">
                                <label for="product_price">Giá bán lẻ (₫) <span class="text-danger">*</span></label>
                                <input id="product_price" type="text" data-money-input class="form-control" name="product_price" required value="{{ old('product_price') }}" placeholder="0">
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="col-md-6">
                            <div class="form-group mb-md-0">
                                <label for="product_unit">Đơn vị cơ bản</label>
                                <input id="product_unit" type="text" class="form-control" name="product_unit" placeholder="VD: Lon, Chai, Cái..." value="{{ old('product_unit', 'Cái') }}">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label for="product_quantity">Tồn kho đầu kỳ</label>
                                <input id="product_quantity" type="number" min="0" class="form-control" name="product_quantity" value="{{ old('product_quantity', 0) }}">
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
                                {{ old('is_online', 0) ? 'checked' : '' }}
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

            {{-- Nhóm 3: Nâng cao (thu gọn / mở rộng) --}}
            @php
                $hasAdvancedOld = old('product_code') || old('product_barcode') || old('tax_industry_group_id') || old('product_note') || old('units') || old('variants');
                $productTaxGroups = \Illuminate\Support\Facades\Schema::hasTable('tax_industry_groups')
                    ? \Modules\Setting\Entities\TaxIndustryGroup::query()
                        ->where('is_active', true)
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
                    aria-expanded="{{ $hasAdvancedOld ? 'true' : 'false' }}"
                    aria-controls="product-advanced-collapse"
                >
                    <span>
                        <i class="bi bi-sliders text-primary mr-2"></i>
                        Nâng cao (Mã SP, Mã vạch, Cảnh báo tồn, Thuế, Đơn vị quy đổi &amp; Biến thể)
                    </span>
                    <i class="bi bi-chevron-down nd-advanced-toggle__chevron"></i>
                </button>
                <div id="product-advanced-collapse" class="collapse {{ $hasAdvancedOld ? 'show' : '' }}">
                    <div class="p-3">
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="product_code">Mã sản phẩm</label>
                                    <input id="product_code" type="text" class="form-control" name="product_code" placeholder="Để trống sẽ tự sinh mã" value="{{ old('product_code') }}">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="product_barcode">Mã vạch (Barcode)</label>
                                    <input id="product_barcode" type="text" class="form-control" name="product_barcode" placeholder="Quét hoặc nhập mã vạch EAN/UPC..." value="{{ old('product_barcode') }}">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="product_stock_alert">Cảnh báo tồn tối thiểu</label>
                                    <input id="product_stock_alert" type="number" min="0" class="form-control" name="product_stock_alert" value="{{ old('product_stock_alert', 5) }}">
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
                                            <option value="{{ $tg->id }}" {{ (int) old('tax_industry_group_id') === (int) $tg->id ? 'selected' : '' }}>
                                                {{ $tg->display_label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="product_note">Ghi chú sản phẩm</label>
                                    <textarea name="product_note" id="product_note" rows="2" class="form-control" placeholder="Ghi chú nội bộ (nếu có)...">{{ old('product_note') }}</textarea>
                                </div>
                            </div>
                        </div>

                        @include('product::includes.units-editor')
                        @include('product::includes.variants-editor')
                    </div>
                </div>
            </div>

            <div class="nd-sticky-form-bar" data-testid="sticky-form-bar">
                <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Hủy bỏ
                </a>
                <div class="nd-sticky-form-bar__actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg"></i> Tạo sản phẩm
                    </button>
                </div>
            </div>
        </form>
    </div>

    @include('product::includes.category-modal')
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
                "X-CSRF-TOKEN": "{{ csrf_token() }}"
            },
            success: function (file, response) {
                $('<input>', {type: 'hidden', name: 'document[]', value: response.name}).appendTo('form');
                uploadedDocumentMap[file.name] = response.name;
            },
            removedfile: function (file) {
                file.previewElement.remove();
                var name = typeof file.file_name !== 'undefined' ? file.file_name : uploadedDocumentMap[file.name];
                $.ajax({
                    type: "POST",
                    url: "{{ route('dropzone.delete') }}",
                    data: {
                        '_token': "{{ csrf_token() }}",
                        'file_name': `${name}`
                    },
                });
                $('form').find('input[name="document[]"]').filter(function () { return this.value === name; }).remove();
            }
        };
    </script>
@endpush
