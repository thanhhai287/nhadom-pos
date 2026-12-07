@extends('layouts.app')

@section('title', 'Chỉnh sửa danh mục sản phẩm')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Sản phẩm</a></li>
        <li class="breadcrumb-item"><a href="{{ route('product-categories.index') }}">Danh mục</a></li>
        <li class="breadcrumb-item active">Chỉnh sửa</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-md-7">
                @include('utils.alerts')
                <div class="card">
                    <div class="card-body">
                        <form action="{{ route('product-categories.update', $category->id) }}" method="POST">
                            @csrf
                            @method('patch')
                            <div class="form-group">
                                <label class="font-weight-bold" for="category_code">Mã phân loại <span class="text-danger">*</span></label>
                                <input class="form-control" type="text" name="category_code" required value="{{ $category->category_code }}">
                            </div>
                            <div class="form-group">
                                <label class="font-weight-bold" for="category_name">Tên phân loại <span class="text-danger">*</span></label>
                                <input class="form-control" type="text" name="category_name" required value="{{ $category->category_name }}">
                            </div>
                            <div class="form-group">
                                <label class="font-weight-bold" for="tax_industry_group_id">Nhóm ngành thuế</label>
                                <select class="form-control" name="tax_industry_group_id" id="tax_industry_group_id">
                                    <option value="">-- Theo nhóm mặc định của cửa hàng --</option>
                                    @foreach($taxIndustryGroups ?? [] as $tg)
                                        <option value="{{ $tg->id }}" {{ (int) old('tax_industry_group_id', $category->tax_industry_group_id) === (int) $tg->id ? 'selected' : '' }}>
                                            {{ $tg->display_label }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group text-right">
                                <button type="submit" class="btn btn-primary">Cập nhật</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

