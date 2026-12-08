@extends('layouts.app')

@section('title', 'Bán hàng tại quầy (POS)')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">POS</li>
    </ol>
@endsection

@section('content')
    <div class="pos-page-shell">
        <div id="app" class="pos-page-mount">
            <pos-app
                products-url="{{ route('app.pos.products', [], false) }}"
                categories-url="{{ route('app.pos.categories', [], false) }}"
                price-lists-url="{{ route('app.pos.price-lists', [], false) }}"
                promotions-url="{{ route('app.pos.promotions', [], false) }}"
                voucher-validate-url="{{ route('app.pos.vouchers.validate', [], false) }}"
                customers-url="{{ route('app.pos.customers.index', [], false) }}"
                provinces-url="{{ route('app.pos.locations.provinces', [], false) }}"
                sale-store="{{ route('app.pos.checkout', [], false) }}"
                csrf-token-url="{{ route('app.pos.csrf-token', [], false) }}"
                customer-display-url="{{ route('app.pos.customer-display', [], false) }}"
                payment-status-base-url="/app/pos/payment-status"
                :permissions='@json($posPermissions ?? [])'
                :vietqr-config='@json($vietqrConfig ?? [])'
                :receipt-config='@json($receiptConfig ?? [])'
                :shift-config='@json($shiftConfig ?? [])'
                :loyalty-config='@json($loyaltyConfig ?? [])'
                :current-user-id='@json(auth()->id())'
            ></pos-app>
        </div>
    </div>
@endsection
