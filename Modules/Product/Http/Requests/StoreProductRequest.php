<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;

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
            'product_cost' => ['required', 'numeric', 'min:0'],
            'product_price' => ['required', 'numeric', 'min:0'],
            'product_stock_alert' => ['nullable', 'integer', 'min:0'],
            'product_order_tax' => ['nullable', 'integer', 'min:0', 'max:100'],
            'product_tax_type' => ['nullable', 'integer'],
            'product_note' => ['nullable', 'string', 'max:1000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'units' => ['nullable', 'array', 'max:30'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.is_base' => ['nullable', 'boolean'],
            'units.*.unit_name' => ['required', 'string', 'max:100'],
            'units.*.ratio' => ['required', 'integer', 'min:1'],
            'units.*.price' => ['required', 'numeric', 'min:0'],
            'units.*.barcode' => ['nullable', 'string', 'max:255'],
            'units.*.is_default_sale' => ['nullable', 'boolean'],
            'units.*.is_default_purchase' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            self::validateProductUnits($validator, $this->all(), null);
        });
    }

    public static function validateProductUnits($validator, array $input, ?int $ignoreProductId = null): void
    {
        $baseBarcode = isset($input['product_barcode']) && trim((string) $input['product_barcode']) !== ''
            ? trim((string) $input['product_barcode'])
            : null;

        if ($baseBarcode !== null) {
            $conflictBaseInUnits = ProductUnit::query()
                ->when($ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
                ->where('barcode', $baseBarcode)
                ->exists();

            if ($conflictBaseInUnits) {
                $validator->errors()->add('product_barcode', sprintf('Mã vạch "%s" đã được sử dụng cho đơn vị sản phẩm khác.', $baseBarcode));
            }
        }

        $units = $input['units'] ?? null;
        if (!is_array($units) || empty($units)) {
            return;
        }

        $seenBarcodes = [];
        if ($baseBarcode !== null) {
            $seenBarcodes[mb_strtolower($baseBarcode, 'UTF-8')] = 'base';
        }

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

            $seenBarcodes[$lower] = $index;

            $existsInUnits = ProductUnit::query()
                ->when($ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
                ->where('barcode', $rawBarcode)
                ->exists();

            $existsInProducts = Product::without(['media'])
                ->when($ignoreProductId !== null, fn ($q) => $q->where('id', '!=', $ignoreProductId))
                ->where('product_barcode', $rawBarcode)
                ->exists();

            if ($existsInUnits || $existsInProducts) {
                $validator->errors()->add(
                    "units.{$index}.barcode",
                    sprintf('Mã vạch đơn vị "%s" đã tồn tại trên hệ thống.', $rawBarcode)
                );
            }
        }
    }

    public function authorize()
    {
        return Gate::allows('create_products');
    }
}
