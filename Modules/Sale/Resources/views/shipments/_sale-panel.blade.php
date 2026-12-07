@canany(['access_shipments', 'manage_shipments'])
    @php
        $shipmentsList = $sale->relationLoaded('shipments')
            ? $sale->shipments
            : (\Illuminate\Support\Facades\Schema::hasTable('shipments')
                ? $sale->shipments()->with(['cashVoucher', 'feeVoucher'])->get()
                : collect());

        $activeShipment = $shipmentsList->first(static function ($s) {
            return !in_array((string) $s->status, ['cancelled', 'returned'], true) && !empty($s->tracking_code);
        });

        $resolvedCustomer = $customer ?? ($sale->customer_id ? \Modules\People\Entities\Customer::find($sale->customer_id) : null);
        $defaultReceiverName = old(
            'receiver_name',
            $sale->shipping_receiver_name
                ?: (($resolvedCustomer && (int) $resolvedCustomer->id !== 1) ? $resolvedCustomer->customer_name : $sale->customer_name)
        );
        $defaultReceiverPhone = old(
            'receiver_phone',
            $sale->shipping_receiver_phone
                ?: (($resolvedCustomer && $resolvedCustomer->customer_phone !== '0000000000') ? $resolvedCustomer->customer_phone : '')
        );
        $defaultReceiverAddress = old(
            'receiver_address',
            $sale->formatted_shipping_address
                ?: ($sale->shipping_address_detail ?: ($resolvedCustomer?->address ?? ''))
        );
        $defaultCodVnd = old('cod_amount', max(0, (int) round((float) $sale->due_amount)));
        $defaultWeightGrams = old('weight_grams', 500);
        $defaultProvider = old('provider', config('services.shipping.default', 'ghn'));
        $defaultFeePayer = old('fee_payer', 'shop');
        $flashedQuote = session('shipping_quote');
    @endphp

    <div class="card mb-3" data-testid="sale-shipping-panel">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
            <strong>
                <i class="bi bi-truck text-primary mr-1" aria-hidden="true"></i>
                Vận chuyển &amp; Đối soát thu hộ COD
            </strong>
            @can('access_shipments')
                <a href="{{ route('shipments.index') }}" class="btn btn-sm btn-outline-secondary">
                    Danh sách vận đơn
                </a>
            @endcan
        </div>

        <div class="card-body">
            @if(is_array($flashedQuote) && (int) ($flashedQuote['sale_id'] ?? 0) === (int) $sale->id)
                <div class="alert alert-info py-2 mb-3" data-testid="shipping-quote-banner">
                    <i class="bi bi-calculator mr-1" aria-hidden="true"></i>
                    Báo phí dự kiến hãng <strong>{{ strtoupper((string) ($flashedQuote['provider'] ?? '')) }}</strong>:
                    <strong>{{ $flashedQuote['formatted_fee'] ?? '' }}</strong>
                    @if(!empty($flashedQuote['service_name']))
                        ({{ $flashedQuote['service_name'] }})
                    @endif
                </div>
            @endif

            @if($shipmentsList->isNotEmpty())
                <div class="table-responsive mb-3">
                    <table class="table table-bordered table-sm mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Hãng &amp; Mã vận đơn</th>
                                <th>Người nhận</th>
                                <th class="text-right">Phí vận chuyển</th>
                                <th class="text-right">Tiền thu hộ COD</th>
                                <th class="text-center">Trạng thái</th>
                                <th class="text-center">Đối soát Sổ quỹ</th>
                                <th class="text-right">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($shipmentsList as $shipment)
                                <tr data-testid="sale-shipment-row-{{ $shipment->id }}">
                                    <td class="align-middle text-nowrap">
                                        <span class="badge badge-dark mr-1">{{ $shipment->provider_short_label }}</span>
                                        <strong>{{ $shipment->tracking_code ?: ('#' . $shipment->id) }}</strong>
                                        <div class="small text-muted">{{ number_format($shipment->weight_grams, 0, ',', '.') }} g</div>
                                    </td>
                                    <td class="align-middle small">
                                        <div class="font-weight-bold">{{ $shipment->receiver_name }} — {{ $shipment->receiver_phone }}</div>
                                        <div class="text-muted">{{ $shipment->receiver_address }}</div>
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
                                    </td>
                                    <td class="align-middle text-center small">
                                        @if($shipment->cod_reconciled_at)
                                            <span class="badge badge-success">Đã đối soát COD</span>
                                            @if($shipment->cashVoucher)
                                                <div class="text-muted mt-1">Thu: <strong>{{ $shipment->cashVoucher->code }}</strong></div>
                                            @endif
                                            @if($shipment->feeVoucher)
                                                <div class="text-muted">Chi cước: <strong>{{ $shipment->feeVoucher->code }}</strong></div>
                                            @endif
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
                                            title="Mở nhãn giao hàng khổ A6"
                                        >
                                            <i class="bi bi-printer" aria-hidden="true"></i> Nhãn A6
                                        </a>
                                        <a
                                            href="{{ route('shipments.label', ['shipment' => $shipment->id, 'size' => 'k80']) }}"
                                            target="_blank"
                                            rel="noopener"
                                            class="btn btn-sm btn-outline-secondary ml-1"
                                            title="Mở nhãn giao hàng khổ K80"
                                        >
                                            K80
                                        </a>

                                        @can('manage_shipments')
                                            @if(!in_array($shipment->status, ['cancelled', 'returned'], true) && !$shipment->cod_reconciled_at)
                                                <form action="{{ route('shipments.sync', $shipment->id) }}" method="POST" class="d-inline ml-1">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-info" title="Đồng bộ trạng thái mới nhất từ hãng vận chuyển">
                                                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Đồng bộ
                                                    </button>
                                                </form>
                                            @endif

                                            @if($shipment->canReconcileCod())
                                                <form
                                                    action="{{ route('shipments.reconcile-cod', $shipment->id) }}"
                                                    method="POST"
                                                    class="d-inline ml-1"
                                                    onsubmit="return confirm('Xác nhận đối soát thu hộ COD và ghi phiếu thu vào Sổ quỹ?');"
                                                >
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-success font-weight-bold" title="Đối soát COD và lập phiếu thu Sổ quỹ">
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
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hủy vận đơn trên hệ thống hãng vận chuyển">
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

            @can('manage_shipments')
                @if($sale->status !== 'Cancelled' && $activeShipment === null)
                    <form action="{{ route('sales.shipments.store', $sale->id) }}" method="POST" data-testid="create-shipment-form">
                        @csrf
                        <input type="hidden" name="sale_id" value="{{ $sale->id }}">
                        <div class="font-weight-bold mb-2">
                            <i class="bi bi-box-seam mr-1 text-success" aria-hidden="true"></i>
                            Đẩy đơn sang hãng vận chuyển (GHN / GHTK)
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label for="ship_provider_{{ $sale->id }}" class="small font-weight-bold">Hãng vận chuyển</label>
                                <select id="ship_provider_{{ $sale->id }}" name="provider" class="form-control form-control-sm">
                                    <option value="ghn" {{ $defaultProvider === 'ghn' ? 'selected' : '' }}>Giao Hàng Nhanh (GHN)</option>
                                    <option value="ghtk" {{ $defaultProvider === 'ghtk' ? 'selected' : '' }}>Giao Hàng Tiết Kiệm (GHTK)</option>
                                </select>
                            </div>
                            <div class="form-group col-md-3">
                                <label for="ship_fee_payer_{{ $sale->id }}" class="small font-weight-bold">Người trả cước phí</label>
                                <select id="ship_fee_payer_{{ $sale->id }}" name="fee_payer" class="form-control form-control-sm">
                                    <option value="shop" {{ $defaultFeePayer === 'shop' ? 'selected' : '' }}>Cửa hàng trả phí</option>
                                    <option value="buyer" {{ $defaultFeePayer === 'buyer' ? 'selected' : '' }}>Người nhận trả phí</option>
                                </select>
                            </div>
                            <div class="form-group col-md-3">
                                <label for="ship_weight_{{ $sale->id }}" class="small font-weight-bold">Khối lượng (gram)</label>
                                <input
                                    type="number"
                                    id="ship_weight_{{ $sale->id }}"
                                    name="weight_grams"
                                    value="{{ $defaultWeightGrams }}"
                                    min="1"
                                    max="500000"
                                    class="form-control form-control-sm"
                                >
                            </div>
                            <div class="form-group col-md-3">
                                <label for="ship_cod_{{ $sale->id }}" class="small font-weight-bold">Tiền thu hộ COD (₫)</label>
                                <input
                                    type="number"
                                    id="ship_cod_{{ $sale->id }}"
                                    name="cod_amount"
                                    value="{{ $defaultCodVnd }}"
                                    min="0"
                                    class="form-control form-control-sm"
                                >
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label for="ship_name_{{ $sale->id }}" class="small font-weight-bold">Họ tên người nhận</label>
                                <input
                                    type="text"
                                    id="ship_name_{{ $sale->id }}"
                                    name="receiver_name"
                                    value="{{ $defaultReceiverName }}"
                                    class="form-control form-control-sm"
                                    placeholder="Nhập họ tên người nhận hàng"
                                >
                            </div>
                            <div class="form-group col-md-4">
                                <label for="ship_phone_{{ $sale->id }}" class="small font-weight-bold">Số điện thoại người nhận</label>
                                <input
                                    type="text"
                                    id="ship_phone_{{ $sale->id }}"
                                    name="receiver_phone"
                                    value="{{ $defaultReceiverPhone }}"
                                    class="form-control form-control-sm"
                                    placeholder="Nhập số điện thoại liên hệ"
                                >
                            </div>
                            <div class="form-group col-md-4">
                                <label for="ship_note_{{ $sale->id }}" class="small font-weight-bold">Ghi chú giao hàng</label>
                                <input
                                    type="text"
                                    id="ship_note_{{ $sale->id }}"
                                    name="note"
                                    value="{{ old('note', $sale->note) }}"
                                    class="form-control form-control-sm"
                                    placeholder="VD: Giao giờ hành chính, gọi trước khi giao"
                                >
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="ship_addr_{{ $sale->id }}" class="small font-weight-bold">Địa chỉ nhận hàng chi tiết</label>
                            <input
                                type="text"
                                id="ship_addr_{{ $sale->id }}"
                                name="receiver_address"
                                value="{{ $defaultReceiverAddress }}"
                                class="form-control form-control-sm"
                                placeholder="Số nhà, đường, xã/phường, tỉnh/thành phố"
                            >
                        </div>

                        <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                            <button
                                type="submit"
                                formaction="{{ route('shipments.quote') }}"
                                class="btn btn-sm btn-outline-primary font-weight-bold"
                            >
                                <i class="bi bi-calculator mr-1" aria-hidden="true"></i> Báo phí vận chuyển
                            </button>
                            <button type="submit" class="btn btn-sm btn-primary font-weight-bold">
                                <i class="bi bi-send-check mr-1" aria-hidden="true"></i> Tạo vận đơn giao hàng
                            </button>
                        </div>
                    </form>
                @endif
            @endcan
        </div>
    </div>
@endcanany
