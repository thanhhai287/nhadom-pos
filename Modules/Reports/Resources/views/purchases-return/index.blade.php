@extends('layouts.app')

@section('title', 'Báo cáo trả hàng nhập')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Báo cáo trả hàng nhập</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @include('reports::partials.nav')
        <h5 class="font-weight-bold mb-3">Báo cáo trả hàng nhập</h5>
        <livewire:reports.purchases-return-report :suppliers="\Modules\People\Entities\Supplier::orderBy('supplier_name')->get()"/>
    </div>
@endsection
