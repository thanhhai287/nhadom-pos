<?php

namespace App\Http\Livewire;

use Gloudemans\Shoppingcart\Facades\Cart;
use Livewire\Component;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\ProductVariant;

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
    public $selected_variant_id = [];
    public $check_quantity = [];
    public $discount_type = [];
    public $item_discount = [];
    public $data;

    /**
     * Cart instances a page may mount, and the permissions that allow it. Purchase carts price lines at
     * purchase cost, so they are only available to users who may create/edit purchases (returns).
     *
     * @var array<string, array<int, string>>
     */
    private const ALLOWED_INSTANCES = [
        'sale' => ['create_sales', 'edit_sales', 'create_quotation_sales'],
        'quotation' => ['create_quotations', 'edit_quotations', 'create_quotation_sales'],
        'purchase' => ['create_purchases', 'edit_purchases'],
        'purchase_return' => ['create_purchase_returns', 'edit_purchase_returns'],
    ];

    public function mount($cartInstance, $data = null)
    {
        $this->cart_instance = $this->assertAllowedInstance((string) $cartInstance);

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
                $opts = $cart_item->options->all();
                $this->check_quantity[$rowKey] = (int) ($opts['stock'] ?? 0);
                $this->quantity[$rowKey] = (int) $cart_item->qty;
                $this->unit_price_input[$rowKey] = (int) round((float) $cart_item->price);
                $this->selected_unit_id[$rowKey] = $opts['product_unit_id'] ?? null;
                $this->selected_variant_id[$rowKey] = $opts['variant_id'] ?? null;
                $this->discount_type[$rowKey] = $opts['product_discount_type'] ?? 'fixed';
                if (($opts['product_discount_type'] ?? 'fixed') == 'fixed') {
                    $this->item_discount[$rowKey] = $opts['product_discount'] ?? 0;
                } elseif (($opts['product_discount_type'] ?? '') == 'percentage' && $cart_item->price > 0) {
                    $this->item_discount[$rowKey] = round(100 * (($opts['product_discount'] ?? 0) / $cart_item->price));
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
            $this->selected_variant_id = [];
            $this->discount_type = [];
            $this->item_discount = [];
        }
    }

    /**
     * Livewire 2 public properties can be changed by the browser (wire:model / $set). The cart instance
     * decides which session cart and which price source (sale price vs purchase cost) is used, so it is
     * immutable after mount and re-validated on every request.
     */
    public function updating($name, $value)
    {
        if ($name === 'cart_instance' || str_starts_with((string) $name, 'cart_instance.')) {
            abort(403, 'Không được thay đổi loại giỏ hàng.');
        }
    }

    public function hydrate()
    {
        $this->assertAllowedInstance((string) $this->cart_instance);
    }

    private function assertAllowedInstance(string $instance): string
    {
        abort_unless(array_key_exists($instance, self::ALLOWED_INSTANCES), 403, 'Loại giỏ hàng không hợp lệ.');
        abort_unless(\Illuminate\Support\Facades\Gate::any(self::ALLOWED_INSTANCES[$instance]), 403);

        return $instance;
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

        $variantsByProduct = empty($productIds)
            ? collect()
            : ProductVariant::query()
                ->whereIn('product_id', $productIds)
                ->where('is_active', true)
                ->orderBy('id')
                ->get()
                ->groupBy('product_id');

        foreach ($cart_items as $item) {
            $itemOpts = $item->options->all();
            if (!isset($this->quantity[$item->rowId])) {
                $this->quantity[$item->rowId] = (int) $item->qty;
            }
            if (!isset($this->unit_price_input[$item->rowId])) {
                $this->unit_price_input[$item->rowId] = (int) round((float) $item->price);
            }
            if (!array_key_exists($item->rowId, $this->selected_unit_id)) {
                $this->selected_unit_id[$item->rowId] = $itemOpts['product_unit_id'] ?? null;
            }
            if (!array_key_exists($item->rowId, $this->selected_variant_id)) {
                $this->selected_variant_id[$item->rowId] = $itemOpts['variant_id'] ?? null;
            }
        }

        return view('livewire.product-cart', [
            'cart_items' => $cart_items,
            'units_by_product' => $unitsByProduct,
            'variants_by_product' => $variantsByProduct,
        ]);
    }

    public function productSelected($productPayload)
    {
        $productId = (int) ($productPayload['id'] ?? 0);
        $productModel = Product::with(['units', 'activeVariants'])->find($productId);
        if (!$productModel) {
            return;
        }

        $cart = Cart::instance($this->cart_instance);
        $isPurchaseFlow = in_array($this->cart_instance, ['purchase', 'purchase_return'], true);

        /** @var ProductUnit|null $defaultUnit */
        $defaultUnit = $isPurchaseFlow
            ? ($productModel->units->firstWhere('is_default_purchase', true) ?? $productModel->units->firstWhere('ratio', 1))
            : ($productModel->units->firstWhere('is_default_sale', true) ?? $productModel->units->firstWhere('ratio', 1));

        $requestedVariantId = !empty($productPayload['variant_id']) ? (int) $productPayload['variant_id'] : null;
        /** @var ProductVariant|null $defaultVariant */
        $defaultVariant = $requestedVariantId
            ? $productModel->activeVariants->firstWhere('id', $requestedVariantId)
            : $productModel->activeVariants->first();

        $unitId = $defaultUnit?->id;
        $unitRatio = $defaultUnit ? max(1, (int) $defaultUnit->ratio) : 1;
        $unitName = $defaultUnit ? (string) $defaultUnit->unit_name : ((string) ($productModel->product_unit ?: 'Cái'));

        $variantId = $defaultVariant?->id;
        $variantLabel = $defaultVariant?->variant_label;
        $itemCode = $defaultVariant ? $defaultVariant->sku : $productModel->product_code;
        $availableStock = $defaultVariant ? (int) $defaultVariant->quantity : (int) $productModel->product_quantity;

        $exists = $cart->search(function ($cartItem) use ($productModel, $unitId, $variantId) {
            $opts = $cartItem->options->all();
            return (int) $cartItem->id === (int) $productModel->id
                && (int) ($opts['product_unit_id'] ?? 0) === (int) ($unitId ?? 0)
                && (int) ($opts['variant_id'] ?? 0) === (int) ($variantId ?? 0);
        });

        if ($exists->isNotEmpty()) {
            $existingItem = $exists->first();
            $this->increment($existingItem->rowId, $productModel->id);
            return;
        }

        $calc = $this->calculateForUnit($productModel, $defaultUnit, $defaultVariant);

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
                'code'                  => $itemCode,
                'stock'                 => $availableStock,
                'unit'                  => $unitName,
                'product_unit_id'       => $unitId,
                'unit_name'             => $unitName,
                'unit_ratio'            => $unitRatio,
                'variant_id'            => $variantId,
                'variant_label'         => $variantLabel,
                'product_tax'           => $calc['product_tax'],
                'unit_price'            => $calc['unit_price'],
            ],
        ]);

        $rowKey = $added->rowId;
        $this->check_quantity[$rowKey] = $availableStock;
        $this->quantity[$rowKey] = 1;
        $this->unit_price_input[$rowKey] = (int) round($calc['price']);
        $this->selected_unit_id[$rowKey] = $unitId;
        $this->selected_variant_id[$rowKey] = $variantId;
        $this->discount_type[$rowKey] = 'fixed';
        $this->item_discount[$rowKey] = 0;
    }

    public function changeVariant($row_id, $variant_id)
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $productModel = Product::with(['units', 'activeVariants'])->find((int) $cart_item->id);
        if (!$productModel) {
            return;
        }

        /** @var ProductVariant|null $targetVariant */
        $targetVariant = $productModel->activeVariants->firstWhere('id', (int) $variant_id);
        if (!$targetVariant) {
            return;
        }

        $itemOpts = $cart_item->options->all();
        /** @var ProductUnit|null $currentUnit */
        $currentUnit = !empty($itemOpts['product_unit_id'])
            ? $productModel->units->firstWhere('id', (int) $itemOpts['product_unit_id'])
            : $productModel->units->firstWhere('ratio', 1);

        $calc = $this->calculateForUnit($productModel, $currentUnit, $targetVariant);

        $updated = $cart->update($row_id, [
            'price' => $calc['price'],
            'options' => $this->mergeCartOptions($cart_item, [
                'code' => $targetVariant->sku,
                'stock' => (int) $targetVariant->quantity,
                'variant_id' => $targetVariant->id,
                'variant_label' => $targetVariant->variant_label,
                'unit_price' => $calc['unit_price'],
                'product_tax' => $calc['product_tax'],
                'sub_total' => $calc['price'] * $cart_item->qty,
            ]),
        ]);

        $newRowKey = $updated ? $updated->rowId : $row_id;
        $this->selected_variant_id[$newRowKey] = $targetVariant->id;
        $this->unit_price_input[$newRowKey] = (int) round($calc['price']);
        $this->check_quantity[$newRowKey] = (int) $targetVariant->quantity;
        $this->quantity[$newRowKey] = (int) ($updated ? $updated->qty : $cart_item->qty);
    }

    public function changeUnit($row_id, $unit_id)
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $productModel = Product::with(['units', 'activeVariants'])->find((int) $cart_item->id);
        if (!$productModel) {
            return;
        }

        /** @var ProductUnit|null $targetUnit */
        $targetUnit = $productModel->units->firstWhere('id', (int) $unit_id)
            ?? $productModel->units->firstWhere('ratio', 1);

        $itemOpts = $cart_item->options->all();
        /** @var ProductVariant|null $currentVariant */
        $currentVariant = !empty($itemOpts['variant_id'])
            ? $productModel->activeVariants->firstWhere('id', (int) $itemOpts['variant_id'])
            : null;

        $unitId = $targetUnit?->id;
        $unitRatio = $targetUnit ? max(1, (int) $targetUnit->ratio) : 1;
        $unitName = $targetUnit ? (string) $targetUnit->unit_name : ((string) ($productModel->product_unit ?: 'Cái'));

        $calc = $this->calculateForUnit($productModel, $targetUnit, $currentVariant);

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

        $itemOpts = $cart_item->options->all();
        $desiredQty = max(1, (int) ($this->quantity[$row_id] ?? $this->quantity[$product_id] ?? $cart_item->qty));
        $unitRatio = max(1, (int) ($itemOpts['unit_ratio'] ?? 1));
        $availableStock = (int) ($this->check_quantity[$row_id] ?? $itemOpts['stock'] ?? 0);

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

    private function calculateForUnit(Product $product, ?ProductUnit $unit, ?ProductVariant $variant = null): array
    {
        $ratio = $unit ? max(1, (int) $unit->ratio) : 1;
        $isPurchaseFlow = in_array($this->cart_instance, ['purchase', 'purchase_return'], true);

        if ($isPurchaseFlow) {
            $unitCost = $variant !== null && (float) $variant->cost > 0
                ? (int) round($variant->cost)
                : (int) round($product->product_cost);
            $baseAmount = $unitCost * $ratio;
        } else {
            if ($variant !== null) {
                $baseAmount = ((int) round($variant->price)) * $ratio;
            } else {
                $baseAmount = $unit ? (int) round($unit->price) : (int) round($product->product_price);
            }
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
        $raw = $cartItem->options->all();
        $existing = [
            'sub_total'             => $raw['sub_total'] ?? ($cartItem->price * $cartItem->qty),
            'code'                  => $raw['code'] ?? '',
            'stock'                 => $raw['stock'] ?? 0,
            'unit'                  => $raw['unit'] ?? '',
            'product_unit_id'       => $raw['product_unit_id'] ?? null,
            'unit_name'             => $raw['unit_name'] ?? ($raw['unit'] ?? ''),
            'unit_ratio'            => $raw['unit_ratio'] ?? 1,
            'variant_id'            => $raw['variant_id'] ?? null,
            'variant_label'         => $raw['variant_label'] ?? null,
            'product_tax'           => $raw['product_tax'] ?? 0,
            'unit_price'            => $raw['unit_price'] ?? $cartItem->price,
            'product_discount'      => $raw['product_discount'] ?? 0,
            'product_discount_type' => $raw['product_discount_type'] ?? 'fixed',
        ];

        return array_merge($existing, $overrides);
    }
}
