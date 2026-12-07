<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $voucher->kind === 'receipt' ? 'PHIẾU THU' : 'PHIẾU CHI' }} {{ $voucher->code }} — {{ $setting->company_name }}</title>
    <style>
        @page {
            size: A5 landscape;
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            background: #f3f4f6;
            color: #111827;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Noto Sans', Arial, 'DejaVu Sans', sans-serif;
            font-size: 13.5px;
            line-height: 1.5;
        }

        .toolbar {
            width: 210mm;
            max-width: 96%;
            margin: 12px auto;
            padding: 10px 14px;
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .toolbar a, .toolbar button {
            padding: 6px 14px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #111827;
            text-decoration: none;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
        }

        .toolbar button.btn-print {
            background: #0e873f;
            border-color: #0e873f;
            color: #ffffff;
        }

        .sheet-a5 {
            width: 210mm;
            min-height: 148mm;
            max-width: 96%;
            margin: 12px auto 24px;
            padding: 10mm 12mm;
            background: #ffffff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
            position: relative;
        }

        .top-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
        }

        .company-info {
            font-size: 13px;
        }

        .voucher-meta {
            text-align: right;
            font-size: 12.5px;
        }

        .voucher-title {
            text-align: center;
            margin: 12px 0 14px;
        }

        .voucher-title h1 {
            margin: 0;
            font-size: 22px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .voucher-title .date-line {
            font-style: italic;
            font-size: 13px;
            color: #374151;
            margin-top: 2px;
        }

        .void-banner {
            border: 2px solid #dc2626;
            color: #dc2626;
            padding: 6px 12px;
            border-radius: 6px;
            font-weight: 700;
            text-align: center;
            margin-bottom: 10px;
        }

        .detail-rows {
            margin-top: 8px;
        }

        .detail-row {
            margin-bottom: 7px;
            display: flex;
            gap: 8px;
        }

        .detail-row .label {
            min-width: 175px;
            color: #374151;
        }

        .detail-row .value {
            flex: 1;
            border-bottom: 1px dotted #9ca3af;
            padding-bottom: 1px;
        }

        .signatures {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            text-align: center;
            margin-top: 22px;
            padding-bottom: 44px;
            font-size: 12.5px;
        }

        .signatures .sig-sub {
            font-style: italic;
            color: #4b5563;
            font-size: 11.5px;
        }

        @media print {
            html, body {
                background: #ffffff;
            }
            .no-print {
                display: none !important;
            }
            .sheet-a5 {
                width: 100%;
                max-width: 100%;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <a href="{{ route('cashbook.index') }}">&larr; Quay lại Sổ quỹ</a>
        <div>
            <span style="margin-right: 10px; color: #4b5563; font-size: 12.5px;">Khổ chuẩn A5 (210 &times; 148 mm)</span>
            <button type="button" class="btn-print" onclick="window.print()">In phiếu A5</button>
        </div>
    </div>

    <div class="sheet-a5">
        <div class="top-row">
            <div class="company-info">
                <strong>{{ $setting->company_name }}</strong>
                @if(!empty($setting->company_address))
                    <div>Địa chỉ: {{ $setting->company_address }}</div>
                @endif
                @if(!empty($setting->company_phone))
                    <div>Điện thoại: {{ $setting->company_phone }}</div>
                @endif
            </div>
            <div class="voucher-meta">
                <div><strong>Số phiếu: {{ $voucher->code }}</strong></div>
                <div>Quỹ: {{ $voucher->account?->name }}</div>
                @if($voucher->cash_shift_id)
                    <div>Ca bán hàng: #{{ $voucher->cash_shift_id }}</div>
                @endif
            </div>
        </div>

        <div class="voucher-title">
            <h1>{{ $voucher->kind === 'receipt' ? 'PHIẾU THU' : 'PHIẾU CHI' }}</h1>
            <div class="date-line">
                Ngày {{ $voucher->voucher_date?->format('d') }} tháng {{ $voucher->voucher_date?->format('m') }} năm {{ $voucher->voucher_date?->format('Y') }}
                ({{ $voucher->voucher_date?->format('H:i') }})
            </div>
        </div>

        @if($voucher->trashed())
            <div class="void-banner">
                PHIẾU ĐÃ HỦY — Lý do: {{ $voucher->void_reason ?: 'Không rõ' }}
            </div>
        @endif

        <div class="detail-rows">
            <div class="detail-row">
                <span class="label">{{ $voucher->kind === 'receipt' ? 'Họ và tên người nộp tiền:' : 'Họ và tên người nhận tiền:' }}</span>
                <strong class="value">{{ $voucher->counterparty_display_name }}</strong>
            </div>

            <div class="detail-row">
                <span class="label">Nhóm nghiệp vụ:</span>
                <span class="value">{{ $voucher->type?->name }}</span>
            </div>

            <div class="detail-row">
                <span class="label">{{ $voucher->kind === 'receipt' ? 'Lý do nộp:' : 'Lý do chi:' }}</span>
                <span class="value">{{ $voucher->note ?: $voucher->type?->name }}</span>
            </div>

            <div class="detail-row">
                <span class="label">Số tiền:</span>
                <strong class="value" style="font-size: 15px;">{{ format_currency($amountVnd) }}</strong>
            </div>

            <div class="detail-row">
                <span class="label">Số tiền viết bằng chữ:</span>
                <em class="value"><strong>{{ $amountInWords }}</strong></em>
            </div>
        </div>

        <div class="signatures">
            <div>
                <strong>Người lập phiếu</strong>
                <div class="sig-sub">(Ký, họ tên)</div>
                <div style="margin-top: 38px;">{{ $voucher->user?->name ?? '' }}</div>
            </div>
            <div>
                <strong>{{ $voucher->kind === 'receipt' ? 'Người nộp tiền' : 'Người nhận tiền' }}</strong>
                <div class="sig-sub">(Ký, họ tên)</div>
            </div>
            <div>
                <strong>Thủ quỹ</strong>
                <div class="sig-sub">(Ký, họ tên)</div>
            </div>
            <div>
                <strong>Quản lý cửa hàng</strong>
                <div class="sig-sub">(Ký, đóng dấu)</div>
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
