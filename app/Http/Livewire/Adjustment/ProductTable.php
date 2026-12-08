<?php

namespace App\Http\Livewire\Adjustment;

use Livewire\Component;

class ProductTable extends Component
{

    protected $listeners = ['productSelected'];

    public $products;
    public $hasAdjustments;

    public function mount($adjustedProducts = null) {
        $this->products = [];

        if ($adjustedProducts) {
            $this->hasAdjustments = true;
            // Public Livewire props are sent to the browser: keep only what the table needs (no cost/price).
            $this->products = array_values(array_map(function ($adjustment) {
                $adjustment = (array) $adjustment;

                return [
                    'id' => $adjustment['id'] ?? null,
                    'product_id' => $adjustment['product_id'] ?? null,
                    'quantity' => $adjustment['quantity'] ?? 1,
                    'type' => $adjustment['type'] ?? 'add',
                    'product' => self::publicProductFields((array) ($adjustment['product'] ?? [])),
                ];
            }, (array) $adjustedProducts));
        } else {
            $this->hasAdjustments = false;
        }
    }

    public function render() {
        return view('livewire.adjustment.product-table');
    }

    public function productSelected($product) {
        $product = self::publicProductFields((array) $product);
        $productId = (int) ($product['id'] ?? 0);
        if ($productId <= 0) {
            return;
        }

        foreach ($this->products as $row) {
            $rowProductId = (int) ($row['product']['id'] ?? $row['id'] ?? 0);
            if ($rowProductId === $productId) {
                return session()->flash('message', 'Sản phẩm này đã có trong danh sách!');
            }
        }

        array_push($this->products, $product);
    }

    public function removeProduct($key) {
        unset($this->products[$key]);
    }

    /**
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    private static function publicProductFields(array $product): array
    {
        return [
            'id' => isset($product['id']) ? (int) $product['id'] : null,
            'product_name' => (string) ($product['product_name'] ?? ''),
            'product_code' => (string) ($product['product_code'] ?? ''),
            'product_quantity' => (int) ($product['product_quantity'] ?? 0),
            'product_unit' => (string) ($product['product_unit'] ?? ''),
        ];
    }
}
