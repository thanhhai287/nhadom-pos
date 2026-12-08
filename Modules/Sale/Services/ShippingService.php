<?php

namespace Modules\Sale\Services;

use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Services\DebtService;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\StockService;
use Modules\Sale\Contracts\ShippingProvider;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Entities\Shipment;
use Modules\Sale\Services\Shipping\GhnShippingAdapter;
use Modules\Sale\Services\Shipping\GhtkShippingAdapter;
use Modules\Sale\Support\SensitiveDataMasker;
use Modules\Sale\Support\ShippingQuoteResult;

class ShippingService
{
    /** Final shipment states: no carrier event may move a shipment out of them. */
    public const TERMINAL_STATUSES = [
        Shipment::STATUS_DELIVERED,
        Shipment::STATUS_RETURNED,
        Shipment::STATUS_CANCELLED,
    ];

    /** Progress rank of non-terminal states; an event may not move a shipment to a lower rank. */
    private const STATUS_RANK = [
        Shipment::STATUS_PENDING => 0,
        Shipment::STATUS_READY_TO_PICK => 1,
        Shipment::STATUS_PICKING => 2,
        Shipment::STATUS_DELIVERING => 3,
        Shipment::STATUS_RETURN => 3, // delivering <-> return both happen (failed delivery, re-delivery)
    ];

    public static function isAllowedStatusTransition(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }

        if (in_array($from, self::TERMINAL_STATUSES, true)) {
            return false;
        }

        if (in_array($to, self::TERMINAL_STATUSES, true)) {
            return true;
        }

        $fromRank = self::STATUS_RANK[$from] ?? null;
        $toRank = self::STATUS_RANK[$to] ?? null;
        if ($fromRank === null || $toRank === null) {
            return true;
        }

