@extends('layouts.app')

@section('title', 'Sổ quỹ thu chi')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Sổ quỹ</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @include('utils.alerts')

        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
            <div>
                <h4 class="mb-0 font-weight-bold">Sổ quỹ thu chi</h4>
                <small class="text-muted">Theo dõi toàn bộ dòng tiền thực thu, thực chi và chuyển quỹ nội bộ</small>
            </div>
            <div class="mt-2 mt-md-0">
                <a href="{{ route('cashbook.accounts.index') }}" class="btn btn-outline-dark mr-1">
                    <i class="bi bi-bank"></i> Quỹ &amp; Tài khoản
                </a>
                @can('create_cash_vouchers')
                    <button type="button" class="btn btn-success mr-1" data-toggle="modal" data-target="#createReceiptModal">
                        <i class="bi bi-plus-circle"></i> Lập phiếu thu
                    </button>
                    <button type="button" class="btn btn-danger mr-1" data-toggle="modal" data-target="#createPaymentModal">
                        <i class="bi bi-dash-circle"></i> Lập phiếu chi
                    </button>
                    <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#transferFundsModal">
                        <i class="bi bi-arrow-left-right"></i> Chuyển quỹ
                    </button>
                @endcan
            </div>
        </div>

        {{-- 4 Summary Cards --}}
        <div class="row mb-3">
            <div class="col-md-3 col-sm-6 mb-2">
                <div class="card border-left-secondary h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small text-uppercase font-weight-bold">Tồn đầu kỳ</div>
                        <div class="h4 font-weight-bold mb-0 mt-1">{{ format_currency($summary['opening_balance']) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-2">
                <div class="card border-left-success h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-success small text-uppercase font-weight-bold">Tổng thu trong kỳ</div>
                        <div class="h4 font-weight-bold text-success mb-0 mt-1">+{{ format_currency($summary['total_receipts']) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-2">
                <div class="card border-left-danger h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-danger small text-uppercase font-weight-bold">Tổng chi trong kỳ</div>
                        <div class="h4 font-weight-bold text-danger mb-0 mt-1">-{{ format_currency($summary['total_payments']) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-2">
                <div class="card border-left-primary bg-light h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-primary small text-uppercase font-weight-bold">Tồn cuối kỳ</div>
                        <div class="h4 font-weight-bold text-primary mb-0 mt-1">{{ format_currency($summary['closing_balance']) }}</div>
                    </div>
                </div>
            </div>
        </div>
        @if(!empty($summary['is_filtered']))
            <div class="alert alert-info small py-2 mb-3" data-testid="cashbook-filtered-summary-note">
                <i class="bi bi-info-circle"></i>
                Tổng thu / Tổng chi đang tính theo bộ lọc. Tồn đầu kỳ và Tồn cuối kỳ luôn là số dư thực của quỹ (tính trên toàn bộ phiếu thu chi).
            </div>
        @endif

        {{-- Filters --}}
        <div class="card nd-filter-bar mb-3">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('cashbook.index') }}">
                    <div class="form-row align-items-end">
                        <div class="col-lg-2 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Quỹ / Tài khoản</label>
                            <select name="cash_account_id" class="form-control form-control-sm">
                                <option value="">Tất cả các quỹ</option>
                                @foreach($accounts as $acc)
                                    <option value="{{ $acc->id }}" {{ (int) $filters['cash_account_id'] === (int) $acc->id ? 'selected' : '' }}>
                                        {{ $acc->name }} ({{ format_currency($accountBalances[$acc->id]['current_balance'] ?? 0) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-lg-2 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Loại phiếu</label>
                            <select name="kind" class="form-control form-control-sm">
                                <option value="">Thu &amp; Chi</option>
                                <option value="receipt" {{ $filters['kind'] === 'receipt' ? 'selected' : '' }}>Phiếu thu (PT)</option>
                                <option value="payment" {{ $filters['kind'] === 'payment' ? 'selected' : '' }}>Phiếu chi (PC)</option>
                            </select>
                        </div>

                        <div class="col-lg-2 col-md-4 mb-2">
                            <label class="small font-weight-bold mb-1">Nhóm lý do</label>
                            <select name="type_id" class="form-control form-control-sm">
                                <option value="">Tất cả lý do</option>
                                @foreach($voucherTypes as $vType)
                                    <option value="{{ $vType->id }}" {{ (int) $filters['type_id'] === (int) $vType->id ? 'selected' : '' }}>
                                        {{ $vType->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-lg-2 col-md-3 mb-2">
                            <label class="small font-weight-bold mb-1">Từ ngày</label>
                            <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $filters['start_date'] }}">
                        </div>

                        <div class="col-lg-2 col-md-3 mb-2">
                            <label class="small font-weight-bold mb-1">Đến ngày</label>
                            <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $filters['end_date'] }}">
                        </div>

                        <div class="col-lg-2 col-md-6 mb-2">
                            <label class="small font-weight-bold mb-1">Từ khóa</label>
                            <input type="text" name="q" class="form-control form-control-sm" placeholder="Mã phiếu, ghi chú..." value="{{ $filters['q'] }}">
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-1 flex-wrap">
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="include_voided" name="include_voided" value="1" {{ $filters['include_voided'] ? 'checked' : '' }}>
                            <label class="custom-control-label small" for="include_voided">Hiển thị cả phiếu đã hủy</label>
                        </div>
                        <div>
                            <a href="{{ route('cashbook.index') }}" class="btn btn-sm btn-outline-secondary mr-1">Đặt lại</a>
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-funnel"></i> Lọc dữ liệu
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- Voucher Table --}}
        <div class="card">
            <div class="card-body p-0">
                @if($vouchers->isEmpty())
                    <div class="p-3">
                        <x-empty-state
                            data-testid="empty-state-cashbook"
                            icon="bi bi-wallet2"
                            title="Chưa có phiếu thu chi nào trong sổ quỹ"
                            description="Dòng tiền thu bán hàng tại POS sẽ tự động ghi nhận vào sổ quỹ, hoặc bạn có thể lập phiếu thu, phiếu chi thủ công ngay bên dưới."
                        >
                            @can('create_cash_vouchers')
                                <button type="button" class="btn btn-success mr-2" data-toggle="modal" data-target="#createReceiptModal">
                                    <i class="bi bi-plus-circle mr-1" aria-hidden="true"></i> Lập phiếu thu
                                </button>
                                <button type="button" class="btn btn-outline-danger" data-toggle="modal" data-target="#createPaymentModal">
                                    <i class="bi bi-dash-circle mr-1" aria-hidden="true"></i> Lập phiếu chi
                                </button>
                            @endcan
                        </x-empty-state>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mã phiếu</th>
                                    <th>Thời gian</th>
                                    <th>Loại / Lý do</th>
                                    <th>Quỹ / Tài khoản</th>
                                    <th>Đối tượng</th>
                                    <th>Diễn giải</th>
                                    <th class="text-right">Số tiền</th>
                                    <th>Người lập</th>
                                    <th class="text-right">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($vouchers as $voucher)
                                    <tr class="{{ $voucher->trashed() ? 'text-muted bg-light' : '' }}">
                                        <td class="font-weight-bold">
                                            {{ $voucher->code }}
                                            @if($voucher->trashed())
                                                <span class="badge badge-secondary ml-1">Đã hủy</span>
                                            @endif
                                        </td>
                                        <td class="small">{{ $voucher->voucher_date?->format('d/m/Y H:i') }}</td>
                                        <td>
                                            @if($voucher->kind === 'receipt')
                                                <span class="badge badge-success">Phiếu thu</span>
                                            @else
                                                <span class="badge badge-danger">Phiếu chi</span>
                                            @endif
                                            <div class="small mt-1">{{ $voucher->type?->name }}</div>
                                        </td>
                                        <td>{{ $voucher->account?->name }}</td>
                                        <td class="small">{{ $voucher->counterparty_display_name }}</td>
                                        <td class="small">
                                            {{ $voucher->note ?: '—' }}
                                            @if($voucher->trashed() && $voucher->void_reason)
                                                <div class="text-danger mt-1">
                                                    <strong>Lý do hủy:</strong> {{ $voucher->void_reason }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-right font-weight-bold {{ $voucher->trashed() ? '' : ($voucher->kind === 'receipt' ? 'text-success' : 'text-danger') }}">
                                            @if($voucher->trashed())
                                                <del>{{ format_currency($voucher->amount) }}</del>
                                            @else
                                                {{ $voucher->kind === 'receipt' ? '+' : '-' }}{{ format_currency($voucher->amount) }}
                                            @endif
                                        </td>
                                        <td class="small">{{ $voucher->user?->name ?? 'Hệ thống' }}</td>
                                        <td class="text-right text-nowrap">
                                            <a
                                                href="{{ route('cashbook.vouchers.print', $voucher->id) }}"
                                                target="_blank"
                                                class="btn btn-sm btn-outline-primary"
                                                title="In phiếu khổ A5"
                                            >
                                                <i class="bi bi-printer"></i> In A5
                                            </a>
                                            @if(!$voucher->trashed())
                                                @can('void_cash_vouchers')
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-outline-danger ml-1 js-open-void-modal"
                                                        data-url="{{ route('cashbook.vouchers.void', $voucher->id) }}"
                                                        data-code="{{ $voucher->code }}"
                                                        title="Hủy phiếu"
                                                    >
                                                        <i class="bi bi-x-circle"></i> Hủy
                                                    </button>
                                                @endcan
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            @if($vouchers->hasPages())
                <div class="card-footer">
                    {{ $vouchers->links() }}
                </div>
            @endif
        </div>
    </div>

    @can('create_cash_vouchers')
        {{-- Modal Lập phiếu thu --}}
        <div class="modal fade" id="createReceiptModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <form action="{{ route('cashbook.vouchers.store') }}" method="POST" class="modal-content">
                    @csrf
                    <input type="hidden" name="kind" value="receipt">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title">Lập phiếu thu (PT)</h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-row">
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Quỹ nhận tiền <span class="text-danger">*</span></label>
                                <select name="cash_account_id" class="form-control" required>
                                    @foreach($activeAccounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->type_label }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Nhóm lý do thu <span class="text-danger">*</span></label>
                                <select name="type_id" class="form-control" required>
                                    @foreach($manualVoucherTypes->where('kind', 'receipt') as $vType)
                                        <option value="{{ $vType->id }}" {{ $vType->code === 'OTHER_INCOME' ? 'selected' : '' }}>
                                            {{ $vType->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Số tiền thu (₫) <span class="text-danger">*</span></label>
                                <input type="number" name="amount" min="1" step="1" class="form-control" placeholder="VD: 500000" required>
                            </div>
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Thời gian thu</label>
                                <input type="datetime-local" name="voucher_date" class="form-control" value="{{ now()->format('Y-m-d\TH:i') }}">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Nhóm người nộp</label>
                                <select name="counterparty_kind" class="form-control js-counterparty-kind" data-prefix="receipt">
                                    <option value="none">Khách lẻ / Khác</option>
                                    <option value="customer">Khách hàng</option>
                                    <option value="supplier">Nhà cung cấp</option>
                                </select>
                            </div>
                            <div class="col-md-8 form-group d-none" id="receipt-customer-wrap">
                                <label class="font-weight-bold">Chọn khách hàng</label>
                                <select name="customer_id" class="form-control">
                                    <option value="">-- Chọn khách hàng --</option>
                                    @foreach($customers as $c)
                                        <option value="{{ $c->id }}">{{ $c->customer_name }} {{ $c->customer_phone ? '('.$c->customer_phone.')' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8 form-group d-none" id="receipt-supplier-wrap">
                                <label class="font-weight-bold">Chọn nhà cung cấp</label>
                                <select name="supplier_id" class="form-control">
                                    <option value="">-- Chọn nhà cung cấp --</option>
                                    @foreach($suppliers as $s)
                                        <option value="{{ $s->id }}">{{ $s->supplier_name }} {{ $s->supplier_phone ? '('.$s->supplier_phone.')' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="font-weight-bold">Diễn giải / Lý do thu</label>
                            <textarea name="note" rows="2" class="form-control" placeholder="Nhập nội dung phiếu thu..."></textarea>
                        </div>

                        @if($openShift)
                            <div class="custom-control custom-checkbox">
                                <input type="hidden" name="attach_open_shift" value="0">
                                <input type="checkbox" class="custom-control-input" id="receipt_attach_shift" name="attach_open_shift" value="1" checked>
                                <label class="custom-control-label" for="receipt_attach_shift">
                                    Gắn vào Ca bán hàng đang mở (Ca #{{ $openShift->id }}) nếu thu tiền mặt
                                </label>
                            </div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-success font-weight-bold">Lưu phiếu thu</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Lập phiếu chi --}}
        <div class="modal fade" id="createPaymentModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <form action="{{ route('cashbook.vouchers.store') }}" method="POST" class="modal-content">
                    @csrf
                    <input type="hidden" name="kind" value="payment">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title">Lập phiếu chi (PC)</h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-row">
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Quỹ chi tiền <span class="text-danger">*</span></label>
                                <select name="cash_account_id" class="form-control" required>
                                    @foreach($activeAccounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->type_label }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Nhóm lý do chi <span class="text-danger">*</span></label>
                                <select name="type_id" class="form-control" required>
                                    @foreach($manualVoucherTypes->where('kind', 'payment') as $vType)
                                        <option value="{{ $vType->id }}" {{ $vType->code === 'OPERATING_EXPENSE' ? 'selected' : '' }}>
                                            {{ $vType->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Số tiền chi (₫) <span class="text-danger">*</span></label>
                                <input type="number" name="amount" min="1" step="1" class="form-control" placeholder="VD: 250000" required>
                            </div>
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Thời gian chi</label>
                                <input type="datetime-local" name="voucher_date" class="form-control" value="{{ now()->format('Y-m-d\TH:i') }}">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Nhóm người nhận</label>
                                <select name="counterparty_kind" class="form-control js-counterparty-kind" data-prefix="payment">
                                    <option value="none">Nội bộ / Khác</option>
                                    <option value="supplier">Nhà cung cấp</option>
                                    <option value="customer">Khách hàng</option>
                                </select>
                            </div>
                            <div class="col-md-8 form-group d-none" id="payment-customer-wrap">
                                <label class="font-weight-bold">Chọn khách hàng</label>
                                <select name="customer_id" class="form-control">
                                    <option value="">-- Chọn khách hàng --</option>
                                    @foreach($customers as $c)
                                        <option value="{{ $c->id }}">{{ $c->customer_name }} {{ $c->customer_phone ? '('.$c->customer_phone.')' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8 form-group d-none" id="payment-supplier-wrap">
                                <label class="font-weight-bold">Chọn nhà cung cấp</label>
                                <select name="supplier_id" class="form-control">
                                    <option value="">-- Chọn nhà cung cấp --</option>
                                    @foreach($suppliers as $s)
                                        <option value="{{ $s->id }}">{{ $s->supplier_name }} {{ $s->supplier_phone ? '('.$s->supplier_phone.')' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="font-weight-bold">Diễn giải / Lý do chi</label>
                            <textarea name="note" rows="2" class="form-control" placeholder="VD: Thanh toán tiền điện, mua túi đựng hàng..."></textarea>
                        </div>

                        @if($openShift)
                            <div class="custom-control custom-checkbox">
                                <input type="hidden" name="attach_open_shift" value="0">
                                <input type="checkbox" class="custom-control-input" id="payment_attach_shift" name="attach_open_shift" value="1" checked>
                                <label class="custom-control-label" for="payment_attach_shift">
                                    Gắn vào Ca bán hàng đang mở (Ca #{{ $openShift->id }}) nếu chi từ két tiền mặt
                                </label>
                            </div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-danger font-weight-bold">Lưu phiếu chi</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Chuyển quỹ nội bộ --}}
        <div class="modal fade" id="transferFundsModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <form action="{{ route('cashbook.transfers.store') }}" method="POST" class="modal-content">
                    @csrf
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title">Chuyển quỹ nội bộ</h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="font-weight-bold">Từ quỹ (Nguồn) <span class="text-danger">*</span></label>
                            <select name="from_account_id" class="form-control" required>
                                @foreach($activeAccounts as $acc)
                                    <option value="{{ $acc->id }}">
                                        {{ $acc->name }} (Số dư: {{ format_currency($accountBalances[$acc->id]['current_balance'] ?? 0) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="font-weight-bold">Sang quỹ (Đích) <span class="text-danger">*</span></label>
                            <select name="to_account_id" class="form-control" required>
                                @foreach($activeAccounts as $idx => $acc)
                                    <option value="{{ $acc->id }}" {{ $idx === 1 ? 'selected' : '' }}>
                                        {{ $acc->name }} (Số dư: {{ format_currency($accountBalances[$acc->id]['current_balance'] ?? 0) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="font-weight-bold">Số tiền chuyển (₫) <span class="text-danger">*</span></label>
                            <input type="number" name="amount" min="1" step="1" class="form-control" placeholder="VD: 2000000" required>
                        </div>

                        <div class="form-group">
                            <label class="font-weight-bold">Thời gian chuyển</label>
                            <input type="datetime-local" name="voucher_date" class="form-control" value="{{ now()->format('Y-m-d\TH:i') }}">
                        </div>

                        <div class="form-group mb-0">
                            <label class="font-weight-bold">Ghi chú</label>
                            <input type="text" name="note" class="form-control" placeholder="VD: Nộp tiền mặt cuối ngày vào tài khoản ngân hàng">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-primary font-weight-bold">Thực hiện chuyển quỹ</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    @can('void_cash_vouchers')
        {{-- Modal Hủy phiếu --}}
        <div class="modal fade" id="voidVoucherModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <form id="voidVoucherForm" method="POST" class="modal-content">
                    @csrf
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title">Hủy phiếu <span id="voidVoucherCodeLabel"></span></h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">Phiếu sau khi hủy sẽ không còn tính vào số dư Sổ quỹ và được lưu vết vào Nhật ký hoạt động.</p>
                        <div class="form-group mb-0">
                            <label class="font-weight-bold">Lý do hủy phiếu <span class="text-danger">*</span></label>
                            <input type="text" name="void_reason" class="form-control" minlength="3" maxlength="255" placeholder="Nhập lý do hủy (ít nhất 3 ký tự)..." required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Quay lại</button>
                        <button type="submit" class="btn btn-danger font-weight-bold">Xác nhận hủy phiếu</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan
@endsection

@push('page_scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.js-counterparty-kind').forEach(function (selectEl) {
            selectEl.addEventListener('change', function () {
                var prefix = selectEl.getAttribute('data-prefix');
                var customerWrap = document.getElementById(prefix + '-customer-wrap');
                var supplierWrap = document.getElementById(prefix + '-supplier-wrap');
                if (customerWrap) {
                    customerWrap.classList.toggle('d-none', selectEl.value !== 'customer');
                }
                if (supplierWrap) {
                    supplierWrap.classList.toggle('d-none', selectEl.value !== 'supplier');
                }
            });
        });

        document.querySelectorAll('.js-open-void-modal').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var form = document.getElementById('voidVoucherForm');
                var codeLabel = document.getElementById('voidVoucherCodeLabel');
                if (form) {
                    form.setAttribute('action', btn.getAttribute('data-url'));
                }
                if (codeLabel) {
                    codeLabel.textContent = btn.getAttribute('data-code') || '';
                }
                if (window.jQuery) {
                    window.jQuery('#voidVoucherModal').modal('show');
                }
            });
        });
    });
</script>
@endpush
