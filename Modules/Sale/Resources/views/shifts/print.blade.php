<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu bàn giao Ca #{{ $shift->id }} — {{ $setting->company_name }}</title>
    <style>
        @if($size === 'a4')
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        @else
        @page {
            size: 80mm auto;
            margin: 3mm;
        }
        @endif

        * {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            background: #f3f4f6;
            color: #111827;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Noto Sans', Arial, 'DejaVu Sans', sans-serif;
        }

        .toolbar {
            max-width: 720px;
            margin: 12px auto;
            padding: 10px 14px;
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            display: flex;
            justify-content: space-between;
            gap: 8px;
        }

        .toolbar a, .toolbar button {
            padding: 6px 12px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #111827;
            text-decoration: none;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
        }

        .toolbar a.is-active {
            background: #0e873f;
            border-color: #0e873f;
            color: #ffffff;
        }

        .sheet {
            margin: 12px auto 24px;
            background: #ffffff;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .sheet--k80 {
            width: 80mm;
            max-width: 80mm;
            padding: 3.5mm;
            font-size: 12.5px;
            line-height: 1.45;
        }

        .sheet--a4 {
            width: 210mm;
            max-width: 100%;
            padding: 12mm;
            font-size: 13.5px;
            line-height: 1.5;
        }

        .header {
            text-align: center;
            border-bottom: 1px dashed #374151;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .title {
            text-align: center;
            font-weight: 700;
            font-size: 1.18em;
            margin: 8px 0 10px;
        }

        .row-line {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 4px;
        }

        .section-title {
            font-weight: 700;
            border-top: 1px dashed #374151;
            padding-top: 6px;
            margin-top: 8px;
            margin-bottom: 6px;
        }

        .highlight {
            font-weight: 700;
            border-top: 1px solid #111827;
            padding-top: 5px;
            margin-top: 5px;
        }

        .signatures {
            display: grid;
            grid-template-columns: 1fr 1fr;
            text-align: center;
            margin-top: 24px;
            padding-bottom: 42px;
        }

        @media print {
            html, body {
                background: #ffffff;
            }
            .no-print {
                display: none !important;
            }
            .sheet {
                margin: 0 auto;
                box-shadow: none;
            }
            .sheet--k80 {
                width: 100%;
                max-width: 74mm;
                padding: 0;
            }
            .sheet--a4 {
                width: 100%;
                max-width: 186mm;
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <div>
            <a href="{{ route('cash-shifts.print', ['shift' => $shift->id, 'size' => 'k80']) }}" class="{{ $size === 'k80' ? 'is-active' : '' }}">Khổ K80</a>
            <a href="{{ route('cash-shifts.print', ['shift' => $shift->id, 'size' => 'a4']) }}" class="{{ $size === 'a4' ? 'is-active' : '' }}">Khổ A4</a>
        </div>
        <button type="button" onclick="window.print()">In phiếu bàn giao</button>
    </div>

    <div class="sheet sheet--{{ $size }}">
        <div class="header">
            <strong>{{ $setting->company_name }}</strong>
            @if(!empty($setting->company_address))
                <div>{{ $setting->company_address }}</div>
            @endif
        </div>

        <div class="title">PHIẾU BÀN GIAO CA BÁN HÀNG</div>

        <div class="row-line">
            <span>Mã ca:</span>
            <strong>#{{ $shift->id }} ({{ $shift->status === 'closed' ? 'Đã đóng' : 'Đang mở' }})</strong>
        </div>
        <div class="row-line">
            <span>Thu ngân:</span>
            <span>{{ $shift->user?->name ?? 'N/A' }}</span>
        </div>
        <div class="row-line">
            <span>Mở ca:</span>
            <span>{{ $shift->opened_at?->format('d/m/Y H:i') }}</span>
        </div>
        <div class="row-line">
            <span>Kết ca:</span>
            <span>{{ $shift->closed_at ? $shift->closed_at->format('d/m/Y H:i') : 'Chưa đóng' }}</span>
        </div>
        <div class="row-line">
            <span>Số đơn hoàn tất:</span>
            <strong>{{ $summary['sales_count'] }} đơn</strong>
        </div>

        <div class="section-title">THỰC THU THEO PHƯƠNG THỨC</div>
        <div class="row-line">
            <span>Tiền mặt (ròng):</span>
            <span>{{ format_currency($summary['by_method']['Cash'] ?? 0) }}</span>
        </div>
        <div class="row-line">
            <span>Chuyển khoản:</span>
            <span>{{ format_currency($summary['by_method']['Bank Transfer'] ?? 0) }}</span>
        </div>
        <div class="row-line">
            <span>Thẻ:</span>
            <span>{{ format_currency($summary['by_method']['Card'] ?? 0) }}</span>
        </div>
        <div class="row-line">
            <span>Ví điện tử:</span>
            <span>{{ format_currency($summary['by_method']['E-Wallet'] ?? 0) }}</span>
        </div>
        <div class="row-line highlight">
            <span>Tổng thực thu:</span>
            <span>{{ format_currency($summary['total_collected']) }}</span>
        </div>

        <div class="section-title">ĐỐI SOÁT TIỀN MẶT TRONG KÉT</div>
        <div class="row-line">
            <span>Tiền đầu ca (+):</span>
            <span>{{ format_currency($summary['opening_cash']) }}</span>
        </div>
        <div class="row-line">
            <span>Khách đưa tiền mặt (+):</span>
            <span>{{ format_currency($summary['cash_tendered']) }}</span>
        </div>
        <div class="row-line">
            <span>Tiền thừa trả khách (-):</span>
            <span>-{{ format_currency($summary['change_given']) }}</span>
        </div>
        <div class="row-line">
            <span>Hoàn trả hàng tiền mặt (-):</span>
            <span>-{{ format_currency($summary['cash_refunds']) }}</span>
        </div>
        @if(($summary['other_cash_in'] ?? 0) > 0)
        <div class="row-line">
            <span>Thu tiền mặt khác (Sổ quỹ +):</span>
            <span>{{ format_currency($summary['other_cash_in']) }}</span>
        </div>
        @endif
        @if(($summary['other_cash_out'] ?? 0) > 0)
        <div class="row-line">
            <span>Chi tiền mặt khác (Sổ quỹ -):</span>
            <span>-{{ format_currency($summary['other_cash_out']) }}</span>
        </div>
        @endif
        <div class="row-line highlight">
            <span>Tiền mặt dự kiến:</span>
            <span>{{ format_currency($summary['expected_cash']) }}</span>
        </div>
        @if($summary['counted_cash'] !== null)
            <div class="row-line">
                <span>Tiền đếm thực tế:</span>
                <strong>{{ format_currency($summary['counted_cash']) }}</strong>
            </div>
            <div class="row-line">
                <span>Chênh lệch:</span>
                <strong>{{ $summary['difference'] > 0 ? '+' : '' }}{{ format_currency($summary['difference']) }}</strong>
            </div>
        @endif

        @if(!empty($shift->note))
            <div class="section-title">GHI CHÚ</div>
            <div>{{ $shift->note }}</div>
        @endif

        <div class="signatures">
            <div>
                <strong>Người giao ca</strong>
                <div>(Ký, họ tên)</div>
            </div>
            <div>
                <strong>Người nhận / Quản lý</strong>
                <div>(Ký, họ tên)</div>
            </div>
        </div>
    </div>

    @if($autoPrint)
    <script>
        window.addEventListener('load', function () {
            setTimeout(function () {
                try { window.print(); } catch (e) {}
            }, 120);
        });
    </script>
    @endif
</body>
</html>
