@extends('layouts.app')

@section('title', 'Chỉnh sửa phiếu điều chỉnh kho')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('adjustments.index') }}">Điều chỉnh kho</a></li>
        <li class="breadcrumb-item active">Chỉnh sửa</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row">
            <div class="col-12">
                <livewire:search-product/>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-body">
                        @include('utils.alerts')
                        <form action="{{ route('adjustments.update', $adjustment) }}" method="POST">
                            @csrf
                            @method('patch')
                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="reference">Mã phiếu <span class="text-danger">*</span></label>
                                        <input id="reference" type="text" class="form-control" name="reference" required value="{{ $adjustment->getAttributes()['reference'] }}" readonly>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="date">Ngày điều chỉnh <span class="text-danger">*</span></label>
                                        <input id="date" type="date" class="form-control" name="date" required value="{{ $adjustment->getAttributes()['date'] }}">
                                    </div>
                                </div>
                            </div>
                            <livewire:adjustment.product-table :adjustedProducts="$adjustment->adjustedProducts->toArray()"/>
                            <div class="form-group">
                                <label for="note">Ghi chú (nếu có)</label>
                                <textarea name="note" id="note" rows="4" class="form-control">{{ trim((string) $adjustment->note) }}</textarea>
                            </div>
                            <div class="mt-3">
                                <button type="submit" class="btn btn-primary">
                                    Cập nhật phiếu điều chỉnh <i class="bi bi-check"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
