@extends('layouts.app')

@section('title', 'Chỉnh sửa danh mục chi phí')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">Chi phí</a></li>
        <li class="breadcrumb-item"><a href="{{ route('expense-categories.index') }}">Danh mục</a></li>
        <li class="breadcrumb-item active">Chỉnh sửa</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row justify-content-center">
            <div class="col-md-7">
                @include('utils.alerts')
                <div class="card">
                    <div class="card-body">
                        <form action="{{ route('expense-categories.update', $expenseCategory) }}" method="POST">
                            @csrf
                            @method('patch')
                            <div class="form-group">
                                <label for="category_name">Tên danh mục <span class="text-danger">*</span></label>
                                <input id="category_name" class="form-control" type="text" name="category_name" required value="{{ $expenseCategory->category_name }}">
                            </div>
                            <div class="form-group">
                                <label for="category_description">Mô tả</label>
                                <textarea class="form-control" name="category_description" id="category_description" rows="4">{{ $expenseCategory->category_description }}</textarea>
                            </div>
                            <div class="form-group mb-0">
                                <button type="submit" class="btn btn-primary">Cập nhật <i class="bi bi-check"></i></button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
