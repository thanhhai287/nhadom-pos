@extends('layouts.app')

@section('title', 'Quản lý Công nợ & Báo cáo tuổi nợ')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Công nợ &amp; Tuổi nợ</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @include('utils.alerts')

        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
            <div>
                <h4 class="mb-0 font-weight-bold">Quản lý Công nợ &amp; Báo cáo Tuổi nợ</h4>
                <small class="text-muted">Phân nhóm tuổi nợ 0–30 ngày, 31–60 ngày, trên 60 ngày; thu/trả nợ tự động phân bổ FIFO vào chứng từ cũ nhất</small>
            </div>
        </div>

        {{-- Summary Cards --}}
        <div class="row mb-3">
            <div class="col-md-4 mb-2">
                <div class="card border-left-danger h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-danger small text-uppercase font-weight-bold">Tổng phải thu Khách hàng</div>
                        <div class="h4 font-weight-bold text-danger mb-0 mt-1">{{ format_currency($customerReport['totals']['total_debt']) }}</div>
                        <div class="small text-muted mt-1">
                            Trên 60 ngày: <strong>{{ format_currency($customerReport['totals']['bucket_over_60']) }}</strong>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-2">
                <div class="card border-left-warning h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-warning small text-uppercase font-weight-bold">Tổng phải trả Nhà cung cấp</div>
                        <div class="h4 font-weight-bold text-dark mb-0 mt-1">{{ format_currency($supplierReport['totals']['total_debt']) }}</div>
                        <div class="small text-muted mt-1">
                            Trên 60 ngày: <strong>{{ format_currency($supplierReport['totals']['bucket_over_60']) }}</strong>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-2">
                <div class="card border-left-info h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="text-info small text-uppercase font-weight-bold">Khách hàng đến hạn nhắc nợ</div>
                        <div class="h4 font-weight-bold text-info mb-0 mt-1">{{ $dueReminderCustomers->count() }} khách</div>
                        <div class="small text-muted mt-1">
                            <a href="{{ route('debts.index', ['tab' => 'reminders']) }}">Xem danh sách cần nhắc nợ &rarr;</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Navigation Tabs & Search --}}
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <ul class="nav nav-pills card-header-pills">
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'customers' ? 'active' : '' }}" href="{{ route('debts.index', ['tab' => 'customers', 'q' => $keyword]) }}">
                            <i class="bi bi-people-fill"></i> Công nợ Khách hàng ({{ count($customerReport['rows']) }})
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'suppliers' ? 'active' : '' }}" href="{{ route('debts.index', ['tab' => 'suppliers', 'q' => $keyword]) }}">
                            <i class="bi bi-truck"></i> Công nợ Nhà cung cấp ({{ count($supplierReport['rows']) }})
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'reminders' ? 'active' : '' }}" href="{{ route('debts.index', ['tab' => 'reminders', 'q' => $keyword]) }}">
                            <i class="bi bi-bell-fill"></i> Đến hạn nhắc nợ
                            @if($dueReminderCustomers->count() > 0)
                                <span class="badge badge-danger ml-1">{{ $dueReminderCustomers->count() }}</span>
                            @endif
                        </a>
                    </li>
                </ul>

                <form method="GET" action="{{ route('debts.index') }}" class="form-inline mt-2 mt-md-0">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="text" name="q" class="form-control form-control-sm mr-2" placeholder="Tìm tên hoặc SĐT..." value="{{ $keyword }}">
                    <button type="submit" class="btn btn-sm btn-primary">Tìm</button>
                </form>
            </div>

            <div class="card-body p-0">
                @if($tab === 'suppliers')
                    {{-- Supplier Aging Table --}}
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Nhà cung cấp</th>
                                    <th>Số phiếu nợ</th>
                                    <th class="text-right">0–30 ngày</th>
                                    <th class="text-right">31–60 ngày</th>
                                    <th class="text-right">Trên 60 ngày</th>
                                    <th class="text-right">Tổng nợ</th>
                                    <th class="text-right">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($supplierReport['rows'] as $row)
                                    @php($sup = $row['supplier'])
                                    <tr>
                                        <td>
                                            <a href="{{ route('debts.suppliers.show', $sup->id) }}" class="font-weight-bold">{{ $sup->supplier_name }}</a>
                                            <div class="small text-muted">{{ $sup->supplier_phone }}</div>
                                        </td>
                                        <td>{{ $row['invoice_count'] }} phiếu (cũ nhất {{ $row['oldest_days'] }} ngày)</td>
                                        <td class="text-right">{{ format_currency($row['bucket_0_30']) }}</td>
                                        <td class="text-right text-warning font-weight-bold">{{ format_currency($row['bucket_31_60']) }}</td>
                                        <td class="text-right text-danger font-weight-bold">{{ format_currency($row['bucket_over_60']) }}</td>
                                        <td class="text-right font-weight-bold text-danger">{{ format_currency($row['total_debt']) }}</td>
                                        <td class="text-right text-nowrap">
                                            <a href="{{ route('debts.suppliers.show', $sup->id) }}" class="btn btn-sm btn-outline-secondary">
                                                Chi tiết
                                            </a>
                                            @can('pay_supplier_debt')
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-warning font-weight-bold ml-1 js-open-pay-supplier"
                                                    data-url="{{ route('debts.suppliers.pay', $sup->id) }}"
                                                    data-name="{{ $sup->supplier_name }}"
                                                    data-debt="{{ $row['total_debt'] }}"
                                                >
                                                    <i class="bi bi-cash-stack"></i> Trả nợ
                                                </button>
                                            @endcan
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center py-4 text-muted">Không có nhà cung cấp nào đang còn công nợ.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if(!empty($supplierReport['rows']))
                                <tfoot class="bg-light font-weight-bold">
                                    <tr>
                                        <td colspan="2">Tổng cộng công nợ Nhà cung cấp</td>
                                        <td class="text-right">{{ format_currency($supplierReport['totals']['bucket_0_30']) }}</td>
                                        <td class="text-right text-warning">{{ format_currency($supplierReport['totals']['bucket_31_60']) }}</td>
                                        <td class="text-right text-danger">{{ format_currency($supplierReport['totals']['bucket_over_60']) }}</td>
                                        <td class="text-right text-danger">{{ format_currency($supplierReport['totals']['total_debt']) }}</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                @else
                    {{-- Customer Aging Table (All or Due Reminders) --}}
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Khách hàng</th>
                                    <th>Đơn nợ / Lịch nhắc</th>
                                    <th class="text-right">0–30 ngày</th>
                                    <th class="text-right">31–60 ngày</th>
                                    <th class="text-right">Trên 60 ngày</th>
                                    <th class="text-right">Tổng nợ</th>
                                    <th class="text-right">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($customerReport['rows'] as $row)
                                    @php($cust = $row['customer'])
                                    <tr>
                                        <td>
                                            <a href="{{ route('debts.customers.show', $cust->id) }}" class="font-weight-bold">{{ $cust->customer_name }}</a>
                                            <div class="small text-muted">{{ $cust->customer_phone }}</div>
                                        </td>
                                        <td class="small">
                                            <div>{{ $row['invoice_count'] }} hóa đơn (cũ nhất {{ $row['oldest_days'] }} ngày)</div>
                                            @if($cust->next_reminder_at)
                                                <div class="{{ $row['is_reminder_due'] ? 'text-danger font-weight-bold' : 'text-muted' }}">
                                                    <i class="bi bi-bell"></i> Nhắc nợ: {{ $cust->next_reminder_at->format('d/m/Y H:i') }}
                                                    @if($row['is_reminder_due'])
                                                        <span class="badge badge-danger">Đến hạn</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-right">{{ format_currency($row['bucket_0_30']) }}</td>
                                        <td class="text-right text-warning font-weight-bold">{{ format_currency($row['bucket_31_60']) }}</td>
                                        <td class="text-right text-danger font-weight-bold">{{ format_currency($row['bucket_over_60']) }}</td>
                                        <td class="text-right font-weight-bold text-danger">{{ format_currency($row['total_debt']) }}</td>
                                        <td class="text-right text-nowrap">
                                            <a href="{{ route('debts.customers.show', $cust->id) }}" class="btn btn-sm btn-outline-secondary">
                                                Chi tiết
                                            </a>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-info ml-1 js-open-reminder"
                                                data-url="{{ route('debts.customers.reminder', $cust->id) }}"
                                                data-name="{{ $cust->customer_name }}"
                                                data-next-reminder="{{ optional($cust->next_reminder_at)->format('Y-m-d\TH:i') }}"
                                            >
                                                <i class="bi bi-send"></i> Gửi nhắc nợ
                                            </button>
                                            @can('collect_customer_debt')
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-success font-weight-bold ml-1 js-open-collect-customer"
                                                    data-url="{{ route('debts.customers.collect', $cust->id) }}"
                                                    data-name="{{ $cust->customer_name }}"
                                                    data-debt="{{ $row['total_debt'] }}"
                                                >
                                                    <i class="bi bi-cash-coin"></i> Thu nợ
                                                </button>
                                            @endcan
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center py-4 text-muted">
                                            {{ $tab === 'reminders' ? 'Hiện chưa có khách hàng nào đến hạn nhắc nợ.' : 'Không có khách hàng nào đang còn công nợ.' }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if(!empty($customerReport['rows']))
                                <tfoot class="bg-light font-weight-bold">
                                    <tr>
                                        <td colspan="2">Tổng cộng công nợ Khách hàng</td>
                                        <td class="text-right">{{ format_currency($customerReport['totals']['bucket_0_30']) }}</td>
                                        <td class="text-right text-warning">{{ format_currency($customerReport['totals']['bucket_31_60']) }}</td>
                                        <td class="text-right text-danger">{{ format_currency($customerReport['totals']['bucket_over_60']) }}</td>
                                        <td class="text-right text-danger">{{ format_currency($customerReport['totals']['total_debt']) }}</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @can('collect_customer_debt')
        {{-- Modal Thu nợ khách hàng --}}
        <div class="modal fade" id="collectCustomerDebtModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <form id="collectCustomerDebtForm" method="POST" class="modal-content">
                    @csrf
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title">Thu công nợ khách hàng: <span id="collectCustomerName"></span></h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted mb-3">
                            Hệ thống tự động phân bổ số tiền thu theo thứ tự hóa đơn nợ cũ nhất trước (FIFO) và lập Phiếu thu vào Sổ quỹ.
                        </p>
                        <div class="form-group">
                            <label class="font-weight-bold">Số tiền thu nợ (₫) <span class="text-danger">*</span></label>
                            <input type="number" name="amount" id="collectCustomerAmount" min="1" step="1" class="form-control" required>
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
                            <label class="font-weight-bold">Quỹ nhận tiền (Tùy chọn)</label>
                            <select name="cash_account_id" class="form-control">
                                <option value="">-- Tự động theo phương thức thanh toán --</option>
                                @foreach($activeAccounts as $acc)
                                    <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->type_label }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label class="font-weight-bold">Ghi chú</label>
                            <input type="text" name="note" class="form-control" placeholder="VD: Khách chuyển khoản thanh toán công nợ">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-success font-weight-bold">Xác nhận thu nợ</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    @can('pay_supplier_debt')
        {{-- Modal Trả nợ Nhà cung cấp --}}
        <div class="modal fade" id="paySupplierDebtModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <form id="paySupplierDebtForm" method="POST" class="modal-content">
                    @csrf
                    <div class="modal-header bg-warning text-dark">
                        <h5 class="modal-title">Trả nợ nhà cung cấp: <span id="paySupplierName"></span></h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted mb-3">
                            Hệ thống tự động phân bổ vào phiếu nhập hàng nợ cũ nhất trước (FIFO) và lập Phiếu chi trong Sổ quỹ.
                        </p>
                        <div class="form-group">
                            <label class="font-weight-bold">Số tiền trả nợ (₫) <span class="text-danger">*</span></label>
                            <input type="number" name="amount" id="paySupplierAmount" min="1" step="1" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="font-weight-bold">Phương thức chi trả</label>
                            <select name="payment_method" class="form-control">
                                <option value="Bank Transfer">Chuyển khoản (Bank Transfer)</option>
                                <option value="Cash">Tiền mặt (Cash)</option>
                                <option value="E-Wallet">Ví điện tử (E-Wallet)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="font-weight-bold">Quỹ chi tiền (Tùy chọn)</label>
                            <select name="cash_account_id" class="form-control">
                                <option value="">-- Tự động theo phương thức --</option>
                                @foreach($activeAccounts as $acc)
                                    <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->type_label }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label class="font-weight-bold">Ghi chú</label>
                            <input type="text" name="note" class="form-control" placeholder="VD: Thanh toán công nợ nhập hàng đợt 1">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-warning font-weight-bold">Xác nhận trả nợ</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    {{-- Modal Gửi nhắc nợ kèm Link VietQR --}}
    <div class="modal fade" id="debtReminderModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title">Gửi nhắc nợ khách hàng: <span id="reminderCustomerName"></span></h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="reminderLoading" class="text-center py-3">Đang tạo đường link đối chiếu công nợ bảo mật (hiệu lực 7 ngày)...</div>
                    <div id="reminderContent" class="d-none">
                        <div class="form-group">
                            <label class="font-weight-bold">Tin nhắn nhắc nợ tiếng Việt (kèm link VietQR hiệu lực 7 ngày)</label>
                            <textarea id="reminderMessageBox" rows="4" class="form-control" readonly></textarea>
                            <small class="text-muted">Hết hạn lúc: <span id="reminderExpiresAt"></span></small>
                        </div>

                        <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 8px;">
                            <button type="button" class="btn btn-primary font-weight-bold" id="btnCopyReminderMsg">
                                <i class="bi bi-clipboard"></i> Sao chép tin nhắn
                            </button>
                            <a href="#" target="_blank" rel="noopener" class="btn btn-info text-white font-weight-bold" id="btnOpenZaloReminder">
                                <i class="bi bi-chat-dots"></i> Mở Zalo
                            </a>
                            <a href="#" target="_blank" rel="noopener" class="btn btn-outline-secondary" id="btnPreviewPublicDebtLink">
                                <i class="bi bi-box-arrow-up-right"></i> Xem trang công nợ VietQR
                            </a>
                            <span id="reminderCopyStatus" class="text-success font-weight-bold small ml-2"></span>
                        </div>

                        <hr>
                        <form id="scheduleNextReminderForm" method="POST">
                            @csrf
                            <div class="form-row align-items-end">
                                <div class="col-md-7 form-group mb-0">
                                    <label class="font-weight-bold small">Đặt lịch nhắc nợ lần tiếp theo</label>
                                    <input type="datetime-local" name="next_reminder_at" id="reminderNextAtInput" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-5 form-group mb-0 mt-2 mt-md-0">
                                    <button type="submit" class="btn btn-sm btn-outline-dark btn-block">
                                        <i class="bi bi-calendar-event"></i> Lưu lịch nhắc tiếp theo
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('page_scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.js-open-collect-customer').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var form = document.getElementById('collectCustomerDebtForm');
                if (form) form.setAttribute('action', btn.getAttribute('data-url'));
                document.getElementById('collectCustomerName').textContent = btn.getAttribute('data-name') || '';
                var amtInput = document.getElementById('collectCustomerAmount');
                if (amtInput) {
                    amtInput.value = btn.getAttribute('data-debt') || '';
                    amtInput.max = btn.getAttribute('data-debt') || '';
                }
                if (window.jQuery) window.jQuery('#collectCustomerDebtModal').modal('show');
            });
        });

        document.querySelectorAll('.js-open-pay-supplier').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var form = document.getElementById('paySupplierDebtForm');
                if (form) form.setAttribute('action', btn.getAttribute('data-url'));
                document.getElementById('paySupplierName').textContent = btn.getAttribute('data-name') || '';
                var amtInput = document.getElementById('paySupplierAmount');
                if (amtInput) {
                    amtInput.value = btn.getAttribute('data-debt') || '';
                    amtInput.max = btn.getAttribute('data-debt') || '';
                }
                if (window.jQuery) window.jQuery('#paySupplierDebtModal').modal('show');
            });
        });

        document.querySelectorAll('.js-open-reminder').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var url = btn.getAttribute('data-url');
                document.getElementById('reminderCustomerName').textContent = btn.getAttribute('data-name') || '';
                document.getElementById('reminderLoading').classList.remove('d-none');
                document.getElementById('reminderContent').classList.add('d-none');
                document.getElementById('reminderCopyStatus').textContent = '';
                document.getElementById('scheduleNextReminderForm').setAttribute('action', url);
                document.getElementById('reminderNextAtInput').value = btn.getAttribute('data-next-reminder') || '';

                if (window.jQuery) window.jQuery('#debtReminderModal').modal('show');

                var csrfMeta = document.querySelector('meta[name="csrf-token"]');
                fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfMeta ? csrfMeta.getAttribute('content') : ''
                    },
                    body: JSON.stringify({})
                })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    document.getElementById('reminderMessageBox').value = data.message || '';
                    document.getElementById('reminderExpiresAt').textContent = data.expires_at || '';
                    document.getElementById('btnOpenZaloReminder').setAttribute('href', data.zalo_url || 'https://zalo.me');
                    document.getElementById('btnPreviewPublicDebtLink').setAttribute('href', data.signed_url || '#');
                    document.getElementById('reminderLoading').classList.add('d-none');
                    document.getElementById('reminderContent').classList.remove('d-none');
                });
            });
        });

        var copyBtn = document.getElementById('btnCopyReminderMsg');
        if (copyBtn) {
            copyBtn.addEventListener('click', function () {
                var box = document.getElementById('reminderMessageBox');
                if (!box) return;
                box.select();
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(box.value).then(function () {
                        document.getElementById('reminderCopyStatus').textContent = 'Đã sao chép tin nhắn!';
                    });
                } else {
                    document.execCommand('copy');
                    document.getElementById('reminderCopyStatus').textContent = 'Đã sao chép tin nhắn!';
                }
            });
        }
    });
</script>
@endpush
