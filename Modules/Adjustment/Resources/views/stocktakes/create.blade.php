@extends('layouts.app')

@section('title', 'Tạo phiếu kiểm kho')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('stocktakes.index') }}">Kiểm kho</a></li>
        <li class="breadcrumb-item active">Tạo phiếu mới</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Khởi tạo phiếu kiểm kho nháp</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('stocktakes.store') }}" method="POST">
                            @csrf

                            <div class="form-group">
                                <label class="font-weight-bold">Cách đưa hàng vào phiếu kiểm kho <span class="text-danger">*</span></label>
                                <div class="custom-control custom-radio mb-2">
                                    <input type="radio" id="scope-empty" name="scope" value="empty" class="custom-control-input" {{ old('scope', 'empty') === 'empty' ? 'checked' : '' }}>
                                    <label class="custom-control-label font-weight-bold" for="scope-empty">
                                        Phiếu trống — Quét mã vạch tới đâu cộng số lượng tới đó (Phù hợp đếm trên điện thoại)
                                    </label>
                                </div>
                                <div class="custom-control custom-radio mb-2">
                                    <input type="radio" id="scope-category" name="scope" value="category" class="custom-control-input" {{ old('scope') === 'category' ? 'checked' : '' }}>
                                    <label class="custom-control-label font-weight-bold" for="scope-category">
                                        Kiểm kho theo danh mục sản phẩm
                                    </label>
                                </div>
                                <div class="custom-control custom-radio">
                                    <input type="radio" id="scope-all" name="scope" value="all" class="custom-control-input" {{ old('scope') === 'all' ? 'checked' : '' }}>
                                    <label class="custom-control-label font-weight-bold" for="scope-all">
                                        Kiểm kho toàn bộ sản phẩm &amp; biến thể đang kinh doanh
                                    </label>
                                </div>
                            </div>

                            <div class="form-group" id="category-select-wrap" style="{{ old('scope') === 'category' ? '' : 'display:none;' }}">
                                <label for="category_id" class="font-weight-bold">Chọn danh mục cần kiểm <span class="text-danger">*</span></label>
                                <select name="category_id" id="category_id" class="form-control">
                                    <option value="">-- Chọn danh mục --</option>
                                    @foreach($categories as $cat)
                                        <option value="{{ $cat->id }}" {{ (int) old('category_id') === (int) $cat->id ? 'selected' : '' }}>
                                            {{ $cat->category_name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-group" id="default-mode-wrap" style="{{ in_array(old('scope'), ['category', 'all'], true) ? '' : 'display:none;' }}">
                                <label for="default_counted_mode" class="font-weight-bold">Số đếm khởi tạo ban đầu</label>
                                <select name="default_counted_mode" id="default_counted_mode" class="form-control">
                                    <option value="system" {{ old('default_counted_mode', 'system') === 'system' ? 'selected' : '' }}>
                                        Bằng tồn hệ thống hiện tại (chỉ cần sửa những món bị lệch)
                                    </option>
                                    <option value="zero" {{ old('default_counted_mode') === 'zero' ? 'selected' : '' }}>
                                        Đặt bằng 0 (đếm hoặc quét thực tế từ đầu)
                                    </option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="note" class="font-weight-bold">Ghi chú phiếu kiểm kho</label>
                                <textarea name="note" id="note" rows="2" class="form-control" placeholder="VD: Kiểm kho định kỳ cuối tháng / Kiểm kệ đồ uống...">{{ old('note') }}</textarea>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mt-4">
                                <a href="{{ route('stocktakes.index') }}" class="btn btn-outline-secondary" style="min-height: 44px; display: inline-flex; align-items: center;">
                                    Quay lại
                                </a>
                                <button type="submit" class="btn btn-primary" style="min-height: 44px;">
                                    <i class="bi bi-upc-scan mr-1"></i> Bắt đầu kiểm kho
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('page_scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var radios = document.querySelectorAll('input[name="scope"]');
    var catWrap = document.getElementById('category-select-wrap');
    var modeWrap = document.getElementById('default-mode-wrap');

    function syncScopeVisibility() {
        var checked = document.querySelector('input[name="scope"]:checked');
        var val = checked ? checked.value : 'empty';
        catWrap.style.display = val === 'category' ? '' : 'none';
        modeWrap.style.display = (val === 'category' || val === 'all') ? '' : 'none';
    }

    radios.forEach(function (r) {
        r.addEventListener('change', syncScopeVisibility);
    });
    syncScopeVisibility();
});
</script>
@endpush
