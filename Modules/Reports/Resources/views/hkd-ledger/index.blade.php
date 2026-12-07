@extends('layouts.app')

@section('title', 'Sổ sách hộ kinh doanh')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Sổ sách hộ kinh doanh</li>
    </ol>
@endsection

@section('content')
    @php
        $f = $ledger['filters'];
        $queryBase = [
            'template' => $f['template'],
            'start_date' => $f['start_date'],
            'end_date' => $f['end_date'],
        ];
        $declTotals = $declarationSummary['totals'] ?? [];
        $cashSummary = $declarationSummary['cashbook_summary'] ?? [];
    @endphp

    <div class="container-fluid mb-4">
        @include('reports::partials.nav')

        <div class="alert alert-warning border-warning shadow-sm mb-3" data-testid="hkd-ledger-disclaimer">
            <div class="font-weight-bold mb-1">
                <i class="bi bi-exclamation-triangle-fill mr-1"></i>
                {{ $ledger['disclaimer'] }}
            </div>
            <div class="small text-dark">
                <i class="bi bi-info-circle mr-1"></i>
                {{ $ledger['xml_etax_note'] }}
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-3">
                <form action="{{ route('reports.hkd-ledger') }}" method="GET">
                    <div class="form-row align-items-end">
                        <div class="col-lg-4 col-md-6 mb-2">
                            <label class="small font-weight-bold mb-1">Mẫu sổ khung</label>
                            <select name="template" class="form-control form-control-sm" onchange="this.form.submit()">
                                @foreach($templates as $tplKey => $tplObj)
                                    <option value="{{ $tplKey }}" {{ $f['template'] === $tplKey ? 'selected' : '' }}>
                                        {{ $tplObj->title() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-2 col-md-3 mb-2">
                            <label class="small font-weight-bold mb-1">Từ ngày</label>
                            <input type="date" name="start_date" value="{{ $f['start_date'] }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-lg-2 col-md-3 mb-2">
                            <label class="small font-weight-bold mb-1">Đến ngày</label>
                            <input type="date" name="end_date" value="{{ $f['end_date'] }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-lg-4 col-md-12 mb-2 d-flex flex-wrap">
                            <button type="submit" class="btn btn-sm btn-primary mr-2 mb-1">
                                <i class="bi bi-funnel"></i> Xem sổ
                            </button>
                            <a href="{{ route('reports.hkd-ledger.export', $queryBase) }}" class="btn btn-sm btn-success mr-2 mb-1">
                                <i class="bi bi-file-earmark-excel mr-1"></i> Xuất Excel (.xlsx)
                            </a>
                            <a href="{{ route('reports.hkd-ledger.pdf', $queryBase) }}" class="btn btn-sm btn-danger mr-2 mb-1">
                                <i class="bi bi-file-earmark-pdf mr-1"></i> Xuất PDF A4
                            </a>
                            <a href="{{ route('reports.hkd-ledger.print', $queryBase) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-dark mb-1">
                                <i class="bi bi-printer mr-1"></i> Bản in A4
                            </a>
                        </div>
                    </div>
                </form>

                <div class="border-top pt-2 mt-2 d-flex flex-wrap justify-content-between align-items-center">
                    <div class="small text-muted">
                        Đơn vị: <strong class="text-dark">{{ $ledger['store_profile']['company_name'] }}</strong>
                        @if(!empty($ledger['store_profile']['tax_code']))
                            | MST: <strong class="text-dark">{{ $ledger['store_profile']['tax_code'] }}</strong>
                        @endif
                    </div>
                    <div class="mt-1 mt-sm-0">
                        <a href="{{ route('reports.hkd-ledger.tax-declaration-export', ['start_date' => $f['start_date'], 'end_date' => $f['end_date'], 'format' => 'xlsx']) }}"
                           class="btn btn-sm btn-outline-success mr-1">
                            <i class="bi bi-table mr-1"></i> Bảng tổng hợp kê khai (.xlsx)
                        </a>
                        <a href="{{ route('reports.hkd-ledger.tax-declaration-export', ['start_date' => $f['start_date'], 'end_date' => $f['end_date'], 'format' => 'json']) }}"
                           class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-filetype-json mr-1"></i> Dữ liệu tổng hợp (.json)
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center">
                <div>
                    <strong class="text-dark">{{ $ledger['title'] }}</strong>
                    <span class="text-muted small ml-2">
                        ({{ \Carbon\Carbon::parse($f['start_date'])->format('d/m/Y') }} — {{ \Carbon\Carbon::parse($f['end_date'])->format('d/m/Y') }})
                    </span>
                </div>
                <span class="badge badge-warning text-dark">{{ $ledger['disclaimer'] }}</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-sm mb-0">
                        <thead class="thead-light">
                            <tr>
                                @foreach($ledger['columns'] as $col)
                                    @php
                                        $alignClass = ($col['align'] ?? 'left') === 'right' ? 'text-right' : (($col['align'] ?? 'left') === 'center' ? 'text-center' : 'text-left');
                                    @endphp
                                    <th class="{{ $alignClass }}">{{ $col['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($ledger['rows'] as $row)
                                <tr>
                                    @foreach($ledger['columns'] as $col)
                                        @php
                                            $colKey = $col['key'];
                                            $isMoney = ($col['type'] ?? 'text') === 'money';
                                            $alignClass = ($col['align'] ?? 'left') === 'right' ? 'text-right' : (($col['align'] ?? 'left') === 'center' ? 'text-center' : 'text-left');
                                            $val = $row[$colKey] ?? ($isMoney ? 0 : '');
                                        @endphp
                                        <td class="{{ $alignClass }} {{ $colKey === 'net_revenue' ? 'font-weight-bold' : '' }}">
                                            @if($isMoney)
                                                {{ format_currency((int) $val) }}
                                            @else
                                                {{ $val }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($ledger['columns']) }}" class="text-center text-muted py-4">
                                        Không có chứng từ phát sinh trong kỳ đã chọn.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot class="bg-light font-weight-bold">
                            <tr>
                                @foreach($ledger['columns'] as $col)
                                    @php
                                        $colKey = $col['key'];
                                        $isMoney = ($col['type'] ?? 'text') === 'money';
                                        $alignClass = ($col['align'] ?? 'left') === 'right' ? 'text-right' : (($col['align'] ?? 'left') === 'center' ? 'text-center' : 'text-left');
                                        $totVal = $ledger['totals'][$colKey] ?? ($isMoney ? 0 : '');
                                    @endphp
                                    <td class="{{ $alignClass }}">
                                        @if($isMoney)
                                            {{ format_currency((int) $totVal) }}
                                        @else
                                            {{ $totVal }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center">
                <strong>Bảng tổng hợp dữ liệu phục vụ tờ khai thuế trong kỳ</strong>
                <span class="badge badge-light border text-muted">{{ $declarationSummary['reference_note'] ?? '' }}</span>
            </div>
            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-3 mb-2">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">Doanh thu thuần bán hàng</div>
                            <div class="h5 font-weight-bold text-primary mb-0">{{ format_currency((int) ($declTotals['net_revenue'] ?? 0)) }}</div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-2">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">Tổng thuế ước tính (tham khảo)</div>
                            <div class="h5 font-weight-bold text-dark mb-0">{{ format_currency((int) ($declTotals['estimated_total_tax'] ?? 0)) }}</div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-2">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">Tổng phiếu thu Sổ quỹ trong kỳ</div>
                            <div class="h5 font-weight-bold text-success mb-0">{{ format_currency((int) ($cashSummary['total_receipts'] ?? 0)) }}</div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-2">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">Tổng phiếu chi Sổ quỹ trong kỳ</div>
                            <div class="h5 font-weight-bold text-danger mb-0">{{ format_currency((int) ($cashSummary['total_payments'] ?? 0)) }}</div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Mã nhóm</th>
                                <th>Nhóm ngành thuế</th>
                                <th class="text-right">Doanh thu bán</th>
                                <th class="text-right">Giảm trừ / Trả hàng</th>
                                <th class="text-right">Doanh thu thuần</th>
                                <th class="text-right">% GTGT</th>
                                <th class="text-right">GTGT tham khảo</th>
                                <th class="text-right">% TNCN</th>
                                <th class="text-right">TNCN tham khảo</th>
                                <th class="text-right">Tổng thuế tham khảo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($declarationSummary['industry_groups'] ?? [] as $ig)
                                <tr>
                                    <td class="font-weight-bold">{{ $ig['group_code'] }}</td>
                                    <td>{{ $ig['group_name'] }}</td>
                                    <td class="text-right">{{ format_currency($ig['gross_revenue']) }}</td>
                                    <td class="text-right text-danger">{{ format_currency($ig['return_amount']) }}</td>
                                    <td class="text-right font-weight-bold text-primary">{{ format_currency($ig['net_revenue']) }}</td>
                                    <td class="text-right">{{ number_format($ig['vat_rate'], 2, ',', '.') }}%</td>
                                    <td class="text-right">{{ format_currency($ig['estimated_vat']) }}</td>
                                    <td class="text-right">{{ number_format($ig['pit_rate'], 2, ',', '.') }}%</td>
                                    <td class="text-right">{{ format_currency($ig['estimated_pit']) }}</td>
                                    <td class="text-right font-weight-bold">{{ format_currency($ig['estimated_total_tax']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-3">Chưa có dữ liệu phát sinh trong kỳ.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
