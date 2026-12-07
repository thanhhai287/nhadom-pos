@extends('layouts.app')

@section('title', 'Quản lý vận đơn giao hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Vận đơn giao hàng</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <x-page-header
            title="Vận đơn giao hàng & Đối soát COD"
            subtitle="Theo dõi trạng thái giao hàng GHN / GHTK, in nhãn vận đơn khổ A6 / K80 và đối soát tiền thu hộ COD vào Sổ quỹ."
            icon="bi bi-truck"
        >
            <x-slot name="actions">
                @can('access_online_orders')
                    <a href="{{ route('online-orders.index') }}" class="btn btn-outline-primary mr-1">
                        <i class="bi bi-globe2 mr-1" aria-hidden="true"></i> Đơn đặt hàng Online
                    </a>
                @endcan
                @can('access_cashbook')
                    <a href="{{ route('cashbook.index') }}" class="btn btn-outline-success">
                        <i class="bi bi-wallet2 mr-1" aria-hidden="true"></i> Mở Sổ quỹ
                    </a>
                @endcan
            </x-slot>
        </x-page-header>

        @include('utils.alerts')

        @if(!($providerStatuses['ghn'] ?? false) && !($providerStatuses['ghtk'] ?? false))
            <div class="alert alert-warning d-flex align-items-center mb-3" role="alert">
                <i class="bi bi-exclamation-triangle-fill mr-2" aria-hidden="true"></i>
                <div>
                    <strong>Chưa cấu hình tài khoản hãng vận chuyển:</strong>
                    Vui lòng khai báo biến môi trường kết nối GHN hoặc GHTK trên máy chủ trước khi đẩy vận đơn trực tiếp.
                </div>
            </div>
        @endif

        <div class="row mb-3">
            <div class="col-md-4 mb-2 mb-md-0">
                <div class="card h-100 border-left-primary">
                    <div class="card-body py-3">
                        <div class="text-muted small">Tổng số vận đơn</div>
                        <div class="h4 font-weight-bold mb-0">{{ number_format($statusCounts['all'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-2 mb-md-0">
                <div class="card h-100 border-left-info">
                    <div class="card-body py-3">
                        <div class="text-muted small">Đang trên đường giao</div>
                        <div class="h4 font-weight-bold text-primary mb-0">{{ number_format($statusCounts['delivering'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100 border-left-warning">
                    <div class="card-body py-3">
                        <div class="text-muted small">Đã giao chờ đối soát COD ({{ $statusCounts['unreconciled_cod'] ?? 0 }} đơn)</div>
                        <div class="h4 font-weight-bold text-danger mb-0">{{ format_currency($unreconciledCodVnd ?? 0) }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap: 10px;">
                    <div class="nav nav-pills" role="tablist">
                        @php
                            $tabs = [
                                '' => ['label' => 'Tất cả', 'count' => $statusCounts['all'] ?? 0],
                                'ready_to_pick' => ['label' => 'Chờ lấy hàng', 'count' => $statusCounts['ready_to_pick'] ?? 0],
                                'delivering' => ['label' => 'Đang giao hàng', 'count' => $statusCounts['delivering'] ?? 0],
                                'delivered' => ['label' => 'Đã giao hàng', 'count' => $statusCounts['delivered'] ?? 0],
                                'unreconciled_cod' => ['label' => 'Chờ đối soát COD', 'count' => $statusCounts['unreconciled_cod'] ?? 0],
                                'cancelled' => ['label' => 'Đã hủy / Hoàn', 'count' => $statusCounts['cancelled'] ?? 0],
                            ];
                        @endphp
                        @foreach($tabs as $tabKey => $tabMeta)
                            <a
                                href="{{ route('shipments.index', array_filter(['status' => $tabKey, 'provider' => $providerFilter, 'cod_status' => $codStatusFilter ?? '', 'q' => $search])) }}"
                                class="btn btn-sm mr-1 mb-1 {{ $statusFilter === $tabKey ? 'btn-primary' : 'btn-outline-secondary' }}"
                            >
                                {{ $tabMeta['label'] }}
                                <span class="badge badge-light ml-1">{{ $tabMeta['count'] }}</span>
                            </a>
                        @endforeach
                    </div>

                    <form action="{{ route('shipments.index') }}" method="GET" class="form-inline">
                        @if($statusFilter !== '')
                            <input type="hidden" name="status" value="{{ $statusFilter }}">
                        @endif
                        <select
                            name="provider"
                            class="form-control form-control-sm mr-2 mb-1 mb-sm-0"
                            aria-label="Lọc theo hãng vận chuyển"
                        >
                            <option value="">Tất cả hãng</option>
                            <option value="ghn" {{ $providerFilter === 'ghn' ? 'selected' : '' }}>Giao Hàng Nhanh (GHN)</option>
                            <option value="ghtk" {{ $providerFilter === 'ghtk' ? 'selected' : '' }}>Giao Hàng Tiết Kiệm (GHTK)</option>
                        </select>
                        <select
                            name="cod_status"
                            class="form-control form-control-sm mr-2 mb-1 mb-sm-0"
                            aria-label="Lọc theo trạng thái đối soát COD"
                        >
                            <option value="">Tất cả đối soát COD</option>
                            <option value="unreconciled" {{ ($codStatusFilter ?? '') === 'unreconciled' ? 'selected' : '' }}>Chờ đối soát COD</option>
                            <option value="reconciled" {{ ($codStatusFilter ?? '') === 'reconciled' ? 'selected' : '' }}>Đã đối soát COD</option>
                            <option value="no_cod" {{ ($codStatusFilter ?? '') === 'no_cod' ? 'selected' : '' }}>Không thu hộ</option>
                        </select>
                        <input
                            type="search"
                            name="q"
                            value="{{ $search }}"
                            class="form-control form-control-sm mr-2"
                            placeholder="Tìm mã vận đơn, mã đơn, SĐT..."
                            aria-label="Tìm kiếm vận đơn giao hàng"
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
                @if($shipments->isEmpty())
                    <div class="p-3">
                        <x-empty-state
                            data-testid="empty-state-shipments"
                            icon="bi bi-truck"
                            title="Chưa có vận đơn giao hàng nào"
                            description="Mở chi tiết đơn đặt hàng trực tuyến hoặc đơn bán hàng để báo phí, tạo vận đơn GHN / GHTK và in nhãn giao hàng."
                            action-label="Xem đơn đặt hàng Online"
                            :action-url="route('online-orders.index')"
                            action-icon="bi bi-globe2"
                        />
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mã vận đơn</th>
                                    <th>Đơn hàng</th>
                                    <th>Người nhận &amp; Địa chỉ</th>
                                    <th class="text-right">Phí giao hàng</th>
                                    <th class="text-right">Thu hộ COD</th>
                                    <th class="text-center">Trạng thái</th>
                                    <th class="text-center">Đối soát Sổ quỹ</th>
                                    <th class="text-right">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($shipments as $shipment)
                                    <tr data-testid="shipment-row-{{ $shipment->id }}">
                                        <td class="align-middle text-nowrap">
                                            <span class="badge badge-dark mr-1">{{ $shipment->provider_short_label }}</span>
                                            <strong>{{ $shipment->tracking_code ?: ('#' . $shipment->id) }}</strong>
                                            <div class="small text-muted">
                                                {{ $shipment->created_at?->format('d/m/Y H:i') }} • {{ number_format($shipment->weight_grams, 0, ',', '.') }} g
                                            </div>
                                        </td>
                                        <td class="align-middle text-nowrap">
                                            @if($shipment->sale)
                                                @if($shipment->sale->channel === 'online' && auth()->user()->can('access_online_orders'))
                                                    <a href="{{ route('online-orders.show', $shipment->sale_id) }}" class="font-weight-bold">
                                                        {{ $shipment->sale->reference }}
                                                    </a>
                                                @else
                                                    <a href="{{ route('sales.show', $shipment->sale_id) }}" class="font-weight-bold">
                                                        {{ $shipment->sale->reference }}
                                                    </a>
                                                @endif
                                                <div class="small text-muted">{{ $shipment->sale->status_label_vi }}</div>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="align-middle small">
                                            <div class="font-weight-bold">{{ $shipment->receiver_name }} — {{ $shipment->receiver_phone }}</div>
                                            <div class="text-muted">{{ $shipment->receiver_address }}</div>
                                            @if($shipment->error_message)
                                                <div class="text-danger mt-1">
                                                    <i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ $shipment->error_message }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="align-middle text-right text-nowrap">
                                            <div>{{ format_currency($shipment->shipping_fee) }}</div>
                                            <div class="small text-muted">{{ $shipment->fee_payer_label_vi }}</div>
                                        </td>
                                        <td class="align-middle text-right font-weight-bold text-nowrap">
                                            {{ format_currency($shipment->cod_amount) }}
                                        </td>
                                        <td class="align-middle text-center">
                                            <span class="badge badge-{{ $shipment->status_badge_class }}">
                                                {{ $shipment->status_label_vi }}
                                            </span>
                                            @if($shipment->delivered_at)
                                                <div class="small text-muted mt-1">{{ $shipment->delivered_at->format('d/m/Y H:i') }}</div>
                                            @endif
                                        </td>
                                        <td class="align-middle text-center small">
                                            @if($shipment->cod_reconciled_at)
                                                <span class="badge badge-success">Đã đối soát</span>
                                                @if($shipment->cashVoucher)
                                                    <div class="mt-1">Thu: <strong>{{ $shipment->cashVoucher->code }}</strong></div>
                                                @endif
                                                @if($shipment->feeVoucher)
                                                    <div>Chi cước: <strong>{{ $shipment->feeVoucher->code }}</strong></div>
                                                @endif
                                                <div class="text-muted">{{ $shipment->cod_reconciled_at->format('d/m/Y H:i') }}</div>
                                            @elseif((int) $shipment->getRawOriginal('cod_amount') > 0)
                                                <span class="badge badge-warning">Chưa đối soát</span>
                                            @else
                                                <span class="text-muted">Không thu hộ</span>
                                            @endif
                                        </td>
                                        <td class="align-middle text-right text-nowrap">
                                            <a
                                                href="{{ route('shipments.label', ['shipment' => $shipment->id, 'size' => 'a6']) }}"
                                                target="_blank"
                                                rel="noopener"
                                                class="btn btn-sm btn-outline-dark"
                                                title="In nhãn giao hàng khổ A6"
                                            >
                                                <i class="bi bi-printer" aria-hidden="true"></i> Nhãn A6
                                            </a>
                                            <a
                                                href="{{ route('shipments.label', ['shipment' => $shipment->id, 'size' => 'k80']) }}"
                                                target="_blank"
                                                rel="noopener"
                                                class="btn btn-sm btn-outline-secondary ml-1"
                                                title="In nhãn giao hàng khổ K80"
                                            >
                                                K80
                                            </a>

                                            @can('manage_shipments')
                                                @if(!in_array($shipment->status, ['cancelled', 'returned'], true) && !$shipment->cod_reconciled_at)
                                                    <form action="{{ route('shipments.sync', $shipment->id) }}" method="POST" class="d-inline ml-1">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-info" title="Đồng bộ trạng thái từ hãng vận chuyển">
                                                            <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Đồng bộ
                                                        </button>
                                                    </form>
                                                @endif

                                                @if($shipment->canReconcileCod())
                                                    <form
                                                        action="{{ route('shipments.reconcile-cod', $shipment->id) }}"
                                                        method="POST"
                                                        class="d-inline ml-1"
                                                        onsubmit="return confirm('Xác nhận đối soát COD {{ format_currency($shipment->cod_amount) }} vào Sổ quỹ?');"
                                                    >
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-success font-weight-bold" title="Đối soát COD và sinh phiếu thu vào Sổ quỹ">
                                                            <i class="bi bi-cash-coin" aria-hidden="true"></i> Đối soát COD
                                                        </button>
                                                    </form>
                                                @endif

                                                @if($shipment->canCancel())
                                                    <form
                                                        action="{{ route('shipments.cancel', $shipment->id) }}"
                                                        method="POST"
                                                        class="d-inline ml-1"
                                                        onsubmit="return confirm('Xác nhận hủy vận đơn {{ $shipment->tracking_code }}?');"
                                                    >
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hủy vận đơn">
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
            @if($shipments->hasPages())
                <div class="card-footer">
                    {{ $shipments->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
