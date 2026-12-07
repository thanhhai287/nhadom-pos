<?php

namespace Modules\Product\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Sale\Services\PosCatalogService;

class ProductUnitService
{
    /**
     * Ensure the base unit (ratio = 1) exists and stays in sync with Product's base unit/price/barcode,
     * and optionally synchronize conversion units submitted from the Product create/edit form.
     *
     * @param array<int, array<string, mixed>>|null $submittedUnits
     */
    public function syncUnitsForProduct(Product $product, ?array $submittedUnits = null): void
    {
        if (!Schema::hasTable('product_units')) {
            return;
        }

        $baseUnitName = trim((string) ($product->product_unit ?? ''));
        if ($baseUnitName === '') {
            $baseUnitName = 'Cái';
        }

        $basePriceVnd = (int) round($product->product_price);
        $rawProductBarcode = $product->product_barcode !== null ? trim((string) $product->product_barcode) : null;
        $baseBarcode = $rawProductBarcode !== '' ? $rawProductBarcode : null;

        if ($baseBarcode !== null) {
            $takenByOther = ProductUnit::query()
                ->where('product_id', '!=', $product->id)
                ->where('barcode', $baseBarcode)
                ->exists();
            if ($takenByOther) {
                $baseBarcode = null;
            }
        }

        /** @var ProductUnit|null $existingBase */
        $existingBase = ProductUnit::query()
            ->where('product_id', $product->id)
            ->where('ratio', 1)
            ->orderBy('id')
            ->first();

        // If no conversion units array was submitted (e.g. factory or partial product update), only upsert base unit
        if ($submittedUnits === null) {
            $hasAnyDefaultSale = ProductUnit::query()
                ->where('product_id', $product->id)
                ->where('is_default_sale', true)
                ->exists();

            $hasAnyDefaultPurchase = ProductUnit::query()
                ->where('product_id', $product->id)
                ->where('is_default_purchase', true)
                ->exists();

            if ($existingBase) {
                $existingBase->update([
                    'unit_name' => $baseUnitName,
                    'price' => $basePriceVnd,
                    'barcode' => $baseBarcode,
                    'is_default_sale' => $existingBase->is_default_sale || !$hasAnyDefaultSale,
                    'is_default_purchase' => $existingBase->is_default_purchase || !$hasAnyDefaultPurchase,
                ]);
            } else {
                ProductUnit::create([
                    'product_id' => $product->id,
                    'unit_name' => $baseUnitName,
                    'ratio' => 1,
                    'price' => $basePriceVnd,
                    'barcode' => $baseBarcode,
                    'is_default_sale' => !$hasAnyDefaultSale,
                    'is_default_purchase' => !$hasAnyDefaultPurchase,
                ]);
            }

            $product->unsetRelation('units');
            PosCatalogService::clearProductsCache();
            return;
        }

        // Normalize submitted units: base unit (ratio = 1) is always anchored to product_unit/product_price/product_barcode
        $baseDefaultSale = false;
        $baseDefaultPurchase = false;
        $extraRows = [];

        foreach ($submittedUnits as $row) {
            if (!is_array($row)) {
                continue;
            }

            $unitName = trim((string) ($row['unit_name'] ?? ''));
            if ($unitName === '') {
                continue;
            }

            $ratio = max(1, (int) ($row['ratio'] ?? 1));
            $isBaseFlag = !empty($row['is_base']) || ($ratio === 1 && mb_strtolower($unitName, 'UTF-8') === mb_strtolower($baseUnitName, 'UTF-8'));

            if ($isBaseFlag && empty($extraRows) && !$baseDefaultSale && !$baseDefaultPurchase) {
                $baseDefaultSale = !empty($row['is_default_sale']);
                $baseDefaultPurchase = !empty($row['is_default_purchase']);
                continue;
            }

            $barcode = isset($row['barcode']) && trim((string) $row['barcode']) !== ''
                ? trim((string) $row['barcode'])
                : null;

            if ($barcode !== null && $baseBarcode !== null && strcasecmp($barcode, $baseBarcode) === 0) {
                $barcode = null;
            }

            $extraRows[] = [
                'id' => !empty($row['id']) ? (int) $row['id'] : null,
                'unit_name' => $unitName,
                'ratio' => $ratio,
                'price' => max(0, (int) round((float) ($row['price'] ?? 0))),
                'barcode' => $barcode,
                'is_default_sale' => !empty($row['is_default_sale']),
                'is_default_purchase' => !empty($row['is_default_purchase']),
            ];
        }

        // Enforce exactly one default sale unit and one default purchase unit
        $chosenSaleIndex = null;
        $chosenPurchaseIndex = null;
        foreach ($extraRows as $idx => $extra) {
            if ($extra['is_default_sale'] && $chosenSaleIndex === null) {
                $chosenSaleIndex = $idx;
            }
            if ($extra['is_default_purchase'] && $chosenPurchaseIndex === null) {
                $chosenPurchaseIndex = $idx;
            }
        }

        foreach ($extraRows as $idx => &$extra) {
            $extra['is_default_sale'] = ($chosenSaleIndex === $idx);
            $extra['is_default_purchase'] = ($chosenPurchaseIndex === $idx);
        }
        unset($extra);

        $finalBaseDefaultSale = ($chosenSaleIndex === null);
        $finalBaseDefaultPurchase = ($chosenPurchaseIndex === null);

        if ($existingBase) {
            $existingBase->update([
                'unit_name' => $baseUnitName,
                'ratio' => 1,
                'price' => $basePriceVnd,
                'barcode' => $baseBarcode,
                'is_default_sale' => $finalBaseDefaultSale,
                'is_default_purchase' => $finalBaseDefaultPurchase,
            ]);
            $baseUnitId = (int) $existingBase->id;
        } else {
            $createdBase = ProductUnit::create([
                'product_id' => $product->id,
                'unit_name' => $baseUnitName,
                'ratio' => 1,
                'price' => $basePriceVnd,
                'barcode' => $baseBarcode,
                'is_default_sale' => $finalBaseDefaultSale,
                'is_default_purchase' => $finalBaseDefaultPurchase,
            ]);
            $baseUnitId = (int) $createdBase->id;
        }

        $keptIds = [$baseUnitId];

        foreach ($extraRows as $extra) {
            $targetUnit = null;
            if ($extra['id'] !== null && $extra['id'] !== $baseUnitId) {
                $targetUnit = ProductUnit::query()
                    ->where('product_id', $product->id)
                    ->whereKey($extra['id'])
                    ->first();
            }

            if ($targetUnit) {
                $targetUnit->update([
                    'unit_name' => $extra['unit_name'],
                    'ratio' => $extra['ratio'],
                    'price' => $extra['price'],
                    'barcode' => $extra['barcode'],
                    'is_default_sale' => $extra['is_default_sale'],
                    'is_default_purchase' => $extra['is_default_purchase'],
                ]);
                $keptIds[] = (int) $targetUnit->id;
            } else {
                $newUnit = ProductUnit::create([
                    'product_id' => $product->id,
                    'unit_name' => $extra['unit_name'],
                    'ratio' => $extra['ratio'],
                    'price' => $extra['price'],
                    'barcode' => $extra['barcode'],
                    'is_default_sale' => $extra['is_default_sale'],
                    'is_default_purchase' => $extra['is_default_purchase'],
                ]);
                $keptIds[] = (int) $newUnit->id;
            }
        }

        ProductUnit::query()
            ->where('product_id', $product->id)
            ->whereNotIn('id', $keptIds)
            ->delete();

        $product->unsetRelation('units');
        PosCatalogService::clearProductsCache();
    }