        return $toRank >= $fromRank;
    }

    public function __construct(
        private readonly CashbookService $cashbookService,
        private readonly StockService $stockService,
        private readonly DebtService $debtService,
    ) {
    }

    public function resolveProvider(?string $providerCode): ?ShippingProvider
    {
        $normalized = strtolower(trim((string) $providerCode));

        return match ($normalized) {
            Shipment::PROVIDER_GHN => app(GhnShippingAdapter::class),
            Shipment::PROVIDER_GHTK => app(GhtkShippingAdapter::class),
            default => null,
        };
    }

    public function resolveProviderOrFail(?string $providerCode): ShippingProvider
    {
        $effectiveCode = trim((string) ($providerCode ?: config('services.shipping.default', Shipment::PROVIDER_GHN)));
        $provider = $this->resolveProvider($effectiveCode);

        if ($provider === null) {
            throw ValidationException::withMessages([
                'provider' => ['Hãng vận chuyển không được hỗ trợ (chỉ hỗ trợ GHN hoặc GHTK).'],
            ]);
        }

        return $provider;
    }

    public function verifyWebhookSignature(string $providerCode, Request $request): bool
    {
        $adapter = $this->resolveProvider($providerCode);
        if ($adapter === null || !method_exists($adapter, 'verifyWebhookSignature')) {
            return false;
        }

        return (bool) $adapter->verifyWebhookSignature($request);
    }

    /**
     * @return array<string, bool>
     */
    public function providerStatuses(): array
    {
        return [
            Shipment::PROVIDER_GHN => app(GhnShippingAdapter::class)->isConfigured(),
            Shipment::PROVIDER_GHTK => app(GhtkShippingAdapter::class)->isConfigured(),
        ];
    }

    /**
     * Quote shipping fee for a sale via GHN or GHTK.
     *
     * @param array<string, mixed> $options
     */
    public function quoteForSale(Sale $sale, array $options = []): ShippingQuoteResult
    {
        $providerCode = strtolower(trim((string) ($options['provider'] ?? config('services.shipping.default', Shipment::PROVIDER_GHN))));
        $adapter = $this->resolveProviderOrFail($providerCode);
        $sale->loadMissing(['saleDetails', 'shippingProvince', 'shippingWard']);

        return $adapter->quote($sale, $options);
    }

    /**
     * Create a shipment order with GHN or GHTK and persist a Shipment record.
     *
     * @param array<string, mixed> $options
     */
    public function createShipmentForSale(Sale $sale, array $options = [], ?User $actor = null): Shipment
    {
        $providerCode = strtolower(trim((string) ($options['provider'] ?? config('services.shipping.default', Shipment::PROVIDER_GHN))));
        $adapter = $this->resolveProviderOrFail($providerCode);

        return DB::transaction(function () use ($sale, $options, $providerCode, $adapter, $actor): Shipment {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()
                ->with(['saleDetails', 'shippingProvince', 'shippingWard'])
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSale->status === Sale::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'sale' => ['Không thể tạo vận đơn cho đơn hàng đã bị hủy.'],
                ]);
            }

            $existingActive = Shipment::query()
                ->where('sale_id', $lockedSale->id)
                ->whereNotIn('status', [Shipment::STATUS_CANCELLED, Shipment::STATUS_RETURNED])
                ->whereNotNull('tracking_code')
                ->lockForUpdate()
                ->first();

            if ($existingActive !== null) {
                throw ValidationException::withMessages([
                    'shipment' => [
                        sprintf(
                            'Đơn hàng %s đã có vận đơn đang hoạt động (%s). Vui lòng hủy vận đơn cũ trước khi tạo mới.',
                            $lockedSale->reference,
                            $existingActive->tracking_code
                        ),
                    ],
                ]);
            }

            $receiver = $this->resolveReceiverDetails($lockedSale, $options);

            $weightGrams = max(1, (int) ($options['weight_grams'] ?? 500));
            $feePayer = strtolower(trim((string) ($options['fee_payer'] ?? Shipment::FEE_PAYER_SHOP)));
            if (!in_array($feePayer, [Shipment::FEE_PAYER_SHOP, Shipment::FEE_PAYER_BUYER], true)) {
                $feePayer = Shipment::FEE_PAYER_SHOP;
            }

            $saleDueVnd = max(0, (int) round(((int) $lockedSale->getRawOriginal('due_amount')) / 100));
            $codAmountVnd = array_key_exists('cod_amount', $options) && $options['cod_amount'] !== null && $options['cod_amount'] !== ''
                ? max(0, (int) round((float) $options['cod_amount']))
                : $saleDueVnd;

            if ($codAmountVnd > $saleDueVnd) {
                throw ValidationException::withMessages([
                    'cod_amount' => [
                        sprintf(
                            'Tiền thu hộ COD (%s) không được lớn hơn số tiền khách còn phải trả của đơn %s (%s).',
                            format_currency($codAmountVnd),
                            $lockedSale->reference,
                            format_currency($saleDueVnd)
                        ),
                    ],
                ]);
            }

            $note = isset($options['note']) && trim((string) $options['note']) !== ''
                ? trim((string) $options['note'])
                : ($lockedSale->note ? trim((string) $lockedSale->note) : null);

            $normalizedOptions = array_merge($options, [
                'receiver_name' => $receiver['name'],
                'receiver_phone' => $receiver['phone'],
                'receiver_address' => $receiver['address'],
                'weight_grams' => $weightGrams,
                'fee_payer' => $feePayer,
                'cod_amount' => $codAmountVnd,
                'note' => $note ?? '',
            ]);

            $result = $adapter->createShipment($lockedSale, $normalizedOptions);

            if (!$result->success) {
                throw ValidationException::withMessages([
                    'shipping' => [$result->errorMessage ?: 'Không thể tạo vận đơn với hãng vận chuyển.'],
                ]);
            }

            $shippingFeeVnd = $result->shippingFeeVnd !== null
                ? max(0, $result->shippingFeeVnd)
                : max(0, (int) round((float) ($options['shipping_fee'] ?? 0)));

            return Shipment::create([
                'sale_id' => $lockedSale->id,
                'provider' => $providerCode,
                'tracking_code' => $result->trackingCode,
                'status' => $result->status,
                'shipping_fee' => $shippingFeeVnd * 100,
                'cod_amount' => $codAmountVnd * 100,
                'fee_payer' => $feePayer,
                'weight_grams' => $weightGrams,
                'receiver_name' => $receiver['name'],
                'receiver_phone' => $receiver['phone'],
                'receiver_address' => $receiver['address'],
                'note' => $note,
                'request_payload' => (array) SensitiveDataMasker::mask($result->requestPayload),
                'response_payload' => (array) SensitiveDataMasker::mask($result->responsePayload),
                'status_history' => [
                    [
                        'status' => $result->status,
                        'source' => 'create',
                        'at' => now()->format('Y-m-d H:i:s'),
                        'user_id' => $actor?->id,
                    ],
                ],
                'error_message' => null,
                'delivered_at' => $result->status === Shipment::STATUS_DELIVERED ? now() : null,
            ]);
        });
    }

    /**
     * Poll latest shipment status from GHN / GHTK.
     */
    public function syncStatus(Shipment $shipment, ?User $actor = null): Shipment
    {
        $adapter = $this->resolveProviderOrFail($shipment->provider);
        $result = $adapter->track($shipment);

        if (!$result->success) {
            $shipment->update([
                'error_message' => $result->errorMessage,
                'request_payload' => (array) SensitiveDataMasker::mask($result->requestPayload),
                'response_payload' => (array) SensitiveDataMasker::mask($result->responsePayload),
            ]);

            throw ValidationException::withMessages([
                'shipping' => [$result->errorMessage ?: 'Đồng bộ trạng thái vận đơn thất bại.'],
            ]);
        }

        return DB::transaction(function () use ($shipment, $result, $actor): Shipment {
            /** @var Shipment $locked */
            $locked = Shipment::query()
                ->whereKey($shipment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $history = is_array($locked->status_history) ? $locked->status_history : [];
            // Polling reflects the carrier's current state, but a terminal local state is final.
            $nextStatus = in_array((string) $locked->status, self::TERMINAL_STATUSES, true)
                ? (string) $locked->status
                : $result->status;
            if ($locked->status !== $nextStatus) {
                $history[] = [
                    'status' => $nextStatus,
                    'source' => 'sync',
                    'at' => now()->format('Y-m-d H:i:s'),
                    'user_id' => $actor?->id,
                ];
            }

            if ($result->shippingFeeVnd !== null && $result->shippingFeeVnd >= 0 && $locked->cod_reconciled_at === null) {
                $locked->shipping_fee = $result->shippingFeeVnd * 100;
            }

            if ($nextStatus === Shipment::STATUS_DELIVERED && $locked->delivered_at === null) {
                $locked->delivered_at = now();
            }

            $locked->status = $nextStatus;
            $locked->error_message = null;
            $locked->request_payload = (array) SensitiveDataMasker::mask($result->requestPayload);
            $locked->response_payload = (array) SensitiveDataMasker::mask($result->responsePayload);
            $locked->status_history = $history;
            $locked->save();

            return $locked->fresh(['sale', 'cashVoucher', 'feeVoucher']);
        });
    }

    /**
     * Cancel an active shipment with GHN / GHTK.
     */
    public function cancelShipment(Shipment $shipment, ?string $reason = null, ?User $actor = null): Shipment
    {
        if ($shipment->cod_reconciled_at !== null) {
            throw ValidationException::withMessages([
                'shipment' => ['Không thể hủy vận đơn đã đối soát thu hộ COD.'],
            ]);
        }

        if ($shipment->status === Shipment::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'shipment' => ['Vận đơn này đã được hủy trước đó.'],
            ]);
        }

        if ($shipment->status === Shipment::STATUS_DELIVERED) {
            throw ValidationException::withMessages([
                'shipment' => ['Không thể hủy vận đơn đã giao hàng thành công.'],
            ]);
        }

        $cleanReason = $reason !== null ? trim($reason) : '';
        $adapter = $this->resolveProviderOrFail($shipment->provider);
        $result = $adapter->cancel($shipment, $cleanReason);

        if (!$result->success) {
            $shipment->update([
                'error_message' => $result->errorMessage,
                'request_payload' => (array) SensitiveDataMasker::mask($result->requestPayload),
                'response_payload' => (array) SensitiveDataMasker::mask($result->responsePayload),
            ]);

            throw ValidationException::withMessages([
                'shipping' => [$result->errorMessage ?: 'Hủy vận đơn thất bại.'],
            ]);
        }

        return DB::transaction(function () use ($shipment, $result, $cleanReason, $actor): Shipment {
            /** @var Shipment $locked */
            $locked = Shipment::query()
                ->whereKey($shipment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $history = is_array($locked->status_history) ? $locked->status_history : [];
            $history[] = [
                'status' => Shipment::STATUS_CANCELLED,
                'source' => 'cancel',
                'reason' => $cleanReason !== '' ? $cleanReason : null,
                'at' => now()->format('Y-m-d H:i:s'),
                'user_id' => $actor?->id,
            ];

            $updatedNote = $locked->note;
            if ($cleanReason !== '') {
                $reasonText = 'Lý do hủy vận đơn: ' . $cleanReason;
                $updatedNote = $updatedNote ? ($updatedNote . ' | ' . $reasonText) : $reasonText;
            }

            $locked->status = Shipment::STATUS_CANCELLED;
            $locked->note = $updatedNote;
            $locked->error_message = null;
            $locked->request_payload = (array) SensitiveDataMasker::mask($result->requestPayload);
            $locked->response_payload = (array) SensitiveDataMasker::mask($result->responsePayload);
            $locked->status_history = $history;
            $locked->save();

            return $locked->fresh(['sale', 'cashVoucher', 'feeVoucher']);
        });
    }

    /**
     * Process an authenticated incoming carrier webhook idempotently.
     *
     * @return array{matched: bool, duplicate: bool, ignored?: bool, shipment: ?Shipment}
     */
    public function processWebhook(string $providerCode, Request $request): array
    {
        $adapter = $this->resolveProviderOrFail($providerCode);
        $incoming = $adapter->parseWebhook($request);

        return DB::transaction(function () use ($providerCode, $incoming): array {
            $normalizedProvider = strtolower(trim($providerCode));

            // Tracking codes are only unique per carrier: never let one carrier's webhook touch another's shipment.
            /** @var Shipment|null $shipment */
            $shipment = Shipment::query()
                ->where('provider', $normalizedProvider)
                ->where('tracking_code', $incoming->trackingCode)
                ->lockForUpdate()
                ->first();

            if ($shipment === null) {
                return [
                    'matched' => false,
                    'duplicate' => false,
                    'shipment' => null,
                ];
            }

            if ($incoming->status === '' || !array_key_exists($incoming->status, Shipment::STATUS_LABELS)) {
                Log::info('Shipping webhook: bỏ qua trạng thái không xác định', [
                    'provider' => $normalizedProvider,
                    'tracking_code' => $incoming->trackingCode,
                    'raw_status' => $incoming->providerStatus,
                ]);

                return [
                    'matched' => true,
                    'duplicate' => false,
                    'ignored' => true,
                    'shipment' => $shipment,
                ];
            }

            $rawStatusLabel = (string) ($incoming->providerStatus ?? $incoming->status);
            $fingerprint = sha1(implode('|', [
                $incoming->provider,
                $incoming->trackingCode,
                $incoming->status,
                $rawStatusLabel,
                $incoming->occurredAt?->toIso8601String() ?? '',
            ]));

            $history = is_array($shipment->status_history) ? $shipment->status_history : [];
            foreach ($history as $entry) {
                if (is_array($entry) && ($entry['fingerprint'] ?? null) === $fingerprint) {
                    return [
                        'matched' => true,
                        'duplicate' => true,
                        'shipment' => $shipment,
                    ];
                }
            }

            if ((string) $shipment->status === $incoming->status) {
                return [
                    'matched' => true,
                    'duplicate' => true,
                    'shipment' => $shipment,
                ];
            }

            // Never regress an already COD-reconciled delivered shipment
            if ($shipment->cod_reconciled_at !== null && $incoming->status !== Shipment::STATUS_DELIVERED) {
                return [
                    'matched' => true,
                    'duplicate' => true,
                    'shipment' => $shipment,
                ];
            }

            // State machine: terminal states are final and out-of-order (older) events must not move the
            // shipment backwards (e.g. a late "picking" event after "delivering"/"delivered").
            if (!self::isAllowedStatusTransition((string) $shipment->status, $incoming->status)) {
                Log::info('Shipping webhook: bỏ qua chuyển trạng thái không hợp lệ', [
                    'provider' => $normalizedProvider,
                    'tracking_code' => $incoming->trackingCode,
                    'from' => $shipment->status,
                    'to' => $incoming->status,
                ]);

                return [
                    'matched' => true,
                    'duplicate' => false,
                    'ignored' => true,
                    'shipment' => $shipment,
                ];
            }

            $eventTime = $incoming->occurredAt ?? now();
            $shipment->status = $incoming->status;

            if ($incoming->shippingFeeVnd !== null && $incoming->shippingFeeVnd >= 0 && $shipment->cod_reconciled_at === null) {
                $shipment->shipping_fee = $incoming->shippingFeeVnd * 100;
            }

            if ($incoming->status === Shipment::STATUS_DELIVERED && $shipment->delivered_at === null) {
                $shipment->delivered_at = $eventTime;
            }

            $history[] = [
                'fingerprint' => $fingerprint,
                'status' => $incoming->status,
                'raw_status' => $rawStatusLabel,
                'source' => 'webhook',
                'at' => $eventTime->format('Y-m-d H:i:s'),
            ];

            $shipment->status_history = $history;
            $shipment->response_payload = (array) SensitiveDataMasker::mask($incoming->rawPayload);
            $shipment->error_message = null;
            $shipment->save();

            return [
                'matched' => true,
                'duplicate' => false,
                'shipment' => $shipment->fresh(),
            ];
        });
    }

    /**
     * Reconcile COD for a delivered shipment:
     * - Strictly requires `status === 'delivered'` and `cod_reconciled_at === null` (throws 422 on duplicate!).
     * - Creates `SalePayment` -> triggers 1 `PT-` receipt voucher in `CashbookService` and stores `cash_voucher_id`.
     * - Marks `Sale` as `Completed` / `Paid` (`due_amount = 0`).
     * - Optionally records a `PC-` shipping fee operating expense voucher (`affects_pnl = true`) when `record_shipping_fee` is true.
     *
     * @param array<string, mixed> $options
     * @return array{shipment: Shipment, sale: Sale, receipt_voucher: ?CashVoucher, fee_voucher: ?CashVoucher}
     */
    public function reconcileCod(Shipment $shipment, array $options = [], ?User $actor = null): array
    {
        $outcome = DB::transaction(function () use ($shipment, $options, $actor): array {
            /** @var Shipment $lockedShipment */
            $lockedShipment = Shipment::query()
                ->whereKey($shipment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedShipment->cod_reconciled_at !== null) {
                throw ValidationException::withMessages([
                    'shipment' => ['Vận đơn này đã được đối soát thu hộ COD trước đó.'],
                ]);
            }

            if ($lockedShipment->status !== Shipment::STATUS_DELIVERED) {
                throw ValidationException::withMessages([
                    'status' => [
                        sprintf(
                            'Chỉ có thể đối soát COD khi vận đơn ở trạng thái "Đã giao hàng" (hiện tại: %s).',
                            $lockedShipment->status_label_vi
                        ),
                    ],
                ]);
            }

            $codCents = (int) $lockedShipment->getRawOriginal('cod_amount');
            $codVnd = (int) round($codCents / 100);
            if ($codVnd <= 0) {
                throw ValidationException::withMessages([
                    'cod_amount' => ['Vận đơn này không có tiền thu hộ COD cần đối soát.'],
                ]);
            }

            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()
                ->whereKey($lockedShipment->sale_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSale->status === Sale::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'sale' => ['Không thể đối soát COD cho đơn hàng đã bị hủy.'],
                ]);
            }

            // Never record more than the customer still owes: the COD amount was fixed when the shipment was
            // created, but the sale may have been (partly) paid since (e.g. bank transfer webhook).
            $totalSaleCents = (int) $lockedSale->getRawOriginal('total_amount');
            $alreadyPaidCents = (int) SalePayment::query()
                ->where('sale_id', $lockedSale->id)
                ->lockForUpdate()
                ->sum('amount');
            $outstandingVnd = max(0, (int) round(($totalSaleCents - $alreadyPaidCents) / 100));
            $codVnd = min($codVnd, $outstandingVnd);
            // Already fully paid (e.g. bank transfer arrived after the shipment was created): nothing to
            // collect, but the shipment must still be closed out (order completed, shipping fee booked).
            $collectsMoney = $codVnd > 0;

            if ((string) ($lockedSale->channel ?? '') === Sale::CHANNEL_ONLINE && $lockedSale->stock_deducted_at === null) {
                $this->deductStockForOnlineSale($lockedSale, $actor?->id);
                $lockedSale->stock_deducted_at = now();
            }

            $rawMethod = strtolower(trim((string) ($options['payment_method'] ?? 'bank_transfer')));
            $resolvedMethod = in_array($rawMethod, ['cash'], true) ? 'Cash' : 'Bank Transfer';

            $targetAccountId = null;
            if (!empty($options['cash_account_id'])) {
                $account = CashAccount::query()->find((int) $options['cash_account_id']);
                if ($account === null) {
                    throw ValidationException::withMessages([
                        'cash_account_id' => ['Quỹ / tài khoản nhận đối soát đã chọn không tồn tại.'],
                    ]);
                }
                $targetAccountId = (int) $account->id;
                if ($account->type === CashAccount::TYPE_CASH) {
                    $resolvedMethod = 'Cash';
                } elseif ($account->type === CashAccount::TYPE_BANK) {
                    $resolvedMethod = 'Bank Transfer';
                }
            }

            $userNote = isset($options['note']) && trim((string) $options['note']) !== ''
                ? trim((string) $options['note'])
                : null;

            $paymentNote = sprintf(
                'Đối soát thu hộ COD %s vận đơn %s (đơn %s)%s',
                strtoupper((string) $lockedShipment->provider),
                (string) ($lockedShipment->tracking_code ?: ('#' . $lockedShipment->id)),
                (string) $lockedSale->reference,
                $userNote ? ' — ' . $userNote : ''
            );

            /** @var CashVoucher|null $receiptVoucher */
            $receiptVoucher = null;
            if ($collectsMoney) {
                $payment = new SalePayment([
                    'date' => now()->format('Y-m-d H:i:s'),
                    'reference' => 'COD/' . ($lockedShipment->tracking_code ?: $lockedSale->reference),
                    'amount' => $codVnd,
                    'sale_id' => $lockedSale->id,
                    'payment_method' => $resolvedMethod,
                    'note' => $paymentNote,
                ]);
                $payment->cashbookTypeCode = CashVoucherType::CODE_SALE_RECEIPT;
                if ($targetAccountId !== null) {
                    $payment->cashbookAccountId = $targetAccountId;
                }
                $payment->save();

                $receiptVoucher = CashVoucher::query()
                    ->where('reference_type', $payment->getMorphClass())
                    ->where('reference_id', $payment->id)
                    ->where('kind', CashVoucher::KIND_RECEIPT)
                    ->firstOrFail();
            }

            $paidSumCents = (int) SalePayment::query()
                ->where('sale_id', $lockedSale->id)
                ->lockForUpdate()
                ->sum('amount');

            $newDueCents = max(0, $totalSaleCents - $paidSumCents);
            if (
                (string) ($lockedSale->channel ?? '') === Sale::CHANNEL_ONLINE
                && $lockedSale->status !== Sale::STATUS_COMPLETED
            ) {
                // Online order completed now: book revenue at completion time (placement time stays in created_at).
                $lockedSale->date = now()->format('Y-m-d H:i:s');
            }
            $lockedSale->paid_amount = min($totalSaleCents, $paidSumCents);
            $lockedSale->due_amount = $newDueCents;
            $lockedSale->payment_status = $newDueCents === 0 ? 'Paid' : 'Partial';
            $lockedSale->status = Sale::STATUS_COMPLETED;
            if ($lockedSale->user_id === null && $actor !== null) {
                $lockedSale->user_id = $actor->id;
            }
            $lockedSale->save();

            if ($lockedSale->customer_id) {
                $this->debtService->syncCustomerDebt((int) $lockedSale->customer_id);
            }

            $feeVoucher = null;
            $shippingFeeVnd = (int) round(((int) $lockedShipment->getRawOriginal('shipping_fee')) / 100);
            $feePayer = strtolower((string) ($lockedShipment->fee_payer ?: Shipment::FEE_PAYER_SHOP));
            $shouldRecordFee = array_key_exists('record_shipping_fee', $options) && $options['record_shipping_fee'] !== null
                ? (bool) $options['record_shipping_fee']
                : ($feePayer === Shipment::FEE_PAYER_SHOP);

            if ($shouldRecordFee && $shippingFeeVnd > 0) {
                $feeVoucher = $this->cashbookService->record([
                    'kind' => CashVoucher::KIND_PAYMENT,
                    'type_code' => CashVoucherType::CODE_OPERATING_EXPENSE,
                    'cash_account_id' => $targetAccountId ?? $receiptVoucher?->cash_account_id,
                    'payment_method' => $resolvedMethod,
                    'amount' => $shippingFeeVnd,
                    'reference' => $lockedShipment,
                    'voucher_date' => now(),
                    'user_id' => $actor?->id ?? auth()->id(),
                    'affects_pnl' => true,
                    'note' => sprintf(
                        'Chi phí vận chuyển %s vận đơn %s (đơn %s)',
                        strtoupper((string) $lockedShipment->provider),
                        (string) ($lockedShipment->tracking_code ?: ('#' . $lockedShipment->id)),
                        (string) $lockedSale->reference
                    ),
                ]);
            }

            $history = is_array($lockedShipment->status_history) ? $lockedShipment->status_history : [];
            $history[] = [
                'status' => $lockedShipment->status,
                'source' => 'reconcile_cod',
                'voucher_code' => $receiptVoucher?->code,
                'fee_voucher_code' => $feeVoucher?->code,
                'at' => now()->format('Y-m-d H:i:s'),
                'user_id' => $actor?->id,
            ];

            $lockedShipment->cod_reconciled_at = now();
            $lockedShipment->cash_voucher_id = $receiptVoucher?->id;
            $lockedShipment->fee_voucher_id = $feeVoucher?->id;
            $lockedShipment->status_history = $history;
            $lockedShipment->save();

            return [
                'shipment' => $lockedShipment->fresh(['sale', 'cashVoucher', 'feeVoucher']),
                'sale' => $lockedSale->fresh(),
                'receipt_voucher' => $receiptVoucher,
                'fee_voucher' => $feeVoucher,
            ];
        });

        DashboardService::clearCache();

        return $outcome;
    }

    /**
     * @param array<string, mixed> $options
     * @return array{name: string, phone: string, address: string}
     */
    private function resolveReceiverDetails(Sale $sale, array $options): array
    {
        $customer = $sale->customer_id ? Customer::find($sale->customer_id) : null;

        $name = trim((string) (
            $options['receiver_name']
            ?? $sale->shipping_receiver_name
            ?? ($customer && (int) $customer->id !== 1 ? $customer->customer_name : null)
            ?? $sale->customer_name
            ?? ''
        ));

        $rawPhone = trim((string) (
            $options['receiver_phone']
            ?? $sale->shipping_receiver_phone
            ?? ($customer && $customer->customer_phone !== '0000000000' ? $customer->customer_phone : '')
            ?? ''
        ));

        $address = trim((string) (
            $options['receiver_address']
            ?? ($sale->formatted_shipping_address !== '' ? $sale->formatted_shipping_address : null)
            ?? $sale->shipping_address_detail
            ?? ($customer?->address ?? '')
        ));

        $errors = [];
        if ($name === '') {
            $errors['receiver_name'] = ['Vui lòng nhập họ tên người nhận hàng.'];
        }
        if ($rawPhone === '') {
            $errors['receiver_phone'] = ['Vui lòng nhập số điện thoại người nhận hàng.'];
        }
        if ($address === '') {
            $errors['receiver_address'] = ['Vui lòng nhập địa chỉ giao hàng chi tiết.'];
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'name' => $name,
            'phone' => $rawPhone,
            'address' => $address,
        ];
    }

    private function deductStockForOnlineSale(Sale $lockedSale, ?int $userId): void
    {
        $details = SaleDetails::without(['product'])
            ->where('sale_id', $lockedSale->id)
            ->orderBy('id')
            ->get();

        foreach ($details as $detail) {
            if (!$detail->product_id) {
                continue;
            }

            $unitRatio = max(1, (int) ($detail->unit_ratio ?? 1));
            $baseQty = max(1, (int) $detail->quantity) * $unitRatio;
            $variantId = !empty($detail->variant_id) ? (int) $detail->variant_id : null;
            $variantSuffix = !empty($detail->variant_label) ? ' [' . $detail->variant_label . ']' : '';
            $unitName = trim((string) ($detail->unit_name ?: 'Cái'));
            $unitSuffix = $unitRatio > 1
                ? sprintf(' (%d %s x%d)', (int) $detail->quantity, $unitName, $unitRatio)
                : sprintf(' (%d %s)', (int) $detail->quantity, $unitName);

            $rawCostCents = (int) $detail->getRawOriginal('cost_price');
            $baseUnitCostVnd = $rawCostCents > 0
                ? (int) round(($rawCostCents / 100) / $unitRatio)
                : null;

            $this->stockService->move(
                product: (int) $detail->product_id,
                quantityDelta: -$baseQty,
                type: StockMovement::TYPE_SALE,
                reference: $lockedSale,
                note: 'Xuất kho đối soát COD đơn Online ' . $lockedSale->reference . $variantSuffix . $unitSuffix,
                unitCostVnd: $baseUnitCostVnd,
                userId: $userId,
                enforceStockCheck: true,
                variantId: $variantId
            );
        }
    }
}
