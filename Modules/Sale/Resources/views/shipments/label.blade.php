<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nhãn giao hàng {{ $codeTarget }} — {{ $setting->company_name }}</title>
    <style>
        @if($size === 'k80')
        @page {
            size: 80mm auto;
            margin: 2.5mm;
        }
        @else
        @page {
            size: 105mm 148mm;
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
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Noto Sans', Arial, sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .label-toolbar {
            max-width: 680px;
            margin: 12px auto;
            padding: 10px 14px;
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }

        .label-toolbar__group {
            display: inline-flex;
            gap: 6px;
        }

        .label-toolbar__btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 7px 14px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #1f2937;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }

        .label-toolbar__btn.is-active {
            background: #0e873f;
            border-color: #0e873f;
            color: #ffffff;
        }

        .label-toolbar__btn--primary {
            background: #2f5cdb;
            border-color: #2f5cdb;
            color: #ffffff;
        }

        .label-sheet {
            margin: 12px auto 24px;
            background: #ffffff;
            border: 2px solid #111827;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
            word-break: break-word;
            overflow-wrap: anywhere;
        }

        .label-sheet--a6 {
            width: 105mm;
            min-height: 142mm;
            padding: 3.5mm;
            font-size: 12px;
            line-height: 1.4;
        }

        .label-sheet--k80 {
            width: 80mm;
            padding: 3mm;
            font-size: 11.5px;
            line-height: 1.38;
        }

        .label-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #111827;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }

        .label-carrier {
            font-size: 18px;
            font-weight: 800;
            letter-spacing: 0.5px;
        }

        .label-barcode-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            border-bottom: 1.5px dashed #111827;
            padding-bottom: 8px;
            margin-bottom: 8px;
        }

        .label-barcode-1d {
            flex: 1;
            text-align: center;
            overflow: hidden;
        }

        .label-barcode-1d svg {
            max-width: 100%;
            height: auto;
        }

        .label-tracking-code {
            font-size: 14px;
            font-weight: 800;
            margin-top: 3px;
            letter-spacing: 0.5px;
        }

        .label-party {
            border-bottom: 1px solid #374151;
            padding-bottom: 7px;
            margin-bottom: 7px;
        }

        .label-party__caption {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: #4b5563;
            margin-bottom: 2px;
        }

        .label-party__name {
            font-size: 13.5px;
            font-weight: 700;
        }

        .label-items {
            border-bottom: 1.5px dashed #111827;
            padding-bottom: 7px;
            margin-bottom: 7px;
        }

        .label-items ul {
            margin: 4px 0 0;
            padding-left: 16px;
        }

        .label-cod-box {
            border: 2px solid #111827;
            padding: 8px;
            text-align: center;
            margin-bottom: 6px;
            background: #f9fafb;
        }

        .label-cod-box__title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .label-cod-box__amount {
            font-size: 20px;
            font-weight: 900;
            margin-top: 2px;
        }

        @media print {
            html, body {
                background: #ffffff;
            }
            .label-toolbar {
                display: none !important;
            }
            .label-sheet {
                margin: 0 auto;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="label-toolbar">
        <div class="label-toolbar__group">
            <a
                href="{{ route('shipments.label', ['shipment' => $shipment->id, 'size' => 'a6']) }}"
                class="label-toolbar__btn {{ $size === 'a6' ? 'is-active' : '' }}"
            >
                Khổ A6 (105×148mm)
            </a>
            <a
                href="{{ route('shipments.label', ['shipment' => $shipment->id, 'size' => 'k80']) }}"
                class="label-toolbar__btn {{ $size === 'k80' ? 'is-active' : '' }}"
            >
                Khổ nhiệt K80 (80mm)
            </a>
        </div>
        <button type="button" class="label-toolbar__btn label-toolbar__btn--primary" onclick="window.print()">
            Bấm in nhãn giao hàng
        </button>
    </div>

    <div class="label-sheet label-sheet--{{ $size }}" data-testid="shipment-label-sheet">
        <header class="label-header">
            <div>
                <div class="label-carrier">{{ $shipment->provider_short_label }}</div>
                <div style="font-size: 11px;">{{ $shipment->provider_label }}</div>
            </div>
            <div style="text-align: right; font-size: 11px;">
                <div>Đơn hàng: <strong>{{ $shipment->sale?->reference ?: ('#' . $shipment->sale_id) }}</strong></div>
                <div>Ngày tạo: {{ $shipment->created_at?->format('d/m/Y H:i') }}</div>
            </div>
        </header>

        <section class="label-barcode-box">
            <div class="label-barcode-1d" data-testid="shipment-label-barcode">
                @if(!empty($barcodeSvg))
                    {!! $barcodeSvg !!}
                @endif
                <div class="label-tracking-code">{{ $codeTarget }}</div>
            </div>
            @if(!empty($qrSvg))
                <div data-testid="shipment-label-qr">
                    {!! $qrSvg !!}
                </div>
            @endif
        </section>

        <section class="label-party" data-testid="shipment-label-sender">
            <div class="label-party__caption">Người gửi hàng</div>
            <div class="label-party__name">{{ $setting->company_name }}</div>
            <div>Điện thoại: <strong>{{ $setting->company_phone }}</strong></div>
            <div>Địa chỉ: {{ $setting->company_address }}</div>
        </section>

        <section class="label-party" data-testid="shipment-label-receiver">
            <div class="label-party__caption">Người nhận hàng</div>
            <div class="label-party__name">{{ $shipment->receiver_name }}</div>
            <div>Điện thoại: <strong>{{ $shipment->receiver_phone }}</strong></div>
            <div>Địa chỉ: {{ $shipment->receiver_address }}</div>
        </section>

        <section class="label-items">
            <div style="display: flex; justify-content: space-between; font-weight: 700;">
                <span>Nội dung hàng hóa</span>
                <span>Khối lượng: {{ number_format($shipment->weight_grams, 0, ',', '.') }} g</span>
            </div>
            @if($shipment->sale && $shipment->sale->saleDetails->isNotEmpty())
                <ul>
                    @foreach($shipment->sale->saleDetails as $item)
                        <li>
                            {{ $item->product_name }}
                            @if(!empty($item->variant_label))
                                ({{ $item->variant_label }})
                            @endif
                            × <strong>{{ $item->quantity }}</strong> {{ $item->unit_name ?: '' }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="label-cod-box" data-testid="shipment-label-cod">
            <div class="label-cod-box__title">Tiền thu hộ người nhận (COD)</div>
            <div class="label-cod-box__amount">{{ format_currency($shipment->cod_amount) }}</div>
            <div style="font-size: 11px; margin-top: 2px;">Cước vận chuyển: <strong>{{ $shipment->fee_payer_label_vi }}</strong></div>
        </section>

        @if(!empty($shipment->note))
            <div style="font-size: 11px;">
                <strong>Ghi chú giao hàng:</strong> {{ $shipment->note }}
            </div>
        @endif
    </div>

    @if($autoPrint)
    <script>
        (function () {
            var triggered = false;
            function runPrint() {
                if (triggered) {
                    return;
                }
                triggered = true;
                try {
                    window.focus();
                    window.print();
                } catch (e) {
                }
            }
            if (document.readyState === 'complete') {
                setTimeout(runPrint, 120);
            } else {
                window.addEventListener('load', function () {
                    setTimeout(runPrint, 120);
                });
            }
        })();
    </script>
    @endif
</body>
</html>
