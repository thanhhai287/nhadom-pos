<?php

namespace Modules\Sale\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Sale\Entities\Voucher;
use Modules\Sale\Entities\VoucherUsage;

class VoucherService
{
    private const BULK_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly PromotionEngine $promotionEngine
    ) {
    }

    public function normalizeCode(string $rawCode): string
    {
        return Str::upper(trim($rawCode));
    }

    /**
     * Serialize a Voucher Eloquent model into a pure definition array for PromotionEngine::evaluateVoucher.
     *
     * @return array<string, mixed>
     */
    public function toEngineDefinition(Voucher $voucher): array
    {
        return [
            'id' => (int) $voucher->id,
            'code' => (string) $voucher->code,
            'name' => (string) $voucher->name,
            'discount_type' => (string) $voucher->discount_type,
            'discount_value' => (int) round($voucher->discount_value),
            'max_discount_amount' => $voucher->max_discount_amount !== null
                ? (int) round($voucher->max_discount_amount)
                : null,
            'min_order_amount' => (int) round($voucher->min_order_amount ?? 0),
            'usage_limit_total' => $voucher->usage_limit_total,
            'usage_limit_per_customer' => $voucher->usage_limit_per_customer,
            'used_count' => (int) ($voucher->used_count ?? 0),
            'starts_at' => $voucher->starts_at?->toIso8601String(),
            'ends_at' => $voucher->ends_at?->toIso8601String(),
            'is_stackable' => (bool) $voucher->is_stackable,
            'is_active' => (bool) $voucher->is_active,
        ];
    }

    public function createVoucher(array $data): Voucher
    {
        return Voucher::create($this->buildStoragePayload($data));
    }

    public function updateVoucher(Voucher $voucher, array $data): Voucher
    {
        $voucher->update($this->buildStoragePayload($data));

        return $voucher->fresh();
    }

    /**
     * Generate a batch of unique non-colliding vouchers inside a DB transaction.
     *
     * @param array<string, mixed> $data
     * @return Collection<int, Voucher>
     */
    public function generateBulk(array $data): Collection
    {
        $rawPrefix = Str::upper(trim((string) ($data['prefix'] ?? '')));
        $cleanPrefix = preg_replace('/[^A-Z0-9\-_]/', '', $rawPrefix) ?? '';
        $randomLength = max(4, min(16, (int) ($data['random_length'] ?? 6)));
        $quantity = max(1, min(1000, (int) ($data['quantity'] ?? 10)));

        $basePayload = $this->buildStoragePayload(array_merge($data, ['code' => 'PLACEHOLDER']));
        unset($basePayload['code']);

        return DB::transaction(function () use ($cleanPrefix, $randomLength, $quantity, $basePayload) {
            $generatedCodes = [];
            $alphabetLen = strlen(self::BULK_ALPHABET);
            $maxAttempts = $quantity * 50;
            $attempts = 0;

            while (count($generatedCodes) < $quantity && $attempts < $maxAttempts) {
                $needed = $quantity - count($generatedCodes);
                $candidates = [];

                for ($i = 0; $i < $needed; $i++) {
                    $attempts++;
                    $suffix = '';
                    for ($c = 0; $c < $randomLength; $c++) {
                        $suffix .= self::BULK_ALPHABET[random_int(0, $alphabetLen - 1)];
                    }
                    $code = $cleanPrefix !== ''
                        ? (str_ends_with($cleanPrefix, '-') || str_ends_with($cleanPrefix, '_')
                            ? $cleanPrefix . $suffix
                            : $cleanPrefix . '-' . $suffix)
                        : $suffix;

                    if (!isset($generatedCodes[$code])) {
                        $candidates[$code] = $code;
                    }
                }

                if (empty($candidates)) {
                    continue;
                }

                $existingCodes = Voucher::query()
                    ->whereIn('code', array_keys($candidates))
                    ->pluck('code')
                    ->all();

                foreach ($existingCodes as $taken) {
                    unset($candidates[$taken]);
                }

                foreach ($candidates as $uniqueCode) {
                    if (count($generatedCodes) < $quantity) {
                        $generatedCodes[$uniqueCode] = $uniqueCode;
                    }
                }
            }

            if (count($generatedCodes) < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => ['Không thể sinh đủ số lượng mã ngẫu nhiên không trùng. Vui lòng tăng độ dài mã ngẫu nhiên.'],
                ]);
            }

            $created = collect();
            foreach (array_keys($generatedCodes) as $code) {
                $created->push(Voucher::create(array_merge($basePayload, ['code' => $code])));
            }

            return $created;
        });
    }

    /**
     * Validate a voucher code immediately for POS preview via PromotionEngine.
     *
     * @return array<string, mixed>
     */
    public function validateForPos(
        string $rawCode,
        int $orderSubtotalVnd,
        ?int $payableAfterPromotionsVnd = null,
        ?int $customerId = null,
        ?CarbonImmutable $at = null
    ): array {
        $code = $this->normalizeCode($rawCode);
        if ($code === '') {
            throw ValidationException::withMessages([
                'voucher_code' => ['Vui lòng nhập mã giảm giá.'],
            ]);
        }

        /** @var Voucher|null $voucher */
        $voucher = Voucher::query()->where('code', $code)->first();
        if ($voucher === null) {
            throw ValidationException::withMessages([
                'voucher_code' => [sprintf('Mã giảm giá "%s" không tồn tại.', $code)],
            ]);
        }

        $resolvedCustomerId = $customerId !== null && $customerId > 0 ? $customerId : 1;
        $isWalkIn = $resolvedCustomerId <= 1;
        $customerUsedCount = !$isWalkIn
            ? (int) VoucherUsage::query()
                ->where('voucher_id', $voucher->id)
                ->where('customer_id', $resolvedCustomerId)
                ->count()
            : 0;

        $evaluatedAt = $at ?? CarbonImmutable::now();
        $payableAfterPromos = $payableAfterPromotionsVnd !== null
            ? max(0, $payableAfterPromotionsVnd)
            : max(0, $orderSubtotalVnd);

        $eval = $this->promotionEngine->evaluateVoucher(
            voucherDefinition: $this->toEngineDefinition($voucher),
            orderSubtotalVnd: max(0, $orderSubtotalVnd),
            payableAfterPromotionsVnd: $payableAfterPromos,
            evaluatedAt: $evaluatedAt,
            customerUsedCount: $customerUsedCount,
            isWalkInCustomer: $isWalkIn
        );

        if (!$eval['valid']) {
            throw ValidationException::withMessages([
                'voucher_code' => [$eval['message'] ?? 'Mã giảm giá không hợp lệ.'],
            ]);
        }

        return [
            'voucher_id' => (int) $voucher->id,
            'code' => (string) $voucher->code,
            'name' => (string) $voucher->name,
            'discount_type' => (string) $voucher->discount_type,
            'discount_value' => (int) round($voucher->discount_value),
            'max_discount_amount' => $voucher->max_discount_amount !== null
                ? (int) round($voucher->max_discount_amount)
                : null,
            'min_order_amount' => (int) round($voucher->min_order_amount ?? 0),
            'is_stackable' => (bool) $voucher->is_stackable,
            'discount_amount' => (int) $eval['discount_amount'],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildStoragePayload(array $data): array
    {
        $discountType = ($data['discount_type'] ?? Voucher::DISCOUNT_TYPE_AMOUNT) === Voucher::DISCOUNT_TYPE_PERCENT
            ? Voucher::DISCOUNT_TYPE_PERCENT
            : Voucher::DISCOUNT_TYPE_AMOUNT;

        $rawDiscountVal = max(1, (int) round((float) ($data['discount_value'] ?? 0)));
        $storedDiscountVal = $discountType === Voucher::DISCOUNT_TYPE_PERCENT
            ? min(100, $rawDiscountVal)
            : ($rawDiscountVal * 100);

        $maxDiscountCents = isset($data['max_discount_amount']) && $data['max_discount_amount'] !== null && $data['max_discount_amount'] !== ''
            ? max(0, (int) round((float) $data['max_discount_amount'])) * 100
            : null;

        $minOrderCents = isset($data['min_order_amount']) && $data['min_order_amount'] !== null && $data['min_order_amount'] !== ''
            ? max(0, (int) round((float) $data['min_order_amount'])) * 100
            : 0;

        return [
            'code' => $this->normalizeCode((string) ($data['code'] ?? '')),
            'name' => trim((string) $data['name']),
            'discount_type' => $discountType,
            'discount_value' => $storedDiscountVal,
            'max_discount_amount' => $maxDiscountCents,
            'min_order_amount' => $minOrderCents,
            'usage_limit_total' => isset($data['usage_limit_total']) && $data['usage_limit_total'] !== null && $data['usage_limit_total'] !== ''
                ? max(1, (int) $data['usage_limit_total'])
                : null,
            'usage_limit_per_customer' => isset($data['usage_limit_per_customer']) && $data['usage_limit_per_customer'] !== null && $data['usage_limit_per_customer'] !== ''
                ? max(1, (int) $data['usage_limit_per_customer'])
                : null,
            'starts_at' => !empty($data['starts_at']) ? Carbon::parse($data['starts_at']) : null,
            'ends_at' => !empty($data['ends_at']) ? Carbon::parse($data['ends_at']) : null,
            'is_stackable' => array_key_exists('is_stackable', $data) ? (bool) $data['is_stackable'] : true,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ];
    }
}