    /**
     * Resolve unit metadata (product_unit_id, unit_name, unit_ratio) for a server-side Shoppingcart item.
     *
     * @return array{product_unit_id: int|null, unit_name: string, unit_ratio: int}
     */
    public function resolveCartUnit(int $productId, mixed $options = null): array
    {
        $product = Product::without(['media'])->find($productId);
        $fallbackName = trim((string) ($product?->product_unit ?? ''));
        if ($fallbackName === '') {
            $fallbackName = 'Cái';
        }

        $unitId = null;
        if (is_object($options) && !empty($options->product_unit_id)) {
            $unitId = (int) $options->product_unit_id;
        } elseif (is_array($options) && !empty($options['product_unit_id'])) {
            $unitId = (int) $options['product_unit_id'];
        }

        if ($unitId !== null && Schema::hasTable('product_units')) {
            $unit = ProductUnit::query()
                ->where('product_id', $productId)
                ->whereKey($unitId)
                ->first();

            if ($unit !== null) {
                return [
                    'product_unit_id' => (int) $unit->id,
                    'unit_name' => (string) $unit->unit_name,
                    'unit_ratio' => max(1, (int) $unit->ratio),
                ];
            }
        }

        $optRatio = is_object($options)
            ? ($options->unit_ratio ?? null)
            : (is_array($options) ? ($options['unit_ratio'] ?? null) : null);

        $optName = is_object($options)
            ? ($options->unit_name ?? $options->unit ?? null)
            : (is_array($options) ? ($options['unit_name'] ?? $options['unit'] ?? null) : null);

        if ($optRatio !== null && (int) $optRatio >= 1) {
            return [
                'product_unit_id' => null,
                'unit_name' => trim((string) ($optName ?: $fallbackName)) ?: $fallbackName,
                'unit_ratio' => max(1, (int) $optRatio),
            ];
        }

        if (Schema::hasTable('product_units')) {
            $baseUnit = ProductUnit::query()
                ->where('product_id', $productId)
                ->where('ratio', 1)
                ->orderBy('id')
                ->first();

            if ($baseUnit !== null) {
                return [
                    'product_unit_id' => (int) $baseUnit->id,
                    'unit_name' => (string) $baseUnit->unit_name,
                    'unit_ratio' => 1,
                ];
            }
        }

        return [
            'product_unit_id' => null,
            'unit_name' => $fallbackName,
            'unit_ratio' => 1,
        ];
    }
}
