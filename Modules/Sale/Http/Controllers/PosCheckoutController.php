<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Http\Requests\PosCheckoutRequest;
use Modules\Sale\Services\SaleService;

class PosCheckoutController extends Controller
{
    public function __construct(
        private readonly SaleService $saleService
    ) {
    }

    public function store(PosCheckoutRequest $request): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $validated = $request->validated();
        $clientExpectedTotal = array_key_exists('client_expected_total', $validated) && $validated['client_expected_total'] !== null
            ? (int) $validated['client_expected_total']
            : null;

        try {
            $sale = $this->saleService->checkout($validated, $request->user());
        } catch (ValidationException $e) {
            $computedTotal = $this->saleService->getLastComputedTotalVnd();
            if ($clientExpectedTotal !== null && $computedTotal !== null && $computedTotal !== $clientExpectedTotal) {
                $errors = $e->errors();
                $firstMessage = collect($errors)->flatten()->first()
                    ?: 'Giá sản phẩm đã thay đổi khi đồng bộ đơn ngoại tuyến. Vui lòng kiểm tra và xác nhận lại.';

                return response()->json([
                    'message' => $firstMessage,
                    'errors' => $errors,
                    'price_changed' => true,
                    'client_expected_total' => $clientExpectedTotal,
                    'server_total' => $computedTotal,
                    'price_delta' => $computedTotal - $clientExpectedTotal,
                ], 422);
            }

            throw $e;
        }

        return $this->formatResponse($sale, $clientExpectedTotal);
    }

    /**
     * Adapter for legacy POST /store-sale payload format.
     *
     * @deprecated Use POST /app/pos/checkout (app.pos.checkout) instead.
     */
    public function storeLegacy(Request $request): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        $jsonPayload = $request->json()->all();
        $legacy = (isset($jsonPayload[0]) && is_array($jsonPayload[0]))
            ? $jsonPayload[0]
            : $request->all();

        $rawMethod = (string) ($legacy['payment_method'] ?? 'cash');
        $normalizedMethod = match ($rawMethod) {
            'Cash', 'cash' => 'cash',
            'Bank Transfer', 'bank_transfer' => 'bank_transfer',
            'Card', 'card' => 'card',
            'E-Wallet', 'ewallet' => 'ewallet',
            'Points', 'points' => 'points',
            default => $rawMethod,
        };

        $shopItems = is_array($legacy['shopItems'] ?? null) ? $legacy['shopItems'] : [];
        $mappedItems = array_map(static function ($item) {
            return [
                'product_id' => $item['product_id'] ?? $item['id'] ?? null,
                'product_unit_id' => $item['product_unit_id'] ?? null,
                'variant_id' => $item['variant_id'] ?? null,
                'quantity' => $item['quantity'] ?? null,
                'note' => $item['note'] ?? null,
                'discount' => $item['discount'] ?? null,
            ];
        }, $shopItems);

        $mapped = [
            'items' => $mappedItems,
            'customer_id' => $legacy['customer_id'] ?? null,
            'order_discount' => $legacy['order_discount'] ?? null,
            'payment_method' => $normalizedMethod,
            'paid_amount' => isset($legacy['paid_amount']) && is_numeric($legacy['paid_amount'])
                ? (int) round((float) $legacy['paid_amount'])
                : ($legacy['paid_amount'] ?? null),
            'client_uuid' => $legacy['client_uuid'] ?? (string) Str::uuid(),
        ];

        if (isset($legacy['payments']) && is_array($legacy['payments'])) {
            $mapped['payments'] = $legacy['payments'];
        }
        if (isset($legacy['promotion_ids']) && is_array($legacy['promotion_ids'])) {
            $mapped['promotion_ids'] = $legacy['promotion_ids'];
        }
        if (isset($legacy['voucher_code']) && is_string($legacy['voucher_code'])) {
            $mapped['voucher_code'] = $legacy['voucher_code'];
        }

        $formRequest = new PosCheckoutRequest();
        $validator = Validator::make(
            $mapped,
            $formRequest->rules(),
            $formRequest->messages()
        );
        $formRequest->withValidator($validator);
        $validated = $validator->validate();

        $sale = $this->saleService->checkout($validated, $request->user());

        return $this->formatResponse($sale);
    }

    private function formatResponse(Sale $sale, ?int $clientExpectedTotal = null): JsonResponse
    {
        $total = (int) round($sale->total_amount);
        $paid = (int) round($sale->paid_amount);
        $change = (int) round($sale->change_amount);
        $due = (int) round($sale->due_amount);
        $priceDelta = $clientExpectedTotal !== null ? ($total - $clientExpectedTotal) : 0;
        $priceChanged = $clientExpectedTotal !== null && $priceDelta !== 0;

        $defaultSize = strtolower((string) (settings()->receipt_paper_size ?: 'k80'));
        $customer = ($sale->customer_id && (int) $sale->customer_id !== 1)
            ? \Modules\People\Entities\Customer::find($sale->customer_id)
            : null;

        $sale->loadMissing('salePromotions');
        $appliedPromos = $sale->salePromotions->map(static fn ($sp): array => [
            'id' => $sp->promotion_id,
            'voucher_id' => $sp->voucher_id,
            'name' => $sp->name,
            'type' => $sp->type,
            'discount_amount' => (int) round($sp->discount_amount),
        ])->values()->all();

        $voucherPromo = $sale->salePromotions->firstWhere('type', 'voucher');
        $issuedEInvoice = \Illuminate\Support\Facades\Schema::hasTable('e_invoices')
            ? $sale->issuedEInvoice()->first()
            : null;

        return response()->json([
            'sale_id' => $sale->id,
            'reference' => $sale->reference,
            'payment_ref' => $sale->payment_ref,
            'total' => $total,
            'paid' => $paid,
            'change' => $change,
            'due' => $due,
            'price_changed' => $priceChanged,
            'client_expected_total' => $clientExpectedTotal,
            'price_delta' => $priceDelta,
            'discount_amount' => (int) round($sale->discount_amount),
            'voucher_code' => $voucherPromo ? ($voucherPromo->meta['code'] ?? null) : null,
            'voucher_discount_amount' => $voucherPromo ? (int) round($voucherPromo->discount_amount) : 0,
            'promotions' => $appliedPromos,
            'points_earned' => (int) ($sale->points_earned ?? 0),
            'points_redeemed' => (int) ($sale->points_redeemed ?? 0),
            'points_redeemed_amount' => (int) round($sale->points_redeemed_amount ?? 0),
            'customer_points' => $customer ? (int) ($customer->points ?? 0) : 0,
            'payment_status' => $sale->payment_status,
            'buyer_tax_code' => $sale->buyer_tax_code ?? null,
            'buyer_company_name' => $sale->buyer_company_name ?? null,
            'einvoice' => $issuedEInvoice ? [
                'id' => $issuedEInvoice->id,
                'status' => $issuedEInvoice->status,
                'series' => $issuedEInvoice->series,
                'number' => $issuedEInvoice->number,
                'lookup_code' => $issuedEInvoice->lookup_code,
                'lookup_url' => $issuedEInvoice->lookup_url,
            ] : null,
            'credit_warning' => !empty($sale->creditWarnings) ? implode(' ', $sale->creditWarnings) : null,
            'credit_warnings' => $sale->creditWarnings,
            'receipt_url' => route('sales.receipt', ['sale' => $sale->id]),
            'print_url' => route('sales.receipt', ['sale' => $sale->id, 'size' => $defaultSize]),
            'pdf_url' => route('sales.pos.pdf', $sale->id),
        ], 201);
    }
}
