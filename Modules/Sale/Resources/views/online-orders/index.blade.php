@extends('layouts.app')

@section('title', 'Đơn đặt hàng trực tuyến')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Đơn đặt hàng Online</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <x-page-header
            title="Đơn đặt hàng Online"
            subtitle="Tiếp nhận đơn từ trang /shop: đơn chờ xác nhận chưa trừ tồn kho; bấm Xác nhận đơn để xuất kho và xử lý giao hàng."
            icon="bi bi-globe2"
        >
            <x-slot name="actions">
                <a href="{{ route('shop.index') }}" target="_blank" rel="noopener" class="btn btn-outline-primary">
                    <i class="bi bi-box-arrow-up-right mr-1" aria-hidden="true"></i> Mở trang cửa hàng (/shop)
                </a>
            </x-slot>
        </x-page-header>

        @include('utils.alerts')

        <div class="card nd-filter-bar mb-3">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap: 10px;">
                    <div class="nav nav-pills" role="tablist">
                        @php
                            $tabs = [
                                '' => ['label' => 'Tất cả', 'count' => $statusCounts['all'] ?? 0, 'badge' => 'secondary'],
                                'Pending' => ['label' => 'Chờ xác nhận', 'count' => $statusCounts['Pending'] ?? 0, 'badge' => 'warning'],
                                'Confirmed' => ['label' => 'Đã xác nhận', 'count' => $statusCounts['Confirmed'] ?? 0, 'badge' => 'info'],
                                'Completed' => ['label' => 'Hoàn thành', 'count' => $statusCounts['Completed'] ?? 0, 'badge' => 'success'],
                                'Cancelled' => ['label' => 'Đã hủy', 'count' => $statusCounts['Cancelled'] ?? 0, 'badge' => 'secondary'],
                            ];
                        @endphp
                        @foreach($tabs as $tabKey => $tabMeta)
                            <a
                                href="{{ route('online-orders.index', array_filter(['status' => $tabKey, 'q' => $search])) }}"
                                class="btn btn-sm mr-1 mb-1 {{ $statusFilter === $tabKey ? 'btn-primary' : 'btn-outline-secondary' }}"
                            >
                                {{ $tabMeta['label'] }}
                                <span class="badge badge-light ml-1">{{ $tabMeta['count'] }}</span>
                            </a>
                        @endforeach
                    </div>

                    <form action="{{ route('online-orders.index') }}" method="GET" class="form-inline">
                        @if($statusFilter !== '')
                            <input type="hidden" name="status" value="{{ $statusFilter }}">
                        @endif
                        <input
                            type="search"
                            name="q"
                            value="{{ $search }}"
                            class="form-control form-control-sm mr-2"
                            placeholder="Tìm mã đơn, tên, SĐT..."
                            aria-label="Tìm kiếm đơn đặt hàng trực tuyến"
                        >
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="bi bi-search mr-1" aria-hidden="true"></i> Tìm kiếm
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                @if($orders->isEmpty())
                    <div class="p-3">
                        <x-empty-state
                            data-testid="empty-state-online-orders"
                            icon="bi bi-globe2"
                            title="Chưa có đơn đặt hàng trực tuyến nào"
                            description="Chia sẻ đường dẫn trang cửa hàng (/shop) lên Zalo hoặc Facebook để khách hàng xem danh mục và đặt đơn trực tiếp."
                            action-label="Xem trang cửa hàng (/shop)"
                            :action-url="route('shop.index')"
                            action-icon="bi bi-shop"
                        />
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mã đơn</th>
                                    <th>Thời gian đặt</th>
                                    <th>Khách nhận hàng</th>
                                    <th>Địa chỉ giao hàng</th>
                                    <th>Thanh toán</th>
                                    <th class="text-center">Tồn kho</th>
                                    <th class="text-center">Trạng thái</th>
                                    <th class="text-right">Tổng tiền</th>
                                    <th class="text-right">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($orders as $order)
                                    <tr data-testid="online-order-row-{{ $order->id }}">
                                        <td class="font-weight-bold text-nowrap">
                                            <a href="{{ route('online-orders.show', $order->id) }}">{{ $order->reference }}</a>
                                            <div class="small text-muted">{{ $order->saleDetails->sum('quantity') }} sản phẩm</div>
                                        </td>
                                        <td class="small text-nowrap">
                                            {{ \Illuminate\Support\Carbon::parse($order->created_at ?? $order->date)->format('d/m/Y H:i') }}
                                        </td>
                                        <td>
                                            <div class="font-weight-bold">{{ $order->shipping_receiver_name ?: $order->customer_name }}</div>
                                            <div class="small text-muted">{{ $order->shipping_receiver_phone }}</div>
                                        </td>
                                        <td class="small">
                                            {{ $order->formatted_shipping_address ?: '—' }}
                                        </td>
                                        <td class="small">
                                            <div>{{ format_payment_method_vi($order->payment_method) }}</div>
                                            <span class="badge badge-{{ $order->payment_status === 'Paid' ? 'success' : ($order->payment_status === 'Partial' ? 'info' : 'secondary') }}">
                                                {{ $order->payment_status === 'Paid' ? 'Đã thanh toán' : ($order->payment_status === 'Partial' ? 'Thanh toán một phần' : 'Chưa thu tiền') }}
                                            </span>
                                        </td>
                                        <td class="text-center small">
                                            @if($order->stock_deducted_at)
                                                <span class="badge badge-success">Đã trừ kho</span>
                                            @else
                                                <span class="badge badge-light border text-muted">Chưa trừ kho</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="badge badge-{{ $order->status_badge_class }}">
                                                {{ $order->status_label_vi }}
                                            </span>
                                        </td>
                                        <td class="text-right font-weight-bold text-nowrap">
                                            {{ format_currency($order->total_amount) }}
                                        </td>
                                        <td class="text-right text-nowrap">
                                            <a href="{{ route('online-orders.show', $order->id) }}" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye" aria-hidden="true"></i> Chi tiết
                                            </a>

                                            @can('manage_online_orders')
                                                @if($order->status === 'Pending')
                                                    <form action="{{ route('online-orders.confirm', $order->id) }}" method="POST" class="d-inline ml-1">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-info" title="Xác nhận đơn và trừ tồn kho">
                                                            <i class="bi bi-check2" aria-hidden="true"></i> Xác nhận
                                                        </button>
                                                    </form>
                                                @endif

                                                @if($order->status === 'Confirmed')
                                                    <form action="{{ route('online-orders.complete', $order->id) }}" method="POST" class="d-inline ml-1">
                                                        @csrf
                                                        <input type="hidden" name="collect_payment" value="1">
                                                        <button type="submit" class="btn btn-sm btn-success" title="Hoàn thành đơn và ghi nhận thu tiền">
                                                            <i class="bi bi-check2-all" aria-hidden="true"></i> Hoàn thành
                                                        </button>
                                                    </form>
                                                @endif

                                                @if(in_array($order->status, ['Pending', 'Confirmed'], true))
                                                    <form
                                                        action="{{ route('online-orders.cancel', $order->id) }}"
                                                        method="POST"
                                                        class="d-inline ml-1"
                                                        onsubmit="return confirm('Xác nhận hủy đơn đặt hàng {{ $order->reference }}?');"
                                                    >
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hủy đơn đặt hàng">
                                                            <i class="bi bi-x-circle" aria-hidden="true"></i> Hủy
                                                        </button>
                                                    </form>
                                                @endif
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            @if($orders->hasPages())
                <div class="card-footer">
                    {{ $orders->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
