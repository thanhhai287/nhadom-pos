<div>
    <div>
        @if (session()->has('message'))
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <div class="alert-body">
                    <span>{{ session('message') }}</span>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">×</span>
                    </button>
                </div>
            </div>
        @endif
        <div class="table-responsive position-relative">
            <div wire:loading.flex class="col-12 position-absolute justify-content-center align-items-center" style="top:0;right:0;left:0;bottom:0;background-color: rgba(255,255,255,0.5);z-index: 99;">
                <div class="spinner-border text-primary" role="status">
                    <span class="sr-only">Đang tải...</span>
                </div>
            </div>
            <table class="table table-bordered">
                <thead class="thead-dark">
                <tr>
                    <th class="align-middle">Sản phẩm</th>
                    <th class="align-middle text-center" style="width: 170px;">Đơn vị tính</th>
                    <th class="align-middle text-center" style="width: 160px;">Đơn giá (₫)</th>
                    <th class="align-middle text-center" style="width: 170px;">Số lượng</th>
                    <th class="align-middle text-center">Thành tiền</th>
                    <th class="align-middle text-center" style="width: 70px;">Xóa</th>
                </tr>
                </thead>
                <tbody>
                    @if($cart_items->isNotEmpty())
                        @foreach($cart_items as $cart_item)
                            @php
                                $opts = $cart_item->options->all();
                                $productUnits = $units_by_product->get((int) $cart_item->id, collect());
                                $productVariants = isset($variants_by_product) ? $variants_by_product->get((int) $cart_item->id, collect()) : collect();
                                $currentRatio = (int) ($opts['unit_ratio'] ?? 1);
                            @endphp
                            <tr>
                                <td class="align-middle">
                                    <strong>{{ $cart_item->name }}</strong>
                                    @if($productVariants->isNotEmpty())
                                        <div class="mt-1" style="max-width: 240px;">
                                            <select class="form-control form-control-sm"
                                                    wire:change="changeVariant('{{ $cart_item->rowId }}', $event.target.value)">
                                                @foreach($productVariants as $varOpt)
                                                    <option value="{{ $varOpt->id }}"
                                                        {{ (int) ($opts['variant_id'] ?? 0) === (int) $varOpt->id ? 'selected' : '' }}>
                                                        {{ $varOpt->variant_label }} ({{ $varOpt->sku }} — Tồn: {{ (int) $varOpt->quantity }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @elseif(!empty($opts['variant_label']))
                                        <span class="badge badge-info ml-1">{{ $opts['variant_label'] }}</span>
                                    @endif
                                    @if(!empty($opts['code']))
                                        <div class="small text-muted">{{ $opts['code'] }}</div>
                                    @endif
                                </td>

                                <td class="align-middle text-center">
                                    @if($productUnits->count() > 1)
                                        <select class="form-control form-control-sm"
                                                wire:change="changeUnit('{{ $cart_item->rowId }}', $event.target.value)">
                                            @foreach($productUnits as $uOption)
                                                <option value="{{ $uOption->id }}"
                                                    {{ (int) ($opts['product_unit_id'] ?? 0) === (int) $uOption->id ? 'selected' : '' }}>
                                                    {{ $uOption->unit_name }}{{ (int) $uOption->ratio > 1 ? ' (x' . $uOption->ratio . ')' : '' }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @else
                                        <span>{{ $opts['unit_name'] ?? $opts['unit'] ?? 'Cái' }}</span>
                                    @endif
                                    @if($currentRatio > 1)
                                        <div class="small text-muted">= {{ number_format($cart_item->qty * $currentRatio) }} ĐV cơ bản</div>
                                    @endif
                                </td>

                                <td class="align-middle text-center">
                                    <input type="number"
                                           min="0"
                                           step="1"
                                           class="form-control form-control-sm text-right"
                                           wire:model.lazy="unit_price_input.{{ $cart_item->rowId }}"
                                           wire:change="updateUnitPrice('{{ $cart_item->rowId }}')">
                                </td>

                                <td class="align-middle">
                                    @include('livewire.includes.product-cart-quantity')
                                </td>

                                <td class="align-middle text-center font-weight-bold">
                                    {{ format_currency($cart_item->options->sub_total) }}
                                </td>

                                <td class="align-middle text-center">
                                    <a href="#" wire:click.prevent="removeItem('{{ $cart_item->rowId }}')" title="Xóa dòng">
                                        <i class="bi bi-x-circle font-2xl text-danger"></i>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    @else
                        <tr>
                            <td colspan="6" class="text-center">
                                <span class="text-danger">
                                    Vui lòng tìm và chọn sản phẩm ở ô tìm kiếm phía trên!
                                </span>
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>

    <div class="row justify-content-md-end">
        <div class="col-md-5 d-flex justify-content-end">
            <span class="font-weight-bold text-right">
                Tổng cộng giá trị đơn hàng:
                <span class="text-danger">{{ format_currency(Cart::instance($cart_instance)->total()) }}</span>
            </span>
        </div>
    </div>

    <input type="hidden" name="total_amount" value="{{ Cart::instance($cart_instance)->total() }}">

    <div class="form-row">
        <div class="col-lg-4">
            <div class="form-group">
                <input wire:model.lazy="global_tax" type="hidden" class="form-control" name="tax_percentage" min="0" max="100" value="{{ $global_tax }}" required>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="form-group">
                <input wire:model.lazy="global_discount" type="hidden" class="form-control" name="discount_percentage" min="0" max="100" value="{{ $global_discount }}" required>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="form-group">
                <input wire:model.lazy="shipping" type="hidden" class="form-control" name="shipping_amount" min="0" value="0" required step="0.01">
            </div>
        </div>
    </div>
</div>
