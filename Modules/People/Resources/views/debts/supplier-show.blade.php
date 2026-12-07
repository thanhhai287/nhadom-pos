@extends('layouts.app')

@section('title', 'Công nợ nhà cung cấp — ' . $supplier->supplier_name)

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('debts.index', ['tab' => 'suppliers']) }}">Công nợ NCC</a></li>
        <li class="breadcrumb-item active">{{ $supplier->supplier_name }}</li>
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
                            <h5 class="mb-0 font-weight-bold">{{ $supplier->supplier_name }} ({{ $supplier->supplier_phone }})</h5>
                            <small class="text-muted">Danh sách phiếu nhập hàng chưa thanh toán hết (sắp xếp cũ nhất trước)</small>
                        </div>
                        <div class="text-right">
                            <div class="small text-muted">Tổng nợ phải trả NCC</div>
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
                                        <th>Mã phiếu nhập</th>
                                        <th>Ngày nhập</th>
                                        <th class="text-right">Tổng phiếu</th>
                                        <th class="text-right">Đã trả</th>
                                        <th class="text-right">Còn nợ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($unpaidPurchases as $purchase)
                                        @php($rawDate = $purchase->getAttributes()['date'] ?? $purchase->date)
                                        <tr>
                                            <td class="font-weight-bold">{{ $purchase->reference }}</td>
                                            <td>{{ \Illuminate\Support\Carbon::parse($rawDate)->format('d/m/Y H:i') }}</td>
                                            <td class="text-right">{{ format_currency($purchase->total_amount) }}</td>
                                            <td class="text-right text-success">{{ format_currency($purchase->paid_amount) }}</td>
                                            <td class="text-right font-weight-bold text-danger">{{ format_currency($purchase->due_amount) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center py-3 text-muted">Không có phiếu nhập hàng nào còn nợ.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                @if($adjustments->isNotEmpty())
                    <div class="card">
                        <div class="card-header"><strong>Lịch sử điều chỉnh công nợ nhà cung cấp</strong></div>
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
                @can('pay_supplier_debt')
                    @if($totalDebtVnd > 0)
                        <div class="card border-warning mb-3">
                            <div class="card-header bg-warning text-dark">
                                <strong>Trả nợ nhà cung cấp (FIFO)</strong>
                            </div>
                            <div class="card-body">
                                <form action="{{ route('debts.suppliers.pay', $supplier->id) }}" method="POST">
                                    @csrf
                                    <div class="form-group">
                                        <label class="font-weight-bold">Số tiền trả (₫) <span class="text-danger">*</span></label>
                                        <input type="number" name="amount" min="1" max="{{ $totalDebtVnd }}" step="1" class="form-control" value="{{ $totalDebtVnd }}" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="font-weight-bold">Phương thức thanh toán</label>
                                        <select name="payment_method" class="form-control">
                                            <option value="Bank Transfer">Chuyển khoản (Bank Transfer)</option>
                                            <option value="Cash">Tiền mặt (Cash)</option>
                                            <option value="E-Wallet">Ví điện tử (E-Wallet)</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="font-weight-bold">Quỹ chi tiền</label>
                                        <select name="cash_account_id" class="form-control">
                                            <option value="">-- Mặc định theo phương thức --</option>
                                            @foreach($activeAccounts as $acc)
                                                <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="font-weight-bold">Ghi chú</label>
                                        <input type="text" name="note" class="form-control" placeholder="Ghi chú trả nợ NCC...">
                                    </div>
                                    <button type="submit" class="btn btn-warning btn-block font-weight-bold">
                                        <i class="bi bi-check-circle"></i> Xác nhận trả nợ NCC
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
                            <form action="{{ route('debts.suppliers.adjust', $supplier->id) }}" method="POST">
                                @csrf
                                <div class="form-group">
                                    <label class="font-weight-bold">Số tiền điều chỉnh (+ tăng nợ / - giảm nợ)</label>
                                    <input type="number" name="amount" step="1" class="form-control" placeholder="VD: 1000000 hoặc -200000" required>
                                </div>
                                <div class="form-group">
                                    <label class="font-weight-bold">Lý do điều chỉnh <span class="text-danger">*</span></label>
                                    <input type="text" name="note" minlength="3" class="form-control" placeholder="VD: Công nợ đầu kỳ với nhà cung cấp" required>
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
