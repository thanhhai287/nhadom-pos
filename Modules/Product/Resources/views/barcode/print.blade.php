<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>In tem mã vạch ({{ $sheet['columns'] }} cột — {{ $sheet['paper_size'] }}mm)</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        @page {
            size: {{ $sheet['page_width_mm'] }}mm {{ $sheet['height_mm'] }}mm;
            margin: 0;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            color: #000;
            background: #f4f6f9;
        }
        .bc-toolbar {
            padding: 12px 16px;
            background: #1f2937;
            color: #fff;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .bc-toolbar button {
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 8px 16px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }
        .bc-sheet-wrap {
            padding: 16px;
            display: flex;
            justify-content: center;
        }
        .barcode-grid {
            display: grid;
            column-gap: {{ $sheet['gap_mm'] }}mm;
            row-gap: {{ $sheet['gap_mm'] }}mm;
            background: #fff;
        }
        .barcode-grid--cols-2 {
            grid-template-columns: repeat(2, {{ $sheet['width_mm'] }}mm);
        }
        .barcode-grid--cols-3 {
            grid-template-columns: repeat(3, {{ $sheet['width_mm'] }}mm);
        }
        .barcode-sticker {
            width: {{ $sheet['width_mm'] }}mm;
            height: {{ $sheet['height_mm'] }}mm;
            border: 1px dashed #cbd5e1;
            padding: 1.2mm 1.5mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            align-items: center;
            text-align: center;
            overflow: hidden;
            background: #fff;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .barcode-sticker--35x22 .barcode-sticker__title {
            font-size: 6.5pt;
            line-height: 1.15;
            font-weight: 700;
            max-height: 15pt;
            overflow: hidden;
            width: 100%;
        }
        .barcode-sticker--50x30 .barcode-sticker__title {
            font-size: 8pt;
            line-height: 1.2;
            font-weight: 700;
            max-height: 20pt;
            overflow: hidden;
            width: 100%;
        }
        .barcode-sticker__svg {
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            overflow: hidden;
        }
        .barcode-sticker__svg svg {
            max-width: 100%;
            height: auto;
            display: block;
        }
        .barcode-sticker--35x22 .barcode-sticker__code {
            font-size: 6pt;
            font-family: monospace;
            letter-spacing: 0.3px;
            line-height: 1;
        }
        .barcode-sticker--50x30 .barcode-sticker__code {
            font-size: 7.5pt;
            font-family: monospace;
            letter-spacing: 0.5px;
            line-height: 1.1;
        }
        .barcode-sticker--35x22 .barcode-sticker__price {
            font-size: 7.5pt;
            font-weight: 800;
            line-height: 1.1;
        }
        .barcode-sticker--50x30 .barcode-sticker__price {
            font-size: 9.5pt;
            font-weight: 800;
            line-height: 1.15;
        }
        @media print {
            body {
                background: #fff;
            }
            .bc-toolbar {
                display: none !important;
            }
            .bc-sheet-wrap {
                padding: 0;
                display: block;
            }
            .barcode-grid {
                row-gap: 0;
            }
            .barcode-sticker {
                border: none;
            }
        }
    </style>
</head>
<body>
    <div class="bc-toolbar">
        <div>
            <strong>Bản in tem mã vạch:</strong>
            Mẫu {{ $sheet['columns'] }} cột — Khổ {{ $sheet['width_mm'] }}x{{ $sheet['height_mm'] }}mm — Tổng {{ count($sheet['stickers']) }} tem
        </div>
        <button type="button" onclick="window.print()">In ngay (Ctrl+P)</button>
    </div>

    <div class="bc-sheet-wrap">
        <div class="barcode-grid barcode-grid--cols-{{ $sheet['columns'] }}" data-columns="{{ $sheet['columns'] }}" data-paper-size="{{ $sheet['paper_size'] }}">
            @foreach($sheet['stickers'] as $sticker)
                <div class="barcode-sticker barcode-sticker--{{ $sheet['paper_size'] }}">
                    <div class="barcode-sticker__title">{{ $sticker['title'] }}</div>
                    <div class="barcode-sticker__svg">{!! $sticker['svg'] !!}</div>
                    <div class="barcode-sticker__code">{{ $sticker['code'] }}</div>
                    <div class="barcode-sticker__price">{{ $sticker['price_formatted'] }}</div>
                </div>
            @endforeach
        </div>
    </div>

    @if(!empty($autoPrint))
    <script>
        window.addEventListener('load', function () {
            setTimeout(function () {
                window.print();
            }, 200);
        });
    </script>
    @endif
</body>
</html>
