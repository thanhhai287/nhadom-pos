@extends('layouts.app')

@section('title', 'Báo cáo nhập hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Báo cáo nhập hàng</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @include('reports::partials.nav')
        <h5 class="font-weight-bold mb-3">Báo cáo nhập hàng</h5>
        <livewire:reports.purchases-report :suppliers="\Modules\People\Entities\Supplier::orderBy('supplier_name')->get()"/>
    </div>
@endsection
