@extends('layouts.app')

@section('title', 'Công nợ khách hàng — ' . $customer->customer_name)

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('debts.index') }}">Công nợ</a></li>
        <li class="breadcrumb-item active">{{ $customer->customer_name }}</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @include('utils.alerts')

        <div class="row">
            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                        <div>
                            <h5 class="mb-0 font-weight-bold">{{ $customer->customer_name }} ({{ $customer->customer_phone }})</h5>
                            <small class="text-muted">
                                Hạn mức nợ:
                                <strong>{{ $creditEvaluation['limit_amount'] !== null ? format_currency($creditEvaluation['limit_amount']) : 'Không giới hạn tiền' }}</strong>
                                &bull;
                                <strong>{{ $creditEvaluation['limit_days'] !== null ? ($creditEvaluation['limit_days'] . ' ngày') : 'Không giới hạn ngày' }}</strong>
                                ({{ $creditEvaluation['mode'] === 'block' ? 'Chế độ: Chặn bán' : 'Chế độ: Cảnh báo' }})
                            </small>
                        </div>
                        <div class="text-right">
                            <div class="small text-muted">Tổng công nợ hiện tại</div>
                            <div class="h4 font-weight-bold {{ $totalDebtVnd > 0 ? 'text-danger' : 'text-success' }} mb-0">
                                {{ format_currency($totalDebtVnd) }}
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover table-striped mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Mã hóa đơn</th>
                                        <th>Ngày mua</th>
                                        <th class="text-right">Tổng đơn</th>
                                        <th class="text-right">Đã thanh toán</th>
                                        <th class="text-right">Còn nợ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($unpaidSales as $sale)
                                        @php
                                            $rawDate = $sale->getAttributes()['date'] ?? $sale->date;
                                            $netPaid = max(0, (int) round($sale->paid_amount) - (int) round($sale->change_amount ?? 0));
                                        @endphp
                                        <tr>
                                            <td class="font-weight-bold">{{ $sale->reference }}</td>
                                            <td>{{ \Illuminate\Support\Carbon::parse($rawDate)->format('d/m/Y H:i') }}</td>
                                            <td class="text-right">{{ format_currency($sale->total_amount) }}</td>
                                            <td class="text-right text-success">{{ format_currency($netPaid) }}</td>
                                            <td class="text-right font-weight-bold text-danger">{{ format_currency($sale->due_amount) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center py-3 text-muted">Không có hóa đơn nợ.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- Nhắc nợ kèm link VietQR 7 ngày --}}
                <div class="card mb-3 border-info">
                    <div class="card-header bg-info text-white">
                        <strong>Gửi nhắc nợ kèm Link đối chiếu &amp; VietQR (Hiệu lực 7 ngày)</strong>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label class="font-weight-bold">Nội dung tin nhắn nhắc nợ</label>
                            <textarea id="customerShowReminderText" rows="3" class="form-control" readonly>{{ $reminderPayload['message'] }}</textarea>
                        </div>
                        <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 8px;">
                            <button type="button" class="btn btn-primary font-weight-bold" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('customerShowReminderText').value)">
                                <i class="bi bi-clipboard"></i> Sao chép tin nhắn
                            </button>
                            <a href="{{ $reminderPayload['zalo_url'] }}" target="_blank" rel="noopener" class="btn btn-info text-white font-weight-bold">
                                <i class="bi bi-chat-dots"></i> Mở Zalo
                            </a>
                            <a href="{{ $reminderPayload['signed_url'] }}" target="_blank" rel="noopener" class="btn btn-outline-secondary">
                                <i class="bi bi-qr-code"></i> Mở trang công nợ VietQR
                            </a>
                        </div>

                        <form action="{{ route('debts.customers.reminder', $customer->id) }}" method="POST" class="form-inline">
                            @csrf
                            <label class="mr-2 font-weight-bold small">Lịch nhắc nợ tiếp theo:</label>
                            <input type="datetime-local" name="next_reminder_at" class="form-control form-control-sm mr-2" value="{{ optional($customer->next_reminder_at)->format('Y-m-d\TH:i') }}">
                            <button type="submit" class="btn btn-sm btn-outline-dark">Lưu lịch nhắc</button>
                        </form>
                    </div>
                </div>

                @if($adjustments->isNotEmpty())
                    <div class="card">
                        <div class="card-header"><strong>Lịch sử điều chỉnh công nợ</strong></div>
                        <div class="card-body p-0">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Thời gian</th>
                                        <th>Lý do</th>
                                        <th>Người lập</th>
                                        <th class="text-right">Số tiền</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($adjustments as $adj)
                                        <tr>
                                            <td>{{ $adj->adjusted_at?->format('d/m/Y H:i') }}</td>
                                            <td>{{ $adj->note }}</td>
                                            <td>{{ $adj->user?->name ?? 'Hệ thống' }}</td>
                                            <td class="text-right font-weight-bold {{ $adj->amount > 0 ? 'text-danger' : 'text-success' }}">
                                                {{ $adj->amount > 0 ? '+' : '' }}{{ format_currency($adj->amount) }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>

            <div class="col-lg-4">
                @can('collect_customer_debt')
                    @if($totalDebtVnd > 0)
                        <div class="card border-success mb-3">
                            <div class="card-header bg-success text-white">
                                <strong>Thu công nợ khách hàng (FIFO)</strong>
                            </div>
                            <div class="card-body">
                                <form action="{{ route('debts.customers.collect', $customer->id) }}" method="POST">
                                    @csrf
                                    <div class="form-group">
                                        <label class="font-weight-bold">Số tiền thu (₫) <span class="text-danger">*</span></label>
                                        <input type="number" name="amount" min="1" max="{{ $totalDebtVnd }}" step="1" class="form-control" value="{{ $totalDebtVnd }}" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="font-weight-bold">Phương thức thanh toán</label>
                                        <select name="payment_method" class="form-control">
                                            <option value="Cash">Tiền mặt (Cash)</option>
                                            <option value="Bank Transfer">Chuyển khoản (Bank Transfer)</option>
                                            <option value="Card">Thẻ (Card)</option>
                                            <option value="E-Wallet">Ví điện tử (E-Wallet)</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="font-weight-bold">Quỹ nhận tiền</label>
                                        <select name="cash_account_id" class="form-control">
                                            <option value="">-- Mặc định theo phương thức --</option>
                                            @foreach($activeAccounts as $acc)
                                                <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="font-weight-bold">Ghi chú</label>
                                        <input type="text" name="note" class="form-control" placeholder="Ghi chú thu nợ...">
                                    </div>
                                    <button type="submit" class="btn btn-success btn-block font-weight-bold">
                                        <i class="bi bi-check-circle"></i> Xác nhận thu nợ
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endif
                @endcan

                @can('manage_credit_limits')
                    <div class="card">
                        <div class="card-header bg-secondary text-white">
                            <strong>Điều chỉnh công nợ đầu kỳ / thủ công</strong>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('debts.customers.adjust', $customer->id) }}" method="POST">
                                @csrf
                                <div class="form-group">
                                    <label class="font-weight-bold">Số tiền điều chỉnh (+ tăng nợ / - giảm nợ)</label>
                                    <input type="number" name="amount" step="1" class="form-control" placeholder="VD: 500000 hoặc -100000" required>
                                </div>
                                <div class="form-group">
                                    <label class="font-weight-bold">Lý do điều chỉnh <span class="text-danger">*</span></label>
                                    <input type="text" name="note" minlength="3" class="form-control" placeholder="VD: Nhập số dư nợ đầu kỳ" required>
                                </div>
                                <button type="submit" class="btn btn-outline-dark btn-block">Ghi nhận điều chỉnh</button>
                            </form>
                        </div>
                    </div>
                @endcan
            </div>
        </div>
    </div>
@endsection
