@extends('layouts.app')

@section('title', 'Chỉnh sửa vai trò')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('roles.index') }}">Vai trò &amp; Phân quyền</a></li>
        <li class="breadcrumb-item active">Chỉnh sửa: {{ $role->name }}</li>
    </ol>
@endsection

@push('page_css')
    <style>
        .custom-control-label {
            cursor: pointer;
        }
    </style>
@endpush

@section('content')
    <div class="container-fluid mb-4">
        <div class="row">
            <div class="col-md-12">
                @include('utils.alerts')
                <form action="{{ route('roles.update', $role->id) }}" method="POST">
                    @csrf
                    @method('patch')
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="font-weight-bold mb-0">Chỉnh sửa vai trò: {{ $role->name }}</h5>
                        <div>
                            <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary mr-2">Quay lại</a>
                            <button type="submit" class="btn btn-primary">
                                Cập nhật vai trò <i class="bi bi-check"></i>
                            </button>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-body">
                            <div class="form-group">
                                <label for="name" class="font-weight-bold">Tên vai trò <span class="text-danger">*</span></label>
                                <input class="form-control" id="name" type="text" name="name" required value="{{ old('name', $role->name) }}">
                            </div>

                            @include('user::roles.partials.permission-groups', [
                                'selectedPermissions' => old('permissions', $role->permissions->pluck('name')->all()),
                            ])
                        </div>
                    </div>

                    <div class="nd-sticky-form-bar" data-testid="sticky-form-bar">
                        <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> Quay lại
                        </a>
                        <div class="nd-sticky-form-bar__actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg"></i> Cập nhật vai trò
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
