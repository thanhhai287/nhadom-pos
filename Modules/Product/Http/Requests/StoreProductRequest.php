<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\ProductVariant;

class StoreProductRequest extends FormRequest
{
    public function rules()
    {
        return [
            'product_name' => ['required', 'string', 'max:255'],
            'product_code' => ['nullable', 'string', 'max:255', 'unique:products,product_code'],
            'product_barcode' => ['nullable', 'string', 'max:255'],
            'product_barcode_symbology' => ['nullable', 'string', 'max:255'],
            'product_unit' => ['nullable', 'string', 'max:255'],
            'product_quantity' => ['nullable', 'integer', 'min:0'],
            'product_cost' => Gate::allows('view_cost_and_profit')
                ? ['required', 'numeric', 'min:0']
                : ['nullable', 'numeric', 'min:0'],
            'product_price' => ['required', 'numeric', 'min:0'],
            'product_stock_alert' => ['nullable', 'integer', 'min:0'],
            'product_order_tax' => ['nullable', 'integer', 'min:0', 'max:100'],
            'product_tax_type' => ['nullable', 'integer'],
            'product_note' => ['nullable', 'string', 'max:1000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'tax_industry_group_id' => ['nullable', 'integer', 'exists:tax_industry_groups,id'],
            'is_online' => ['nullable', 'boolean'],
            'units' => ['nullable', 'array', 'max:30'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.is_base' => ['nullable', 'boolean'],
            'units.*.unit_name' => ['required', 'string', 'max:100'],
            'units.*.ratio' => ['required', 'integer', 'min:1'],
            'units.*.price' => ['required', 'numeric', 'min:0'],
            'units.*.barcode' => ['nullable', 'string', 'max:255'],
            'units.*.is_default_sale' => ['nullable', 'boolean'],
            'units.*.is_default_purchase' => ['nullable', 'boolean'],
            'has_variants' => ['nullable', 'boolean'],
            'auto_generate_variants' => ['nullable', 'boolean'],
            'variant_attributes' => ['nullable', 'array', 'max:10'],
            'variant_attributes.*.name' => ['nullable', 'string', 'max:100'],
            'variant_attributes.*.values' => ['nullable'],
            'variants' => ['nullable', 'array', 'max:200'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.sku' => ['required', 'string', 'max:255'],
            'variants.*.barcode' => ['nullable', 'string', 'max:255'],
            'variants.*.variant_label' => ['required', 'string', 'max:255'],
            'variants.*.attributes' => ['nullable'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.cost' => Gate::allows('view_cost_and_profit')
                ? ['required', 'numeric', 'min:0']
                : ['nullable', 'numeric', 'min:0'],
            'variants.*.quantity' => ['nullable', 'integer', 'min:0'],
            'variants.*.is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            self::validateProductUnitsAndVariants($validator, $this->all(), null);
        });
    }

    public static function validateProductUnitsAndVariants($validator, array $input, ?int $ignoreProductId = null): void
    {
        $hasVariantsTable = Schema::hasTable('product_variants');

        $baseBarcode = isset($input['product_barcode']) && trim((string) $input['product_barcode']) !== ''
            ? trim((string) $input['product_barcode'])
            : null;

        if ($baseBarcode !== null) {
            $conflictBaseInUnits = ProductUnit::query()
                ->when($ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
                ->where('barcode', $baseBarcode)
                ->exists();

            $conflictBaseInVariants = $hasVariantsTable && ProductVariant::query()
                ->when($ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
                ->where('barcode', $baseBarcode)
                ->exists();

            if ($conflictBaseInUnits || $conflictBaseInVariants) {
                $validator->errors()->add('product_barcode', sprintf('Mã vạch "%s" đã được sử dụng trên hệ thống.', $baseBarcode));
            }
        }

        $seenBarcodes = [];
        if ($baseBarcode !== null) {
            $seenBarcodes[mb_strtolower($baseBarcode, 'UTF-8')] = 'base';
        }

        $units = $input['units'] ?? null;
        if (is_array($units) && !empty($units)) {
            foreach ($units as $index => $row) {
                if (!is_array($row)) {
                    continue;
                }

                $isBase = !empty($row['is_base']);
                $rawBarcode = isset($row['barcode']) ? trim((string) $row['barcode']) : '';
                if ($rawBarcode === '') {
                    continue;
                }

                $lower = mb_strtolower($rawBarcode, 'UTF-8');

                if (isset($seenBarcodes[$lower])) {
                    if (!($isBase && $seenBarcodes[$lower] === 'base')) {
                        $validator->errors()->add(
                            "units.{$index}.barcode",
                            sprintf('Mã vạch đơn vị "%s" bị trùng lặp trong cùng sản phẩm.', $rawBarcode)
                        );
                        continue;
                    }
                }

                $seenBarcodes[$lower] = "unit:{$index}";

                $existsInUnits = ProductUnit::query()
                    ->when($ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
                    ->where('barcode', $rawBarcode)
                    ->exists();

                $existsInProducts = Product::without(['media'])
                    ->when($ignoreProductId !== null, fn ($q) => $q->where('id', '!=', $ignoreProductId))
                    ->where('product_barcode', $rawBarcode)
                    ->exists();

                $existsInVariants = $hasVariantsTable && ProductVariant::query()
                    ->when($ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
                    ->where('barcode', $rawBarcode)
                    ->exists();

                if ($existsInUnits || $existsInProducts || $existsInVariants) {
                    $validator->errors()->add(
                        "units.{$index}.barcode",
                        sprintf('Mã vạch đơn vị "%s" đã tồn tại trên hệ thống.', $rawBarcode)
                    );
                }
            }
        }

        if (!$hasVariantsTable) {
            return;
        }

        $variants = $input['variants'] ?? null;
        if (!is_array($variants) || empty($variants)) {
            return;
        }

        $seenSkus = [];
        foreach ($variants as $vIndex => $vRow) {
            if (!is_array($vRow)) {
                continue;
            }

            $variantId = !empty($vRow['id']) ? (int) $vRow['id'] : null;
            $rawSku = isset($vRow['sku']) ? trim((string) $vRow['sku']) : '';
            if ($rawSku !== '') {
                $lowerSku = mb_strtolower($rawSku, 'UTF-8');
                if (isset($seenSkus[$lowerSku])) {
                    $validator->errors()->add(
                        "variants.{$vIndex}.sku",
                        sprintf('Mã SKU biến thể "%s" bị trùng lặp trong danh sách biến thể.', $rawSku)
                    );
                } else {
                    $seenSkus[$lowerSku] = $vIndex;

                    $skuExists = ProductVariant::query()
                        ->when($variantId !== null, fn ($q) => $q->where('id', '!=', $variantId))
                        ->when($variantId === null && $ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
                        ->where('sku', $rawSku)
                        ->exists();

                    if ($skuExists) {
                        $validator->errors()->add(
                            "variants.{$vIndex}.sku",
                            sprintf('Mã SKU biến thể "%s" đã tồn tại trên hệ thống.', $rawSku)
                        );
                    }
                }
            }

            $vBarcode = isset($vRow['barcode']) ? trim((string) $vRow['barcode']) : '';
            if ($vBarcode !== '') {
                $lowerBarcode = mb_strtolower($vBarcode, 'UTF-8');
                if (isset($seenBarcodes[$lowerBarcode])) {
                    $validator->errors()->add(
                        "variants.{$vIndex}.barcode",
                        sprintf('Mã vạch biến thể "%s" bị trùng lặp trong cùng sản phẩm.', $vBarcode)
                    );
                    continue;
                }

                $seenBarcodes[$lowerBarcode] = "variant:{$vIndex}";

                $barcodeInVariants = ProductVariant::query()
                    ->when($variantId !== null, fn ($q) => $q->where('id', '!=', $variantId))
                    ->when($variantId === null && $ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
                    ->where('barcode', $vBarcode)
                    ->exists();

                $barcodeInUnits = ProductUnit::query()
                    ->when($ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
                    ->where('barcode', $vBarcode)
                    ->exists();

                $barcodeInProducts = Product::without(['media'])
                    ->when($ignoreProductId !== null, fn ($q) => $q->where('id', '!=', $ignoreProductId))
                    ->where('product_barcode', $vBarcode)
                    ->exists();

                if ($barcodeInVariants || $barcodeInUnits || $barcodeInProducts) {
                    $validator->errors()->add(
                        "variants.{$vIndex}.barcode",
                        sprintf('Mã vạch biến thể "%s" đã tồn tại trên hệ thống.', $vBarcode)
                    );
                }
            }
        }
    }

    public function authorize()
    {
        return Gate::allows('create_products');
    }
}
