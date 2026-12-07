@extends('layouts.app')

@section('title', 'Quản lý Hóa đơn điện tử')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Hóa đơn điện tử</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        @if(!$isProviderConfigured)
            <div class="alert alert-warning border-warning shadow-sm mb-3">
                <i class="bi bi-exclamation-triangle-fill mr-1"></i>
                <strong>Chưa cấu hình tài khoản nhà cung cấp HĐĐT</strong>
                — vui lòng thiết lập biến môi trường <code>EINVOICE_BASE_URL</code>, <code>EINVOICE_API_KEY</code> trên máy chủ khi có tài khoản sandbox / chính thức.
            </div>
        @endif

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center">
                <div>
                    <strong>Phát hành hàng loạt cuối ngày</strong>
                    <span class="badge badge-light border text-muted ml-2">
                        Chế độ hiện tại: {{ \Modules\Sale\Services\EInvoiceService::ISSUE_MODES[$issueMode] ?? $issueMode }}
                    </span>
                </div>
                @can('access_settings')
                    <a href="{{ route('settings.index') }}#einvoice-settings-card" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-gear"></i> Cấu hình chế độ phát hành
                    </a>
                @endcan
            </div>
            <div class="card-body py-3">
                <div class="row align-items-end">
                    <div class="col-lg-6 mb-2 mb-lg-0">
                        <form action="{{ route('einvoices.index') }}" method="GET" class="form-inline">
                            <label class="small font-weight-bold mr-2">Ngày bán hàng:</label>
                            <input type="date" name="date" value="{{ $selectedDate }}" class="form-control form-control-sm mr-2">
                            <select name="status" class="form-control form-control-sm mr-2">
                                <option value="">-- Tất cả trạng thái --</option>
                                @foreach(\Modules\Sale\Entities\EInvoice::STATUS_LABELS as $stKey => $stLabel)
                                    <option value="{{ $stKey }}" {{ $statusFilter === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-funnel"></i> Lọc
                            </button>
                        </form>
                    </div>
                    <div class="col-lg-6 text-lg-right">
                        @can('manage_einvoices')
                            <form action="{{ route('einvoices.batch-issue') }}" method="POST" class="d-inline"
                                  onsubmit="return confirm('Phát hành hóa đơn điện tử hàng loạt cho toàn bộ đơn hoàn tất chưa xuất HĐĐT trong ngày {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}?');">
                                @csrf
                                <input type="hidden" name="date" value="{{ $selectedDate }}">
                                <button type="submit" class="btn btn-sm btn-success font-weight-bold">
                                    <i class="bi bi-send-check mr-1"></i>
                                    Phát hành hàng loạt cuối ngày ({{ $unissuedSales->count() }} đơn chờ)
                                </button>
                            </form>
                        @endcan
                    </div>
                </div>

                @if($unissuedSales->isNotEmpty())
                    <div class="table-responsive mt-3">
                        <table class="table table-bordered table-sm mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Mã đơn</th>
                                    <th>Thời gian</th>
                                    <th>Người mua HĐĐT</th>
                                    <th>MST</th>
                                    <th class="text-right">Tổng tiền</th>
                                    <th>Trạng thái gần nhất</th>
                                    @can('manage_einvoices')
                                        <th class="text-center" style="width: 140px;">Thao tác</th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($unissuedSales as $uSale)
                                    <tr>
                                        <td class="font-weight-bold">
                                            <a href="{{ route('sales.show', $uSale->id) }}">{{ $uSale->reference }}</a>
                                        </td>
                                        <td>{{ \Carbon\Carbon::parse($uSale->date)->format('d/m/Y H:i') }}</td>
                                        <td>{{ $uSale->buyer_company_name ?: \Modules\Sale\Entities\EInvoice::DEFAULT_BUYER_NAME }}</td>
                                        <td>{{ $uSale->buyer_tax_code ?: '—' }}</td>
                                        <td class="text-right font-weight-bold">{{ format_currency($uSale->total_amount) }}</td>
                                        <td>
                                            @if($uSale->latestEInvoice)
                                                <span class="badge badge-{{ $uSale->latestEInvoice->status === 'failed' ? 'danger' : 'secondary' }}">
                                                    {{ $uSale->latestEInvoice->status_label }}
                                                </span>
                                                @if(!empty($uSale->latestEInvoice->error_message))
                                                    <div class="small text-danger mt-1">{{ $uSale->latestEInvoice->error_message }}</div>
                                                @endif
                                            @else
                                                <span class="badge badge-light border text-muted">Chưa phát hành</span>
                                            @endif
                                        </td>
                                        @can('manage_einvoices')
                                            <td class="text-center">
                                                <form action="{{ route('einvoices.issue', $uSale->id) }}" method="POST">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-primary">
                                                        <i class="bi bi-file-earmark-check"></i> Phát hành
                                                    </button>
                                                </form>
                                            </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <strong>Lịch sử Hóa đơn điện tử</strong>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-sm mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Mã đơn</th>
                                <th>Ký hiệu / Số HĐĐT</th>
                                <th>Mã tra cứu</th>
                                <th>Người mua</th>
                                <th>MST người mua</th>
                                <th class="text-right">Tổng tiền</th>
                                <th class="text-center">Trạng thái</th>
                                <th>Ngày phát hành</th>
                                <th class="text-center">In / Hủy</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($invoices as $inv)
                                <tr>
                                    <td class="font-weight-bold">
                                        @if($inv->sale)
                                            <a href="{{ route('sales.show', $inv->sale_id) }}">{{ $inv->sale->reference }}</a>
                                        @else
                                            #{{ $inv->sale_id }}
                                        @endif
                                    </td>
                                    <td>
                                        {{ trim(($inv->series ? $inv->series . ' - ' : '') . ($inv->number ?: '—')) }}
                                    </td>
                                    <td>
                                        @if(!empty($inv->lookup_url))
                                            <a href="{{ $inv->lookup_url }}" target="_blank" rel="noopener" class="font-weight-bold">
                                                {{ $inv->lookup_code ?: 'Tra cứu' }}
                                            </a>
                                        @else
                                            {{ $inv->lookup_code ?: '—' }}
                                        @endif
                                    </td>
                                    <td>{{ $inv->buyer_name }}</td>
                                    <td>{{ $inv->buyer_tax_code ?: '—' }}</td>
                                    <td class="text-right font-weight-bold">
                                        {{ $inv->sale ? format_currency($inv->sale->total_amount) : '—' }}
                                    </td>
                                    <td class="text-center">
                                        @php
                                            $badge = match($inv->status) {
                                                'issued' => 'success',
                                                'failed' => 'danger',
                                                'cancelled' => 'secondary',
                                                'replaced' => 'info',
                                                default => 'warning',
                                            };
                                        @endphp
                                        <span class="badge badge-{{ $badge }}">{{ $inv->status_label }}</span>
                                        @if(!empty($inv->error_message))
                                            <div class="small text-danger mt-1">{{ $inv->error_message }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $inv->issued_at ? $inv->issued_at->format('d/m/Y H:i') : '—' }}</td>
                                    <td class="text-center text-nowrap">
                                        @if($inv->sale)
                                            <a href="{{ route('sales.receipt', ['sale' => $inv->sale_id]) }}" target="_blank" rel="noopener"
                                               class="btn btn-sm btn-outline-success" title="In hóa đơn K80 có QR tra cứu">
                                                <i class="bi bi-printer"></i>
                                            </a>
                                        @endif
                                        @can('manage_einvoices')
                                            @if($inv->status === 'issued')
                                                <form action="{{ route('einvoices.cancel', $inv->id) }}" method="POST" class="d-inline"
                                                      onsubmit="return confirm('Xác nhận hủy hóa đơn điện tử này?');">
                                                    @csrf
                                                    <input type="hidden" name="reason" value="Hủy theo yêu cầu nghiệp vụ tại cửa hàng">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hủy HĐĐT">
                                                        <i class="bi bi-x-circle"></i>
                                                    </button>
                                                </form>
                                            @elseif($inv->status === 'failed' && $inv->sale)
                                                <form action="{{ route('einvoices.issue', $inv->sale_id) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-primary" title="Thử phát hành lại">
                                                        <i class="bi bi-arrow-repeat"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        Chưa có bản ghi hóa đơn điện tử nào.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($invoices->hasPages())
                <div class="card-footer bg-white">
                    {{ $invoices->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
