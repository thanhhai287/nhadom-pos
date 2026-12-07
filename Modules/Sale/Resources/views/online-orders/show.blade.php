@extends('layouts.app')

@section('title', 'Chi tiết đơn đặt hàng trực tuyến')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('online-orders.index') }}">Đơn đặt hàng Online</a></li>
        <li class="breadcrumb-item active">{{ $sale->reference }}</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <x-page-header
            :title="'Đơn đặt hàng Online: ' . $sale->reference"
            subtitle="Kiểm tra địa chỉ nhận hàng, trạng thái xuất kho, vận chuyển và thu tiền đơn hàng."
            icon="bi bi-globe2"
        >
            <x-slot name="actions">
                @if($sale->public_order_token)
                    <a
                        href="{{ route('shop.orders.show', $sale->public_order_token) }}"
                        target="_blank"
                        rel="noopener"
                        class="btn btn-outline-secondary mr-1"
                    >
                        <i class="bi bi-link-45deg mr-1" aria-hidden="true"></i> Trang theo dõi khách hàng
                    </a>
                @endif
                <a
                    href="{{ route('sales.receipt', ['sale' => $sale->id, 'autoprint' => 1]) }}"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-outline-success mr-1"
                >
                    <i class="bi bi-printer mr-1" aria-hidden="true"></i> In phiếu đơn hàng
                </a>
                <a href="{{ route('online-orders.index') }}" class="btn btn-secondary">
                    <i class="bi bi-arrow-left mr-1" aria-hidden="true"></i> Quay lại
                </a>
            </x-slot>
        </x-page-header>

        @include('utils.alerts')

        <div class="row">
            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                        <strong>Danh sách sản phẩm đặt mua</strong>
                        <div>
                            <span class="badge badge-{{ $sale->status_badge_class }} mr-1">{{ $sale->status_label_vi }}</span>
                            @if($sale->stock_deducted_at)
                                <span class="badge badge-success">
                                    Đã trừ kho ({{ $sale->stock_deducted_at->format('d/m/Y H:i') }})
                                </span>
                            @else
                                <span class="badge badge-light border text-muted">Chưa trừ tồn kho</span>
                            @endif
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Sản phẩm</th>
                                        <th class="text-center">Số lượng</th>
                                        <th class="text-right">Đơn giá</th>
                                        <th class="text-right">Giảm giá</th>
                                        <th class="text-right">Thành tiền</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($sale->saleDetails as $item)
                                        <tr>
                                            <td>
                                                <div class="font-weight-bold">{{ $item->product_name }}</div>
                                                <div class="small text-muted">
                                                    Mã: {{ $item->product_code }}
                                                    @if(!empty($item->variant_label))
                                                        • Phân loại: <span class="badge badge-info">{{ $item->variant_label }}</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                {{ $item->quantity }} {{ $item->unit_name ?: '' }}
                                            </td>
                                            <td class="text-right">{{ format_currency($item->unit_price) }}</td>
                                            <td class="text-right">{{ format_currency($item->product_discount_amount) }}</td>
                                            <td class="text-right font-weight-bold">{{ format_currency($item->sub_total) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <th colspan="4" class="text-right">Tổng tiền đơn hàng:</th>
                                        <th class="text-right text-success h5 mb-0">{{ format_currency($sale->total_amount) }}</th>
                                    </tr>
                                    <tr>
                                        <td colspan="4" class="text-right text-muted">Đã thu:</td>
                                        <td class="text-right font-weight-bold">{{ format_currency($sale->paid_amount) }}</td>
                                    </tr>
                                    <tr>
                                        <td colspan="4" class="text-right text-muted">Còn phải thu:</td>
                                        <td class="text-right font-weight-bold text-danger">{{ format_currency($sale->due_amount) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>

                @includeIf('sale::shipments._sale-panel', ['sale' => $sale])
            </div>

            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-header font-weight-bold">
                        <i class="bi bi-person-lines-fill text-primary mr-1" aria-hidden="true"></i> Thông tin giao nhận
                    </div>
                    <div class="card-body">
                        <div class="mb-2">
                            <span class="text-muted small d-block">Người nhận hàng</span>
                            <strong>{{ $sale->shipping_receiver_name ?: $sale->customer_name }}</strong>
                        </div>
                        <div class="mb-2">
                            <span class="text-muted small d-block">Số điện thoại</span>
                            <strong>{{ $sale->shipping_receiver_phone ?: '—' }}</strong>
                        </div>
                        <div class="mb-2">
                            <span class="text-muted small d-block">Địa chỉ 2 cấp (Tỉnh/Thành — Xã/Phường)</span>
                            <span>{{ $sale->formatted_shipping_address ?: '—' }}</span>
                        </div>
                        <div class="mb-2">
                            <span class="text-muted small d-block">Phương thức thanh toán</span>
                            <strong>{{ format_payment_method_vi($sale->payment_method) }}</strong>
                            @if($sale->payment_ref)
                                <div class="small text-muted">Mã tham chiếu CK: <code>{{ $sale->payment_ref }}</code></div>
                            @endif
                        </div>
                        @if($sale->note)
                            <div class="mb-0">
                                <span class="text-muted small d-block">Ghi chú</span>
                                <span>{{ $sale->note }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                @can('manage_online_orders')
                    @if(in_array($sale->status, ['Pending', 'Confirmed'], true))
                        <div class="card mb-3">
                            <div class="card-header font-weight-bold">
                                <i class="bi bi-lightning-charge text-success mr-1" aria-hidden="true"></i> Xử lý đơn hàng
                            </div>
                            <div class="card-body">
                                @if($sale->status === 'Pending')
                                    <form action="{{ route('online-orders.confirm', $sale->id) }}" method="POST" class="mb-2">
                                        @csrf
                                        <button type="submit" class="btn btn-info btn-block font-weight-bold">
                                            <i class="bi bi-box-arrow-right mr-1" aria-hidden="true"></i>
                                            Xác nhận đơn &amp; Trừ tồn kho
                                        </button>
                                    </form>
                                @endif

                                <form action="{{ route('online-orders.complete', $sale->id) }}" method="POST" class="mb-3">
                                    @csrf
                                    <input type="hidden" name="collect_payment" value="1">
                                    <button type="submit" class="btn btn-success btn-block font-weight-bold">
                                        <i class="bi bi-check2-circle mr-1" aria-hidden="true"></i>
                                        Hoàn thành đơn &amp; Thu đủ tiền
                                    </button>
                                </form>

                                <hr>

                                <form
                                    action="{{ route('online-orders.cancel', $sale->id) }}"
                                    method="POST"
                                    onsubmit="return confirm('Xác nhận hủy đơn đặt hàng {{ $sale->reference }}?');"
                                >
                                    @csrf
                                    <div class="form-group mb-2">
                                        <label for="cancel_reason" class="small text-muted mb-1">Lý do hủy đơn (nếu có)</label>
                                        <input
                                            type="text"
                                            id="cancel_reason"
                                            name="reason"
                                            class="form-control form-control-sm"
                                            placeholder="VD: Khách đổi ý, không liên lạc được..."
                                        >
                                    </div>
                                    <button type="submit" class="btn btn-outline-danger btn-sm btn-block">
                                        <i class="bi bi-x-circle mr-1" aria-hidden="true"></i>
                                        Hủy đơn {{ $sale->stock_deducted_at ? '(Hoàn lại tồn kho)' : '' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endif
                @endcan
            </div>
        </div>
    </div>
@endsection
