<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hóa đơn {{ $sale->reference }} — {{ $setting->company_name }}</title>
    <style>
        @if($size === 'k57')
        @page {
            size: 57mm auto;
            margin: 2mm;
        }
        @elseif($size === 'a4')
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
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Noto Sans', 'Helvetica Neue', Arial, 'DejaVu Sans', sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .receipt-toolbar {
            max-width: 760px;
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

        .receipt-toolbar__sizes {
            display: inline-flex;
            gap: 6px;
        }

        .receipt-toolbar__btn {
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

        .receipt-toolbar__btn.is-active {
            background: #0e873f;
            border-color: #0e873f;
            color: #ffffff;
        }

        .receipt-toolbar__btn--print {
            background: #2f5cdb;
            border-color: #2f5cdb;
            color: #ffffff;
        }

        .receipt-sheet {
            margin: 12px auto 24px;
            background: #ffffff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
            word-break: break-word;
            overflow-wrap: anywhere;
        }

        .receipt-sheet--k57 {
            width: 57mm;
            max-width: 57mm;
            padding: 2.5mm;
            font-size: 11px;
            line-height: 1.38;
        }

        .receipt-sheet--k80 {
            width: 80mm;
            max-width: 80mm;
            padding: 3.5mm;
            font-size: 12.5px;
            line-height: 1.42;
        }

        .receipt-sheet--a4 {
            width: 210mm;
            max-width: 100%;
            padding: 12mm;
            font-size: 13.5px;
            line-height: 1.5;
        }

        .receipt-header {
            text-align: center;
            border-bottom: 1px dashed #374151;
            padding-bottom: 8px;
            margin-bottom: 8px;
        }

        .receipt-sheet--a4 .receipt-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            text-align: left;
            border-bottom: 2px solid #111827;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }

        .receipt-logo {
            max-height: 40px;
            max-width: 120px;
            object-fit: contain;
            margin-bottom: 4px;
        }

        .receipt-company-name {
            margin: 0;
            font-size: 1.2em;
            font-weight: 700;
            text-transform: uppercase;
        }

        .receipt-company-meta {
            margin: 2px 0 0;
            font-size: 0.9em;
            color: #374151;
        }

        .receipt-title {
            text-align: center;
            font-size: 1.18em;
            font-weight: 700;
            margin: 6px 0 8px;
            letter-spacing: 0.02em;
        }

        .receipt-sheet--a4 .receipt-title {
            font-size: 1.45em;
            margin: 12px 0 16px;
        }

        .receipt-meta {
            margin-bottom: 8px;
            font-size: 0.94em;
        }

        .receipt-meta__row {
            display: flex;
            justify-content: space-between;
            gap: 6px;
            margin-bottom: 2px;
        }

        .receipt-sheet--a4 .receipt-meta {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px 24px;
            margin-bottom: 14px;
        }

        .receipt-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .receipt-table th {
            border-top: 1px dashed #374151;
            border-bottom: 1px dashed #374151;
            padding: 4px 2px;
            text-align: left;
            font-weight: 700;
            font-size: 0.92em;
        }

        .receipt-table td {
            padding: 4px 2px;
            vertical-align: top;
            border-bottom: 1px dotted #d1d5db;
        }

        .receipt-sheet--a4 .receipt-table th,
        .receipt-sheet--a4 .receipt-table td {
            border: 1px solid #9ca3af;
            padding: 7px 9px;
        }

        .receipt-sheet--a4 .receipt-table th {
            background: #f3f4f6;
        }

        .text-right {
            text-align: right !important;
        }

        .text-center {
            text-align: center !important;
        }

        .receipt-item-sub {
            font-size: 0.88em;
            color: #4b5563;
        }

        .receipt-totals {
            border-top: 1px dashed #374151;
            padding-top: 6px;
            margin-top: 4px;
        }

        .receipt-sheet--a4 .receipt-totals {
            max-width: 360px;
            margin-left: auto;
            border-top: none;
        }

        .receipt-totals__row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 3px;
        }

        .receipt-totals__row--grand {
            font-size: 1.12em;
            font-weight: 700;
            border-top: 1px solid #111827;
            padding-top: 5px;
            margin-top: 4px;
        }

        .receipt-words {
            margin: 6px 0 8px;
            font-style: italic;
            font-size: 0.92em;
        }

        .receipt-payments {
            border-top: 1px dashed #6b7280;
            padding-top: 6px;
            margin-top: 6px;
            font-size: 0.94em;
        }

        .receipt-qr {
            margin-top: 10px;
            padding-top: 8px;
            border-top: 1px dashed #6b7280;
            text-align: center;
        }

        .receipt-qr__img {
            width: 140px;
            max-width: 100%;
            height: auto;
        }

        .receipt-sheet--k57 .receipt-qr__img {
            width: 112px;
        }

        .receipt-qr__meta {
            font-size: 0.86em;
            margin-top: 4px;
            color: #374151;
        }

        .receipt-signatures {
            display: grid;
            grid-template-columns: 1fr 1fr;
            text-align: center;
            margin-top: 28px;
            padding-bottom: 48px;
        }

        .receipt-footer {
            margin-top: 10px;
            padding-top: 8px;
            border-top: 1px dashed #6b7280;
            text-align: center;
            font-size: 0.9em;
        }

        @media print {
            html, body {
                background: #ffffff;
            }

            .no-print {
                display: none !important;
            }

            .receipt-sheet {
                margin: 0 auto;
                box-shadow: none;
            }

            .receipt-sheet--k57 {
                width: 100%;
                max-width: 53mm;
                padding: 0;
            }

            .receipt-sheet--k80 {
                width: 100%;
                max-width: 74mm;
                padding: 0;
            }

            .receipt-sheet--a4 {
                width: 100%;
                max-width: 186mm;
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-toolbar no-print">
        <div class="receipt-toolbar__sizes">
            @foreach(['k57' => 'Khổ K57 (57mm)', 'k80' => 'Khổ K80 (80mm)', 'a4' => 'Khổ A4'] as $sKey => $sLabel)
                <a
                    href="{{ route('sales.receipt', ['sale' => $sale->id, 'size' => $sKey]) }}"
                    class="receipt-toolbar__btn {{ $size === $sKey ? 'is-active' : '' }}"
                >
                    {{ $sLabel }}
                </a>
            @endforeach
        </div>
        <div>
            <button type="button" class="receipt-toolbar__btn receipt-toolbar__btn--print" onclick="window.print()">
                In hóa đơn
            </button>
        </div>
    </div>

    <div class="receipt-sheet receipt-sheet--{{ $size }}">
        <header class="receipt-header">
            <div>
                @if(($setting->receipt_show_logo ?? true) && file_exists(public_path('images/logo-dark.png')))
                    <img src="{{ asset('images/logo-dark.png') }}" alt="{{ $setting->company_name }}" class="receipt-logo">
                @endif
                <h1 class="receipt-company-name">{{ $setting->company_name }}</h1>
                @if(($setting->receipt_show_address ?? true) && !empty($setting->company_address))
                    <p class="receipt-company-meta">Đ/c: {{ $setting->company_address }}</p>
                @endif
                @if(($setting->receipt_show_phone ?? true) && !empty($setting->company_phone))
                    <p class="receipt-company-meta">SĐT: {{ $setting->company_phone }}</p>
                @endif
            </div>
            @if($size === 'a4')
                <div class="text-right">
                    <div><strong>Mã đơn:</strong> {{ $sale->reference }}</div>
                    <div><strong>Ngày lập:</strong> {{ \Carbon\Carbon::parse($sale->date)->format('d/m/Y H:i') }}</div>
                </div>
            @endif
        </header>

        <div class="receipt-title">HÓA ĐƠN BÁN HÀNG</div>

        <section class="receipt-meta">
            @if($size !== 'a4')
                <div class="receipt-meta__row">
                    <span>Mã đơn:</span>
                    <strong>{{ $sale->reference }}</strong>
                </div>
                <div class="receipt-meta__row">
                    <span>Ngày giờ:</span>
                    <span>{{ \Carbon\Carbon::parse($sale->date)->format('d/m/Y H:i') }}</span>
                </div>
            @endif
            <div class="receipt-meta__row">
                <span>Thu ngân:</span>
                <span>{{ $cashierName }}</span>
            </div>
            <div class="receipt-meta__row">
                <span>Khách hàng:</span>
                <span>
                    {{ $sale->customer_name }}
                    @if($customer && (int) $customer->id !== 1 && !empty($customer->customer_phone))
                        ({{ $customer->customer_phone }})
                    @endif
                </span>
            </div>
            @if(!empty($sale->payment_ref))
                <div class="receipt-meta__row">
                    <span>Mã tham chiếu CK:</span>
                    <strong>{{ $sale->payment_ref }}</strong>
                </div>
            @endif
        </section>

        @if($size === 'a4')
            <table class="receipt-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 42px;">STT</th>
                        <th>Tên hàng hóa</th>
                        <th class="text-center" style="width: 68px;">SL</th>
                        <th class="text-right" style="width: 115px;">Đơn giá</th>
                        <th class="text-right" style="width: 115px;">Chiết khấu</th>
                        <th class="text-right" style="width: 125px;">Thành tiền</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($sale->saleDetails as $idx => $detail)
                        @php
                            $lineDisc = (int) round($detail->line_discount_amount ?? 0);
                        @endphp
                        <tr>
                            <td class="text-center">{{ $idx + 1 }}</td>
                            <td>
                                <strong>{{ $detail->product_name }}</strong>
                                @if(!empty($detail->is_gift))
                                    <span>(🎁 Quà tặng KM)</span>
                                @endif
                                @if(!empty($detail->variant_label))
                                    <div class="receipt-item-sub">Phân loại: {{ $detail->variant_label }}</div>
                                @endif
                                @if(!empty($detail->note))
                                    <div class="receipt-item-sub">Ghi chú: {{ $detail->note }}</div>
                                @endif
                            </td>
                            <td class="text-center">
                                {{ $detail->quantity }}{{ !empty($detail->unit_name) ? ' ' . $detail->unit_name : '' }}
                            </td>
                            <td class="text-right">{{ format_currency($detail->unit_price) }}</td>
                            <td class="text-right">{{ $lineDisc > 0 ? '-' . format_currency($lineDisc) : '0 ₫' }}</td>
                            <td class="text-right"><strong>{{ format_currency($detail->sub_total) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <table class="receipt-table">
                <thead>
                    <tr>
                        <th>Hàng hóa</th>
                        <th class="text-right">Thành tiền</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($sale->saleDetails as $detail)
                        @php
                            $lineDisc = (int) round($detail->line_discount_amount ?? 0);
                        @endphp
                        <tr>
                            <td>
                                <div>
                                    <strong>{{ $detail->product_name }}</strong>
                                    @if(!empty($detail->is_gift))
                                        <span>(🎁 Quà tặng)</span>
                                    @endif
                                    @if(!empty($detail->variant_label))
                                        <span>({{ $detail->variant_label }})</span>
                                    @endif
                                </div>
                                <div class="receipt-item-sub">
                                    {{ $detail->quantity }}{{ !empty($detail->unit_name) ? ' ' . $detail->unit_name : '' }} x {{ format_currency($detail->unit_price) }}
                                    @if($lineDisc > 0)
                                        (CK: -{{ format_currency($lineDisc) }})
                                    @endif
                                </div>
                                @if(!empty($detail->note))
                                    <div class="receipt-item-sub">Ghi chú: {{ $detail->note }}</div>
                                @endif
                            </td>
                            <td class="text-right">
                                <strong>{{ format_currency($detail->sub_total) }}</strong>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <section class="receipt-totals">
            @if($discountVnd > 0 || ($sale->relationLoaded('salePromotions') && $sale->salePromotions->isNotEmpty()))
                <div class="receipt-totals__row">
                    <span>Tổng tiền hàng:</span>
                    <span>{{ format_currency($itemsSubtotalVnd) }}</span>
                </div>
                @if($sale->relationLoaded('salePromotions') && $sale->salePromotions->isNotEmpty())
                    @foreach($sale->salePromotions as $sp)
                        <div class="receipt-totals__row">
                            <span>🎁 {{ $sp->name }}:</span>
                            <span>{{ $sp->discount_amount > 0 ? '-' . format_currency($sp->discount_amount) : 'Quà tặng 0 ₫' }}</span>
                        </div>
                    @endforeach
                @endif
                @if($discountVnd > 0)
                    <div class="receipt-totals__row">
                        <span>
                            Tổng giảm giá{{ $sale->discount_percentage > 0 ? ' (' . $sale->discount_percentage . '%)' : '' }}:
                        </span>
                        <span>-{{ format_currency($discountVnd) }}</span>
                    </div>
                @endif
            @endif

            <div class="receipt-totals__row receipt-totals__row--grand">
                <span>TỔNG THANH TOÁN:</span>
                <span>{{ format_currency($totalVnd) }}</span>
            </div>
        </section>

        <div class="receipt-words">
            Bằng chữ: <strong>{{ $amountInWords }}</strong>
        </div>

        <section class="receipt-payments">
            @foreach($paymentLines as $pLine)
                <div class="receipt-totals__row">
                    <span>{{ $pLine['label'] }}:</span>
                    <span>{{ format_currency($pLine['amount']) }}</span>
                </div>
            @endforeach

            @if($changeVnd > 0)
                <div class="receipt-totals__row">
                    <span>Tiền khách đưa:</span>
                    <span>{{ format_currency($paidVnd) }}</span>
                </div>
                <div class="receipt-totals__row">
                    <span>Tiền thừa trả khách:</span>
                    <strong>{{ format_currency($changeVnd) }}</strong>
                </div>
            @endif

            @if($dueVnd > 0)
                <div class="receipt-totals__row">
                    <span>Số còn nợ:</span>
                    <strong>{{ format_currency($dueVnd) }}</strong>
                </div>
            @endif
        </section>

        @if($customer && (int) $customer->id !== 1 && (($pointsRedeemed ?? 0) > 0 || ($pointsEarned ?? 0) > 0 || ($customerPointsBalance ?? 0) > 0 || ($setting->loyalty_enabled ?? true)))
            <section class="receipt-payments receipt-loyalty">
                <div class="receipt-totals__row">
                    <span>Điểm dùng trong đơn:</span>
                    <span>
                        {{ number_format((int) ($pointsRedeemed ?? 0), 0, ',', '.') }} điểm
                        @if(($pointsRedeemedAmountVnd ?? 0) > 0)
                            ({{ format_currency($pointsRedeemedAmountVnd) }})
                        @endif
                    </span>
                </div>
                <div class="receipt-totals__row">
                    <span>Điểm tích lũy cộng thêm:</span>
                    <strong>+{{ number_format((int) ($pointsEarned ?? 0), 0, ',', '.') }} điểm</strong>
                </div>
                <div class="receipt-totals__row">
                    <span>Tổng điểm tích lũy hiện tại:</span>
                    <strong>{{ number_format((int) ($customerPointsBalance ?? 0), 0, ',', '.') }} điểm</strong>
                </div>
            </section>
        @endif

        @if(!empty($sale->note))
            <div class="receipt-words">
                Ghi chú đơn: {{ $sale->note }}
            </div>
        @endif

        @if(!empty($issuedEInvoice))
            <section class="receipt-qr receipt-einvoice" data-testid="receipt-einvoice-block">
                <div style="font-weight: 700; margin-bottom: 4px;">TRA CỨU HÓA ĐƠN ĐIỆN TỬ</div>
                <div class="receipt-qr__meta" style="text-align: left;">
                    @if(!empty($issuedEInvoice->series) || !empty($issuedEInvoice->number))
                        <div class="receipt-totals__row">
                            <span>Ký hiệu / Số HĐĐT:</span>
                            <strong>{{ trim(($issuedEInvoice->series ? $issuedEInvoice->series . ' - ' : '') . ($issuedEInvoice->number ?? '')) }}</strong>
                        </div>
                    @endif
                    @if(!empty($issuedEInvoice->lookup_code))
                        <div class="receipt-totals__row">
                            <span>Mã tra cứu HĐĐT:</span>
                            <strong data-testid="receipt-einvoice-lookup-code">{{ $issuedEInvoice->lookup_code }}</strong>
                        </div>
                    @endif
                    <div class="receipt-totals__row">
                        <span>Người mua:</span>
                        <span>{{ $issuedEInvoice->buyer_name }}</span>
                    </div>
                    @if(!empty($issuedEInvoice->buyer_tax_code))
                        <div class="receipt-totals__row">
                            <span>MST người mua:</span>
                            <strong>{{ $issuedEInvoice->buyer_tax_code }}</strong>
                        </div>
                    @endif
                </div>
                @if(!empty($einvoiceQrSvg))
                    <div style="margin-top: 6px; display: inline-block;" data-testid="receipt-einvoice-qr">
                        {!! $einvoiceQrSvg !!}
                    </div>
                @endif
                @if(!empty($issuedEInvoice->lookup_url))
                    <div class="receipt-qr__meta" style="word-break: break-all;">
                        Tra cứu tại: {{ $issuedEInvoice->lookup_url }}
                    </div>
                @endif
            </section>
        @endif

        @if(!empty($qrImageUrl))
            <section class="receipt-qr">
                <img
                    src="{{ $qrImageUrl }}"
                    alt="Mã VietQR thanh toán"
                    class="receipt-qr__img"
                    onerror="this.style.display='none'"
                >
                <div class="receipt-qr__meta">
                    <div>
                        <strong>{{ $setting->bank_short_name ?: $setting->bank_bin }}</strong>
                        — STK: <strong>{{ $setting->bank_account_no }}</strong>
                    </div>
                    @if(!empty($setting->bank_account_name))
                        <div>Chủ TK: {{ $setting->bank_account_name }}</div>
                    @endif
                    <div>Số tiền: {{ format_currency($qrAmountVnd) }} | ND: <strong>{{ $qrAddInfo }}</strong></div>
                </div>
            </section>
        @endif

        @if($size === 'a4')
            <section class="receipt-signatures">
                <div>
                    <strong>Người mua hàng</strong>
                    <div class="receipt-item-sub">(Ký, ghi rõ họ tên)</div>
                </div>
                <div>
                    <strong>Thu ngân / Người bán</strong>
                    <div class="receipt-item-sub">(Ký, ghi rõ họ tên)</div>
                </div>
            </section>
        @endif

        @if(!empty($setting->receipt_thank_you_message))
            <footer class="receipt-footer">
                {{ $setting->receipt_thank_you_message }}
            </footer>
        @endif
    </div>

    @if($autoPrint)
    <script>
        (function () {
            var printed = false;
            function triggerPrint() {
                if (printed) {
                    return;
                }
                printed = true;
                try {
                    window.focus();
                    window.print();
                } catch (err) {
                    // ignore print dialog errors in headless environments
                }
            }

            if (document.readyState === 'complete') {
                setTimeout(triggerPrint, 120);
            } else {
                window.addEventListener('load', function () {
                    setTimeout(triggerPrint, 120);
                });
                setTimeout(triggerPrint, 900);
            }
        })();
    </script>
    @endif
</body>
</html>
