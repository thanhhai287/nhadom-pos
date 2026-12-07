<?php

namespace App\Http\Livewire;

use Gloudemans\Shoppingcart\Facades\Cart;
use Livewire\Component;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;

class ProductCart extends Component
{
    public $listeners = ['productSelected', 'discountModalRefresh'];

    public $cart_instance;
    public $global_discount;
    public $global_tax;
    public $shipping;
    public $quantity = [];
    public $unit_price_input = [];
    public $selected_unit_id = [];
    public $check_quantity = [];
    public $discount_type = [];
    public $item_discount = [];
    public $data;

    public function mount($cartInstance, $data = null)
    {
        $this->cart_instance = $cartInstance;

        if ($data) {
            $this->data = $data;

            $this->global_discount = $data->discount_percentage;
            $this->global_tax = $data->tax_percentage;
            $this->shipping = $data->shipping_amount;

            $this->updatedGlobalTax();
            $this->updatedGlobalDiscount();

            $cart_items = Cart::instance($this->cart_instance)->content();

            foreach ($cart_items as $cart_item) {
                $rowKey = $cart_item->rowId;
                $this->check_quantity[$rowKey] = (int) ($cart_item->options->stock ?? 0);
                $this->quantity[$rowKey] = (int) $cart_item->qty;
                $this->unit_price_input[$rowKey] = (int) round((float) $cart_item->price);
                $this->selected_unit_id[$rowKey] = $cart_item->options->product_unit_id ?? null;
                $this->discount_type[$rowKey] = $cart_item->options->product_discount_type ?? 'fixed';
                if (($cart_item->options->product_discount_type ?? 'fixed') == 'fixed') {
                    $this->item_discount[$rowKey] = $cart_item->options->product_discount ?? 0;
                } elseif (($cart_item->options->product_discount_type ?? '') == 'percentage' && $cart_item->price > 0) {
                    $this->item_discount[$rowKey] = round(100 * (($cart_item->options->product_discount ?? 0) / $cart_item->price));
                }
            }
        } else {
            $this->global_discount = 0;
            $this->global_tax = 0;
            $this->shipping = 0.00;
            $this->check_quantity = [];
            $this->quantity = [];
            $this->unit_price_input = [];
            $this->selected_unit_id = [];
            $this->discount_type = [];
            $this->item_discount = [];
        }
    }

    public function render()
    {
        $cart_items = Cart::instance($this->cart_instance)->content();
        $productIds = $cart_items->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $unitsByProduct = empty($productIds)
            ? collect()
            : ProductUnit::query()
                ->whereIn('product_id', $productIds)
                ->orderBy('ratio')
                ->orderBy('id')
                ->get()
                ->groupBy('product_id');

        foreach ($cart_items as $item) {
            if (!isset($this->quantity[$item->rowId])) {
                $this->quantity[$item->rowId] = (int) $item->qty;
            }
            if (!isset($this->unit_price_input[$item->rowId])) {
                $this->unit_price_input[$item->rowId] = (int) round((float) $item->price);
            }
            if (!array_key_exists($item->rowId, $this->selected_unit_id)) {
                $this->selected_unit_id[$item->rowId] = $item->options->product_unit_id ?? null;
            }
        }

        return view('livewire.product-cart', [
            'cart_items' => $cart_items,
            'units_by_product' => $unitsByProduct,
        ]);
    }

