@php
    $category_max_id = \Modules\Product\Entities\Category::max('id') + 1;
    $category_code = "CA_" . str_pad($category_max_id, 2, '0', STR_PAD_LEFT);
    $modalTaxGroups = \Illuminate\Support\Facades\Schema::hasTable('tax_industry_groups')
        ? \Modules\Setting\Entities\TaxIndustryGroup::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get()
        : collect();
@endphp
<div class="modal fade" id="categoryCreateModal" tabindex="-1" role="dialog" aria-labelledby="categoryCreateModal" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="categoryCreateModalLabel">Thêm danh mục sản phẩm</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form action="{{ route('product-categories.store') }}" method="POST">
                @csrf
                <div class="modal-body">
                    <div class="form-group">
                        <label for="category_code">Mã phân loại <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" name="category_code" required value="{{ $category_code }}">
                    </div>
                    <div class="form-group">
                        <label for="category_name">Tên phân loại <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" name="category_name" required>
                    </div>
                    <div class="form-group mb-0">
                        <label for="modal_tax_industry_group_id">Nhóm ngành thuế</label>
                        <select class="form-control" name="tax_industry_group_id" id="modal_tax_industry_group_id">
                            <option value="">-- Theo nhóm mặc định của cửa hàng --</option>
                            @foreach($modalTaxGroups as $tg)
                                <option value="{{ $tg->id }}">{{ $tg->display_label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Lưu danh mục <i class="bi bi-check"></i></button>
                </div>
            </form>
        </div>
    </div>
</div>
