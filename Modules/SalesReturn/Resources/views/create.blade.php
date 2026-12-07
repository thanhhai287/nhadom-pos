@extends('layouts.app')

@section('title', 'Trả hàng theo hóa đơn gốc')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.index') }}">Trả hàng bán</a></li>
        <li class="breadcrumb-item active">Trả hàng theo hóa đơn</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="card mb-3">
            <div class="card-header bg-primary text-white">
                <strong>1. Tìm hóa đơn bán hàng gốc</strong>
            </div>
            <div class="card-body">
                <form action="{{ route('sale-returns.create') }}" method="GET" class="form-row align-items-end">
                    <div class="col-md-5 form-group mb-2">
                        <label for="reference">Mã hóa đơn gốc (VD: SL-00001)</label>
                        <input
                            type="text"
                            class="form-control"
                            id="reference"
                            name="reference"
                            placeholder="Nhập mã hóa đơn..."
                            value="{{ $searchReference }}"
                        >
                    </div>
                    <div class="col-md-3 form-group mb-2">
                        <button type="submit" class="btn btn-primary btn-block">
                            <i class="bi bi-search"></i> Tìm hóa đơn
                        </button>
                    </div>
                </form>

                @if($searchError)
                    <div class="alert alert-warning mt-2 mb-0">
                        {{ $searchError }}
                    </div>
                @endif

                @if(!$selectedSale && $recentSales->isNotEmpty())
                    <div class="mt-3">
                        <small class="text-muted d-block mb-2">Hoặc chọn nhanh từ hóa đơn gần đây:</small>
                        <div class="d-flex flex-wrap">
                            @foreach($recentSales as $recent)
                                <a
                                    href="{{ route('sale-returns.create', ['sale_id' => $recent->id]) }}"
                                    class="btn btn-sm btn-outline-secondary mr-2 mb-2"
                                >
                                    <strong>{{ $recent->reference }}</strong> — {{ $recent->customer_name }} ({{ format_currency($recent->total_amount) }})
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        @if($selectedSale)
            <div class="card">
                <div class="card-header bg-success text-white d-flex justify-content-between align-items-center flex-wrap">
                    <strong>2. Chọn sản phẩm trả lại từ hóa đơn {{ $selectedSale->reference }}</strong>
                    <span>Ngày mua: {{ \Carbon\Carbon::parse($selectedSale->date)->format('d/m/Y H:i') }}</span>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <div><strong>Khách hàng:</strong> {{ $selectedSale->customer_name }}</div>
                            <div><strong>Thu ngân bán:</strong> {{ $selectedSale->user?->name ?? 'Hệ thống' }}</div>
                        </div>
                        <div class="col-md-4">
                            <div><strong>Tổng tiền đơn gốc:</strong> {{ format_currency($selectedSale->total_amount) }}</div>
                            <div><strong>Chiết khấu đơn gốc:</strong> {{ format_currency($selectedSale->discount_amount) }}</div>
                        </div>
                        <div class="col-md-4">
                            <div><strong>Đã thanh toán:</strong> {{ format_currency(max(0, $selectedSale->paid_amount - ($selectedSale->change_amount ?? 0))) }}</div>
                            <div>
                                <strong>Công nợ còn lại:</strong>
                                <span class="{{ $selectedSale->due_amount > 0 ? 'text-danger font-weight-bold' : '' }}">
                                    {{ format_currency($selectedSale->due_amount) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <form action="{{ route('sale-returns.store-from-sale') }}" method="POST">
                        @csrf
                        <input type="hidden" name="sale_id" value="{{ $selectedSale->id }}">

                        <div class="table-responsive">
                            <table class="table table-bordered table-striped">
                                <thead>
                                    <tr>
                                        <th>Sản phẩm</th>
                                        <th class="text-center">SL đã mua</th>
                                        <th class="text-center">SL đã trả</th>
                                        <th class="text-center">Còn được trả</th>
                                        <th class="text-right">Giá trị thực thu dòng</th>
                                        <th class="text-center" style="width: 150px;">SL trả lần này</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php $hasAnyReturnable = false; @endphp
                                    @foreach($returnableLines as $idx => $line)
                                        @php
                                            if ($line['remaining_quantity'] > 0) {
                                                $hasAnyReturnable = true;
                                            }
                                        @endphp
                                        <tr>
                                            <td>
                                                <strong>{{ $line['product_name'] }}</strong>
                                                @if(!empty($line['variant_label']))
                                                    <span class="badge badge-info ml-1">{{ $line['variant_label'] }}</span>
                                                @endif
                                                @if(!empty($line['product_code']))
                                                    <div class="small text-muted">Mã: {{ $line['product_code'] }}</div>
                                                @endif
                                                @if($line['allocated_order_discount_vnd'] > 0)
                                                    <div class="small text-info">
                                                        Đã phân bổ CK đơn: -{{ format_currency($line['allocated_order_discount_vnd']) }}
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="text-center align-middle">
                                                {{ $line['purchased_quantity'] }}{{ !empty($line['unit_name']) ? ' ' . $line['unit_name'] : '' }}
                                            </td>
                                            <td class="text-center align-middle">
                                                {{ $line['returned_quantity'] }}{{ !empty($line['unit_name']) ? ' ' . $line['unit_name'] : '' }}
                                            </td>
                                            <td class="text-center align-middle">
                                                <strong class="{{ $line['remaining_quantity'] > 0 ? 'text-success' : 'text-muted' }}">
                                                    {{ $line['remaining_quantity'] }}{{ !empty($line['unit_name']) ? ' ' . $line['unit_name'] : '' }}
                                                </strong>
                                            </td>
                                            <td class="text-right align-middle">
                                                {{ format_currency($line['line_net_payable_vnd']) }}
                                                <div class="small text-muted">
                                                    (~{{ format_currency($line['unit_refund_preview_vnd']) }} / SP)
                                                </div>
                                            </td>
                                            <td class="text-center align-middle">
                                                <input type="hidden" name="items[{{ $idx }}][sale_detail_id]" value="{{ $line['sale_detail_id'] }}">
                                                <input
                                                    type="number"
                                                    min="0"
                                                    max="{{ $line['remaining_quantity'] }}"
                                                    step="1"
                                                    class="form-control text-center"
                                                    name="items[{{ $idx }}][quantity]"
                                                    value="{{ old("items.{$idx}.quantity", 0) }}"
                                                    {{ $line['remaining_quantity'] <= 0 ? 'readonly' : '' }}
                                                >
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if(!$hasAnyReturnable)
                            <div class="alert alert-info mb-0">
                                Toàn bộ sản phẩm trong hóa đơn này đã được trả hết trước đó.
                            </div>
                        @else
                            <div class="form-row mt-3">
                                <div class="col-md-4 form-group">
                                    <label for="refund_method">Phương thức hoàn tiền <span class="text-danger">*</span></label>
                                    <select name="refund_method" id="refund_method" class="form-control" required>
                                        <option value="Cash" {{ old('refund_method') === 'Cash' ? 'selected' : '' }}>Hoàn tiền mặt (Trừ vào két ca hiện tại)</option>
                                        <option value="Bank Transfer" {{ old('refund_method') === 'Bank Transfer' ? 'selected' : '' }}>Hoàn chuyển khoản ngân hàng</option>
                                        @if($selectedSale->due_amount > 0)
                                            <option value="Debt Credit" {{ old('refund_method') === 'Debt Credit' ? 'selected' : '' }}>
                                                Cấn trừ công nợ hóa đơn (Tối đa {{ format_currency($selectedSale->due_amount) }})
                                            </option>
                                        @endif
                                    </select>
                                </div>

                                <div class="col-md-8 form-group">
                                    <label for="reason">Lý do trả hàng <span class="text-danger">*</span></label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        id="reason"
                                        name="reason"
                                        placeholder="VD: Sản phẩm lỗi bao bì / Khách đổi ý..."
                                        value="{{ old('reason') }}"
                                        required
                                    >
                                </div>
                            </div>

                            <div class="d-flex justify-content-end mt-2">
                                <a href="{{ route('sale-returns.index') }}" class="btn btn-secondary mr-2">Hủy bỏ</a>
                                <button type="submit" class="btn btn-success font-weight-bold">
                                    <i class="bi bi-check2-circle"></i> Xác nhận nhận hàng trả &amp; Hoàn tiền
                                </button>
                            </div>
                        @endif
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection
