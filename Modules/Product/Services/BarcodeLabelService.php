<?php

namespace Modules\Product\Services;

use Illuminate\Validation\ValidationException;
use Milon\Barcode\Facades\DNS1DFacade;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\ProductVariant;

class BarcodeLabelService
{
    public const PAPER_SIZES = [
        '35x22' => ['width_mm' => 35, 'height_mm' => 22, 'label' => '35x22mm (Tem chuẩn siêu thị mini)'],
        '50x30' => ['width_mm' => 50, 'height_mm' => 30, 'label' => '50x30mm (Tem lớn rõ chữ & giá)'],
    ];

    public const ALLOWED_COLUMNS = [2, 3];

    /**
     * Build printable barcode sticker payload from requested lines.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array{
     *     columns: int,
     *     paper_size: string,
     *     width_mm: int,
     *     height_mm: int,
     *     gap_mm: int,
     *     page_width_mm: int,
     *     stickers: array<int, array{title: string, code: string, price_formatted: string, price: int, svg: string}>
     * }
     */
    public function buildSheet(array $items, int $columns = 2, string $paperSize = '35x22'): array
    {
        $resolvedColumns = in_array($columns, self::ALLOWED_COLUMNS, true) ? $columns : 2;
        $resolvedSizeKey = array_key_exists($paperSize, self::PAPER_SIZES) ? $paperSize : '35x22';
        $sizeSpec = self::PAPER_SIZES[$resolvedSizeKey];

        $productIds = collect($items)
            ->pluck('product_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($productIds)) {
            throw ValidationException::withMessages([
                'items' => ['Vui lòng chọn ít nhất một sản phẩm để in tem mã vạch.'],
            ]);
        }

        $products = Product::without(['media'])
            ->with(['units', 'variants'])
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $barHeight = $resolvedSizeKey === '50x30' ? 38 : 28;
        $stickers = [];

        foreach ($items as $index => $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);
            if ($quantity <= 0) {
                continue;
            }
            $quantity = min(500, $quantity);

            /** @var Product|null $product */
            $product = $products->get($productId);
            if ($product === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => ['Sản phẩm được chọn không tồn tại.'],
                ]);
            }

            /** @var ProductVariant|null $variant */
            $variant = null;
            if (!empty($line['variant_id'])) {
                $variant = $product->variants->firstWhere('id', (int) $line['variant_id']);
                if ($variant === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.variant_id" => ['Biến thể sản phẩm không thuộc sản phẩm đã chọn.'],
                    ]);
                }
            }

            /** @var ProductUnit|null $unit */
            $unit = null;
            if (!empty($line['product_unit_id'])) {
                $unit = $product->units->firstWhere('id', (int) $line['product_unit_id']);
                if ($unit === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_unit_id" => ['Đơn vị tính không thuộc sản phẩm đã chọn.'],
                    ]);
                }
            }

            $title = (string) $product->product_name;
            if ($variant !== null) {
                $title .= ' - ' . $variant->variant_label;
            }
            if ($unit !== null && (int) $unit->ratio > 1) {
                $title .= ' (' . $unit->unit_name . ')';
            }

            if ($variant !== null) {
                $priceVnd = $variant->getEffectivePrice($product, $unit);
                $rawCode = $unit !== null && !empty($unit->barcode) && (int) $unit->ratio > 1
                    ? (string) $unit->barcode
                    : (string) ($variant->barcode ?: $variant->sku);
            } elseif ($unit !== null) {
                $priceVnd = $product->getEffectivePriceForUnit($unit);
                $rawCode = (string) ($unit->barcode ?: ($product->product_barcode ?: $product->product_code));
            } else {
                $priceVnd = $product->getEffectivePrice();
                $rawCode = (string) ($product->product_barcode ?: $product->product_code);
            }

            $code = trim($rawCode) !== '' ? trim($rawCode) : ('SP' . str_pad((string) $product->id, 5, '0', STR_PAD_LEFT));
            $svg = $this->renderBarcodeSvg($code, (string) ($product->product_barcode_symbology ?: 'C128'), $barHeight);
            $priceFormatted = format_currency($priceVnd);

            for ($i = 0; $i < $quantity; $i++) {
                $stickers[] = [
                    'title' => $title,
                    'code' => $code,
                    'price' => $priceVnd,
                    'price_formatted' => $priceFormatted,
                    'svg' => $svg,
                ];
            }
        }

        if (empty($stickers)) {
            throw ValidationException::withMessages([
                'items' => ['Số lượng tem in phải lớn hơn 0.'],
            ]);
        }

        $gapMm = 2;
        $widthMm = $sizeSpec['width_mm'];
        $heightMm = $sizeSpec['height_mm'];
        $pageWidthMm = ($resolvedColumns * $widthMm) + (($resolvedColumns - 1) * $gapMm);

        return [
            'columns' => $resolvedColumns,
            'paper_size' => $resolvedSizeKey,
            'width_mm' => $widthMm,
            'height_mm' => $heightMm,
            'gap_mm' => $gapMm,
            'page_width_mm' => $pageWidthMm,
            'stickers' => $stickers,
        ];
    }

    private function renderBarcodeSvg(string $code, string $preferredSymbology, int $barHeight): string
    {
        $symbology = strtoupper(trim($preferredSymbology));
        if ($symbology === 'EAN13' && !preg_match('/^\d{12,13}$/', $code)) {
            $symbology = 'C128';
        } elseif ($symbology === 'EAN8' && !preg_match('/^\d{7,8}$/', $code)) {
            $symbology = 'C128';
        } elseif ($symbology === 'UPCA' && !preg_match('/^\d{11,12}$/', $code)) {
            $symbology = 'C128';
        } elseif (!in_array($symbology, ['C128', 'C39', 'EAN13', 'EAN8', 'UPCA'], true)) {
            $symbology = 'C128';
        }

        try {
            $svg = DNS1DFacade::getBarcodeSVG($code, $symbology, 1.2, $barHeight, 'black', false);
        } catch (\Throwable) {
            $svg = DNS1DFacade::getBarcodeSVG($code, 'C128', 1.2, $barHeight, 'black', false);
        }

        return trim(preg_replace('/<\?xml[^>]*\?>/i', '', (string) $svg) ?? (string) $svg);
    }
}