    public function productSelected($productPayload)
    {
        $productId = (int) ($productPayload['id'] ?? 0);
        $productModel = Product::with('units')->find($productId);
        if (!$productModel) {
            return;
        }

        $cart = Cart::instance($this->cart_instance);
        $isPurchaseFlow = in_array($this->cart_instance, ['purchase', 'purchase_return'], true);

        /** @var ProductUnit|null $defaultUnit */
        $defaultUnit = $isPurchaseFlow
            ? ($productModel->units->firstWhere('is_default_purchase', true) ?? $productModel->units->firstWhere('ratio', 1))
            : ($productModel->units->firstWhere('is_default_sale', true) ?? $productModel->units->firstWhere('ratio', 1));

        $unitId = $defaultUnit?->id;
        $unitRatio = $defaultUnit ? max(1, (int) $defaultUnit->ratio) : 1;
        $unitName = $defaultUnit ? (string) $defaultUnit->unit_name : ((string) ($productModel->product_unit ?: 'Cái'));

        $exists = $cart->search(function ($cartItem) use ($productModel, $unitId) {
            return (int) $cartItem->id === (int) $productModel->id
                && (int) ($cartItem->options->product_unit_id ?? 0) === (int) ($unitId ?? 0);
        });

        if ($exists->isNotEmpty()) {
            $existingItem = $exists->first();
            $this->increment($existingItem->rowId, $productModel->id);
            return;
        }

        $calc = $this->calculateForUnit($productModel, $defaultUnit);

        $added = $cart->add([
            'id'      => $productModel->id,
            'name'    => $productModel->product_name,
            'qty'     => 1,
            'price'   => $calc['price'],
            'weight'  => 1,
            'options' => [
                'product_discount'      => 0.00,
                'product_discount_type' => 'fixed',
                'sub_total'             => $calc['sub_total'],
                'code'                  => $productModel->product_code,
                'stock'                 => (int) $productModel->product_quantity,
                'unit'                  => $unitName,
                'product_unit_id'       => $unitId,
                'unit_name'             => $unitName,
                'unit_ratio'            => $unitRatio,
                'product_tax'           => $calc['product_tax'],
                'unit_price'            => $calc['unit_price'],
            ],
        ]);

        $rowKey = $added->rowId;
        $this->check_quantity[$rowKey] = (int) $productModel->product_quantity;
        $this->quantity[$rowKey] = 1;
        $this->unit_price_input[$rowKey] = (int) round($calc['price']);
        $this->selected_unit_id[$rowKey] = $unitId;
        $this->discount_type[$rowKey] = 'fixed';
        $this->item_discount[$rowKey] = 0;
    }

    public function changeUnit($row_id, $unit_id)
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $productModel = Product::with('units')->find((int) $cart_item->id);
        if (!$productModel) {
            return;
        }

        /** @var ProductUnit|null $targetUnit */
        $targetUnit = $productModel->units->firstWhere('id', (int) $unit_id)
            ?? $productModel->units->firstWhere('ratio', 1);

        $unitId = $targetUnit?->id;
        $unitRatio = $targetUnit ? max(1, (int) $targetUnit->ratio) : 1;
        $unitName = $targetUnit ? (string) $targetUnit->unit_name : ((string) ($productModel->product_unit ?: 'Cái'));

        $calc = $this->calculateForUnit($productModel, $targetUnit);

        $updated = $cart->update($row_id, [
            'price' => $calc['price'],
            'options' => $this->mergeCartOptions($cart_item, [
                'sub_total' => $calc['price'] * $cart_item->qty,
                'unit' => $unitName,
                'product_unit_id' => $unitId,
                'unit_name' => $unitName,
                'unit_ratio' => $unitRatio,
                'product_tax' => $calc['product_tax'],
                'unit_price' => $calc['unit_price'],
            ]),
        ]);

