<?php

namespace Modules\Sale\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\Setting\Entities\Setting;

class SaleService
{
    private const PAYMENT_METHODS = [
        'cash' => 'Cash',
        'bank_transfer' => 'Bank Transfer',
    ];

    /**
     * Execute a POS checkout safely inside a database transaction with row locking.
     * All monetary inputs/calculations use whole VND integers and write × 100 to DB.
     */
    public function checkout(array $data, User $user): Sale
    {
        $clientUuid = $data['client_uuid'] ?? null;

        if ($clientUuid !== null) {
            $existing = Sale::query()->where('client_uuid', $clientUuid)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($data, $user, $clientUuid) {
                if ($clientUuid !== null) {
                    $existingInTx = Sale::query()->where('client_uuid', $clientUuid)->lockForUpdate()->first();
                    if ($existingInTx !== null) {
                        return $existingInTx;
                    }
                }

                $items = $data['items'];
                $productIds = collect($items)
                    ->pluck('product_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                $products = Product::without(['media'])
                    ->whereIn('id', $productIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $missingIds = array_diff($productIds, $products->keys()->all());
                if (!empty($missingIds)) {
                    throw ValidationException::withMessages([
                        'items' => ['Một hoặc nhiều sản phẩm trong giỏ hàng không tồn tại.'],
                    ]);
                }

                $requestedQtyByProduct = [];
                foreach ($items as $item) {
                    $pid = (int) $item['product_id'];
                    $qty = (int) $item['quantity'];
                    $requestedQtyByProduct[$pid] = ($requestedQtyByProduct[$pid] ?? 0) + $qty;
                }

                $setting = Setting::without(['currency'])->first();
                $allowNegativeStock = $setting ? (bool) ($setting->allow_negative_stock ?? true) : true;

                $insufficientProducts = [];
                foreach ($requestedQtyByProduct as $pid => $requestedQty) {
                    /** @var Product $product */
                    $product = $products->get($pid);
                    if ((int) $product->product_quantity < $requestedQty) {
                        if (!$allowNegativeStock) {
                            $insufficientProducts[] = sprintf(
                                '%s (tồn %d, cần %d)',
                                $product->product_name,
                                (int) $product->product_quantity,
                                $requestedQty
                            );
                        } else {
                            Log::warning('POS checkout with negative stock allowed', [
                                'product_id' => $product->id,
                                'product_name' => $product->product_name,
                                'stock_before' => (int) $product->product_quantity,
                                'requested_quantity' => $requestedQty,
                                'user_id' => $user->id,
                            ]);
                        }
                    }
                }

                if (!empty($insufficientProducts)) {
                    throw ValidationException::withMessages([
                        'items' => ['Sản phẩm không đủ tồn kho: ' . implode(', ', $insufficientProducts) . '.'],
                    ]);
                }

                $preparedLines = [];
                $totalVnd = 0;

                foreach ($items as $item) {
                    /** @var Product $product */
                    $product = $products->get((int) $item['product_id']);
                    $quantity = (int) $item['quantity'];
                    $basePriceVnd = (int) round($product->product_price);
                    $unitPriceVnd = $product->getEffectivePrice();
                    $discountDiffVnd = max(0, $basePriceVnd - $unitPriceVnd);
                    $subTotalVnd = $unitPriceVnd * $quantity;
                    $discountType = ((int) $product->product_is_discount === 1 && (int) $product->product_discount_percentage > 0)
                        ? 'percentage'
                        : 'fixed';

                    $note = isset($item['note']) ? trim((string) $item['note']) : null;
                    if ($note === '') {
                        $note = null;
                    }

                    $preparedLines[] = [
                        'product_id' => $product->id,
                        'product_name' => $product->product_name,
                        'product_code' => (string) ($product->product_code ?? ''),
                        'quantity' => $quantity,
                        'price' => $basePriceVnd * 100,
                        'unit_price' => $unitPriceVnd * 100,
                        'sub_total' => $subTotalVnd * 100,
                        'product_discount_amount' => $discountDiffVnd * 100,
                        'product_discount_type' => $discountType,
                        'product_tax_amount' => 0,
                        'note' => $note,
                    ];

                    $totalVnd += $subTotalVnd;
                }

                $paidAmountVnd = (int) $data['paid_amount'];
                if ($paidAmountVnd < $totalVnd) {
                    throw ValidationException::withMessages([
                        'paid_amount' => [
                            sprintf(
                                'Số tiền khách trả (%s ₫) nhỏ hơn tổng tiền cần thanh toán (%s ₫).',
                                number_format($paidAmountVnd, 0, ',', '.'),
                                number_format($totalVnd, 0, ',', '.')
                            ),
                        ],
                    ]);
                }

                $customerId = !empty($data['customer_id']) ? (int) $data['customer_id'] : 1;
                $customer = Customer::findOrFail($customerId);

                $paymentMethodLabel = self::PAYMENT_METHODS[$data['payment_method']] ?? 'Cash';
                $nowFormatted = now()->format('Y-m-d H:i:s');

                $orderNote = isset($data['note']) ? trim((string) $data['note']) : null;
                if ($orderNote === '') {
                    $orderNote = null;
                }

                $sale = Sale::create([
                    'date' => $nowFormatted,
                    'client_uuid' => $clientUuid,
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->customer_name,
                    'tax_percentage' => 0,
                    'tax_amount' => 0,
                    'discount_percentage' => 0,
                    'discount_amount' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => $totalVnd * 100,
                    'paid_amount' => $paidAmountVnd * 100,
                    'due_amount' => 0,
                    'status' => 'Completed',
                    'payment_status' => 'Paid',
                    'payment_method' => $paymentMethodLabel,
                    'note' => $orderNote,
                ]);

                foreach ($preparedLines as $line) {
                    $line['sale_id'] = $sale->id;
                    SaleDetails::create($line);
                }

                foreach ($requestedQtyByProduct as $pid => $requestedQty) {
                    /** @var Product $product */
                    $product = $products->get($pid);
                    $product->update([
                        'product_quantity' => (int) $product->product_quantity - $requestedQty,
                    ]);
                }

                if ($totalVnd > 0) {
                    SalePayment::create([
                        'date' => $nowFormatted,
                        'reference' => 'INV/' . $sale->reference,
                        'amount' => $totalVnd,
                        'sale_id' => $sale->id,
                        'payment_method' => $paymentMethodLabel,
                    ]);
                }

                return $sale;
            });
        } catch (QueryException $e) {
            if ($clientUuid !== null) {
                $existing = Sale::query()->where('client_uuid', $clientUuid)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $e;
        }
    }
}
