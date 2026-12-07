<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đối chiếu công nợ — {{ $setting->company_name }}</title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 16px;
            background: #f3f4f6;
            color: #111827;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Noto Sans', Arial, sans-serif;
            line-height: 1.5;
        }
        .container {
            max-width: 760px;
            margin: 12px auto 32px;
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
            overflow: hidden;
        }
        .header {
            background: #0e873f;
            color: #ffffff;
            padding: 20px 24px;
        }
        .header h1 {
            margin: 0 0 4px;
            font-size: 20px;
        }
        .header .sub {
            font-size: 13.5px;
            opacity: 0.92;
        }
        .body {
            padding: 22px 24px;
        }
        .summary-box {
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 10px;
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }
        .summary-box.is-clear {
            background: #ecfdf5;
            border-color: #a7f3d0;
        }
        .summary-box .customer-label {
            font-size: 14px;
            color: #374151;
        }
        .summary-box .customer-name {
            font-size: 18px;
            font-weight: 700;
            color: #111827;
        }
        .summary-box .debt-total-label {
            font-size: 13px;
            color: #6b7280;
            text-align: right;
        }
        .summary-box .debt-total-amount {
            font-size: 24px;
            font-weight: 800;
            color: #dc2626;
        }
        .summary-box.is-clear .debt-total-amount {
            color: #059669;
        }
        h2 {
            font-size: 16px;
            margin: 0 0 10px;
            color: #111827;
        }
        .table-wrap {
            overflow-x: auto;
            margin-bottom: 22px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        th, td {
            padding: 10px 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
        }
        th {
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
        }
        .text-right {
            text-align: right;
        }
        .text-danger {
            color: #dc2626;
            font-weight: 700;
        }
        .vietqr-card {
            border: 1px solid #d1d5db;
            border-radius: 10px;
            padding: 18px;
            text-align: center;
            background: #f9fafb;
        }
        .vietqr-card img {
            max-width: 280px;
            width: 100%;
            height: auto;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            background: #ffffff;
            padding: 6px;
        }
        .vietqr-meta {
            margin-top: 10px;
            font-size: 13.5px;
            color: #374151;
        }
        .footer {
            padding: 14px 24px;
            background: #f9fafb;
            border-top: 1px solid #e5e7eb;
            font-size: 12.5px;
            color: #6b7280;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>PHIẾU ĐỐI CHIẾU CÔNG NỢ KHÁCH HÀNG</h1>
            <div class="sub">
                {{ $setting->company_name }}
                @if(!empty($setting->company_phone))
                    &bull; ĐT: {{ $setting->company_phone }}
                @endif
                @if(!empty($setting->company_address))
                    &bull; {{ $setting->company_address }}
                @endif
            </div>
        </div>

        <div class="body">
            <div class="summary-box {{ $totalDebtVnd <= 0 ? 'is-clear' : '' }}">
                <div>
                    <div class="customer-label">Khách hàng</div>
                    <div class="customer-name">{{ $customer->customer_name }}</div>
                </div>
                <div>
                    <div class="debt-total-label">Tổng số tiền còn nợ</div>
                    <div class="debt-total-amount">{{ format_currency($totalDebtVnd) }}</div>
                </div>
            </div>

            <h2>Danh sách hóa đơn còn nợ</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Mã đơn</th>
                            <th>Ngày mua</th>
                            <th class="text-right">Tổng đơn</th>
                            <th class="text-right">Đã trả</th>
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
                                <td><strong>{{ $sale->reference }}</strong></td>
                                <td>{{ \Illuminate\Support\Carbon::parse($rawDate)->format('d/m/Y H:i') }}</td>
                                <td class="text-right">{{ format_currency($sale->total_amount) }}</td>
                                <td class="text-right">{{ format_currency($netPaid) }}</td>
                                <td class="text-right text-danger">{{ format_currency($sale->due_amount) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="text-align: center; color: #6b7280; padding: 16px;">
                                    Hiện không có hóa đơn nào còn nợ.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($totalDebtVnd > 0 && $vietqrUrl)
                <div class="vietqr-card">
                    <h2 style="margin-bottom: 12px;">Quét mã VietQR để thanh toán công nợ</h2>
                    <img src="{{ $vietqrUrl }}" alt="Mã VietQR thanh toán công nợ {{ format_currency($totalDebtVnd) }}">
                    <div class="vietqr-meta">
                        <div>Số tiền thanh toán: <strong>{{ format_currency($totalDebtVnd) }}</strong></div>
                        @if(!empty($setting->bank_account_no))
                            <div>Tài khoản: <strong>{{ $setting->bank_short_name ?: $setting->bank_bin }} — {{ $setting->bank_account_no }}</strong> ({{ $setting->bank_account_name }})</div>
                        @endif
                        <div>Nội dung chuyển khoản: <strong>{{ $safeTransferInfo }}</strong></div>
                    </div>
                </div>
            @endif
        </div>

        <div class="footer">
            Cập nhật lúc {{ now()->format('d/m/Y H:i') }} &bull; Xin chân thành cảm ơn Quý khách đã đồng hành cùng {{ $setting->company_name }}!
        </div>
    </div>
</body>
</html>