        $newRowKey = $updated ? $updated->rowId : $row_id;
        $this->selected_unit_id[$newRowKey] = $unitId;
        $this->unit_price_input[$newRowKey] = (int) round($calc['price']);
        $this->quantity[$newRowKey] = (int) ($updated ? $updated->qty : $cart_item->qty);
    }

    public function updateUnitPrice($row_id)
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $nextPrice = max(0, (int) round((float) ($this->unit_price_input[$row_id] ?? $cart_item->price)));

        $updated = $cart->update($row_id, [
            'price' => $nextPrice,
            'options' => $this->mergeCartOptions($cart_item, [
                'unit_price' => $nextPrice,
                'sub_total' => $nextPrice * $cart_item->qty,
            ]),
        ]);

        $newRowKey = $updated ? $updated->rowId : $row_id;
        $this->unit_price_input[$newRowKey] = $nextPrice;
    }

    public function removeItem($row_id)
    {
        if (Cart::instance($this->cart_instance)->get($row_id) !== null) {
            Cart::instance($this->cart_instance)->remove($row_id);
        }
    }

    public function updatedGlobalTax()
    {
        Cart::instance($this->cart_instance)->setGlobalTax((int) $this->global_tax);
    }

    public function updatedGlobalDiscount()
    {
        Cart::instance($this->cart_instance)->setGlobalDiscount((int) $this->global_discount);
    }

    public function updateQuantity($row_id, $product_id = null)
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $desiredQty = max(1, (int) ($this->quantity[$row_id] ?? $this->quantity[$product_id] ?? $cart_item->qty));
        $unitRatio = max(1, (int) ($cart_item->options->unit_ratio ?? 1));
        $availableStock = (int) ($this->check_quantity[$row_id] ?? $cart_item->options->stock ?? 0);

        if ($this->cart_instance == 'sale' || $this->cart_instance == 'purchase_return') {
            if ($availableStock < ($desiredQty * $unitRatio)) {
                session()->flash('message', 'Số lượng yêu cầu vượt quá tồn kho hiện có.');
                return;
            }
        }

        $cart->update($row_id, $desiredQty);
        $refreshed = $cart->get($row_id);
        if ($refreshed) {
            $cart->update($row_id, [
                'options' => $this->mergeCartOptions($refreshed, [
                    'sub_total' => $refreshed->price * $refreshed->qty,
                ]),
            ]);
            $this->quantity[$row_id] = (int) $refreshed->qty;
        }
    }

    public function increment($row_id, $product_id = null)
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $nextQty = ((int) $cart_item->qty) + 1;
        $this->quantity[$row_id] = $nextQty;
        $cart->update($row_id, $nextQty);

        $refreshed = $cart->get($row_id);
        if ($refreshed) {
            $cart->update($row_id, [
                'options' => $this->mergeCartOptions($refreshed, [
                    'sub_total' => $refreshed->price * $refreshed->qty,
                ]),
            ]);
        }
    }

    public function decrement($row_id, $product_id = null)
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $nextQty = max(((int) $cart_item->qty) - 1, 1);
        $this->quantity[$row_id] = $nextQty;
        $cart->update($row_id, $nextQty);

        $refreshed = $cart->get($row_id);
        if ($refreshed) {
            $cart->update($row_id, [
                'options' => $this->mergeCartOptions($refreshed, [
                    'sub_total' => $refreshed->price * $refreshed->qty,
                ]),
            ]);
        }
    }

    public function updatedDiscountType($value, $name)
    {
        $this->item_discount[$name] = 0;
    }

    public function discountModalRefresh($product_id, $row_id)
    {
        $this->updateQuantity($row_id, $product_id);
    }

    private function calculateForUnit(Product $product, ?ProductUnit $unit): array
    {
        $ratio = $unit ? max(1, (int) $unit->ratio) : 1;
        $isPurchaseFlow = in_array($this->cart_instance, ['purchase', 'purchase_return'], true);

        if ($isPurchaseFlow) {
            $baseAmount = ((int) round($product->product_cost)) * $ratio;
        } else {
            $baseAmount = $unit ? (int) round($unit->price) : (int) round($product->product_price);
        }

        $orderTax = (float) ($product->product_order_tax ?? 0);
        $taxType = (int) ($product->product_tax_type ?? 0);

        if ($taxType === 1 && $orderTax > 0) {
            $productTax = $baseAmount * ($orderTax / 100);
            $price = $baseAmount + $productTax;
            $unitPrice = $baseAmount;
            $subTotal = $price;
        } elseif ($taxType === 2 && $orderTax > 0) {
            $productTax = $baseAmount * ($orderTax / 100);
            $price = $baseAmount;
            $unitPrice = $baseAmount - $productTax;
            $subTotal = $baseAmount;
        } else {
            $price = $baseAmount;
            $unitPrice = $baseAmount;
            $productTax = 0.00;
            $subTotal = $baseAmount;
        }

        return [
            'price' => $price,
            'unit_price' => $unitPrice,
            'product_tax' => $productTax,
            'sub_total' => $subTotal,
        ];
    }

    private function mergeCartOptions($cartItem, array $overrides): array
    {
        $existing = [
            'sub_total'             => $cartItem->options->sub_total ?? ($cartItem->price * $cartItem->qty),
            'code'                  => $cartItem->options->code ?? '',
            'stock'                 => $cartItem->options->stock ?? 0,
            'unit'                  => $cartItem->options->unit ?? '',
            'product_unit_id'       => $cartItem->options->product_unit_id ?? null,
            'unit_name'             => $cartItem->options->unit_name ?? ($cartItem->options->unit ?? ''),
            'unit_ratio'            => $cartItem->options->unit_ratio ?? 1,
            'variant_id'            => $cartItem->options->variant_id ?? null,
            'variant_label'         => $cartItem->options->variant_label ?? null,
            'product_tax'           => $cartItem->options->product_tax ?? 0,
            'unit_price'            => $cartItem->options->unit_price ?? $cartItem->price,
            'product_discount'      => $cartItem->options->product_discount ?? 0,
            'product_discount_type' => $cartItem->options->product_discount_type ?? 'fixed',
        ];

        return array_merge($existing, $overrides);
    }
}
