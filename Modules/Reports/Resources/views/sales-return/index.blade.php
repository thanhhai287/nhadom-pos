@extends('layouts.app')

@section('title', 'Báo cáo trả hàng bán')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Báo cáo trả hàng bán</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @include('reports::partials.nav')
        <h5 class="font-weight-bold mb-3">Báo cáo trả hàng bán</h5>
        <livewire:reports.sales-return-report :customers="\Modules\People\Entities\Customer::orderBy('customer_name')->get()"/>
    </div>
@endsection
