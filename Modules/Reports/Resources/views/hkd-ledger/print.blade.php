<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <title>{{ $ledger['title'] }} ({{ $ledger['filters']['start_date'] }} - {{ $ledger['filters']['end_date'] }})</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 11.5px;
            line-height: 1.4;
            color: #111827;
            margin: 0;
            padding: 12px;
            background: #ffffff;
        }
        .toolbar {
            margin-bottom: 14px;
            padding: 10px 14px;
            background: #f3f4f6;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .btn-print {
            background: #0e873f;
            color: #ffffff;
            border: none;
            padding: 7px 16px;
            border-radius: 4px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
        }
        .header-row {
            width: 100%;
            margin-bottom: 12px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            vertical-align: top;
        }
        .store-name {
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .disclaimer-box {
            border: 1px dashed #b45309;
            background: #fffbeb;
            color: #78350f;
            padding: 6px 10px;
            font-size: 11px;
            text-align: center;
            margin: 8px 0 12px;
            font-weight: bold;
        }
        .ledger-title {
            text-align: center;
            font-size: 16px;
            font-weight: bold;
            text-transform: uppercase;
            margin: 6px 0 3px;
        }
        .ledger-period {
            text-align: center;
            font-size: 11.5px;
            margin-bottom: 12px;
        }
        table.ledger-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        table.ledger-table th,
        table.ledger-table td {
            border: 1px solid #374151;
            padding: 5px 6px;
            vertical-align: top;
        }
        table.ledger-table th {
            background: #f3f4f6;
            font-weight: bold;
            text-align: center;
        }
        table.ledger-table tfoot td {
            background: #f9fafb;
            font-weight: bold;
        }
        .text-right {
            text-align: right !important;
        }
        .text-center {
            text-align: center !important;
        }
        .text-left {
            text-align: left !important;
        }
        .signatures {
            width: 100%;
            margin-top: 22px;
        }
        .signatures td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding-bottom: 52px;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                padding: 0;
            }
        }
    </style>
</head>
<body>
    @if(empty($isPdf))
        <div class="toolbar no-print">
            <div>
                <strong>{{ $ledger['title'] }}</strong> — {{ $ledger['disclaimer'] }}
            </div>
            <div>
                <button type="button" class="btn-print" onclick="window.print()">In sổ A4</button>
            </div>
        </div>
    @endif

    <div class="header-row">
        <table class="header-table">
            <tr>
                <td style="width: 60%;">
                    <div class="store-name">{{ $ledger['store_profile']['company_name'] }}</div>
                    @if(!empty($ledger['store_profile']['company_address']))
                        <div>Địa chỉ: {{ $ledger['store_profile']['company_address'] }}</div>
                    @endif
                    @if(!empty($ledger['store_profile']['tax_code']))
                        <div>Mã số thuế: <strong>{{ $ledger['store_profile']['tax_code'] }}</strong></div>
                    @endif
                </td>
                <td style="width: 40%; text-align: right;">
                    <div><strong>Mẫu sổ khung cấu hình</strong></div>
                    <div style="font-size: 10.5px; color: #4b5563;">Ngày in: {{ now()->format('d/m/Y H:i') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="ledger-title">{{ $ledger['title'] }}</div>
    <div class="ledger-period">
        Kỳ từ ngày <strong>{{ \Carbon\Carbon::parse($ledger['filters']['start_date'])->format('d/m/Y') }}</strong>
        đến ngày <strong>{{ \Carbon\Carbon::parse($ledger['filters']['end_date'])->format('d/m/Y') }}</strong>
    </div>

    <div class="disclaimer-box">
        {{ $ledger['disclaimer'] }}
    </div>

    <table class="ledger-table">
        <thead>
            <tr>
                @foreach($ledger['columns'] as $col)
                    <th>{{ $col['label'] }}</th>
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
                        <td class="{{ $alignClass }}">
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
                    <td colspan="{{ count($ledger['columns']) }}" class="text-center">
                        Không có chứng từ phát sinh trong kỳ đã chọn.
                    </td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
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

    <table class="signatures">
        <tr>
            <td>
                <strong>Người ghi sổ</strong><br>
                <em>(Ký, ghi rõ họ tên)</em>
            </td>
            <td>
                <em>Ngày ..... tháng ..... năm .........</em><br>
                <strong>Người đại diện hộ kinh doanh</strong><br>
                <em>(Ký, đóng dấu / ghi rõ họ tên)</em>
            </td>
        </tr>
    </table>

    @if(!empty($autoPrint) && empty($isPdf))
        <script>
            window.addEventListener('load', function () {
                setTimeout(function () { window.print(); }, 150);
            });
        </script>
    @endif
</body>
</html>
