<?php

namespace Modules\People\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Province;
use Modules\People\Entities\Ward;
use Modules\Setting\Entities\Setting;

class CustomerService
{
    public function createCustomer(array $data): Customer
    {
        $normalizedPhone = PhoneNormalizer::normalizeOrFail(
            $data['customer_phone'] ?? null,
            'customer_phone'
        );

        $this->ensureUniquePhone($normalizedPhone);
        [$province, $ward] = $this->resolveLocation(
            $data['province_code'] ?? null,
            $data['ward_code'] ?? null
        );

        $payload = [
            'customer_name' => trim((string) $data['customer_name']),
            'customer_phone' => $normalizedPhone,
            'phone_normalized' => $normalizedPhone,
            'customer_email' => $this->nullableString($data['customer_email'] ?? null),
            'gender' => $this->nullableString($data['gender'] ?? null),
            'birthday' => $this->nullableString($data['birthday'] ?? null),
            'province_code' => $province?->code,
            'ward_code' => $ward?->code,
            'city' => $this->nullableString($data['city'] ?? null) ?? $province?->name,
            'country' => $this->nullableString($data['country'] ?? null) ?? 'Việt Nam',
            'address' => $this->nullableString($data['address'] ?? null),
            'note' => $this->nullableString($data['note'] ?? null),
            'customer_group_id' => !empty($data['customer_group_id']) ? (int) $data['customer_group_id'] : null,
        ];

        if (array_key_exists('next_reminder_at', $data)) {
            $payload['next_reminder_at'] = !empty($data['next_reminder_at'])
                ? Carbon::parse($data['next_reminder_at'])
                : null;
        }

        if (Gate::allows('manage_credit_limits')) {
            if (array_key_exists('credit_limit_amount', $data)) {
                $payload['credit_limit_amount'] = $data['credit_limit_amount'] !== null && $data['credit_limit_amount'] !== ''
                    ? ((int) round((float) $data['credit_limit_amount'])) * 100
                    : null;
            }
            if (array_key_exists('credit_limit_days', $data)) {
                $payload['credit_limit_days'] = $data['credit_limit_days'] !== null && $data['credit_limit_days'] !== ''
                    ? (int) $data['credit_limit_days']
                    : null;
            }
            if (!empty($data['credit_limit_mode']) && in_array($data['credit_limit_mode'], [Customer::CREDIT_MODE_BLOCK, Customer::CREDIT_MODE_WARN], true)) {
                $payload['credit_limit_mode'] = $data['credit_limit_mode'];
            }
        }

        $customer = Customer::create($payload);

        return $customer->load([
            'province:code,name',
            'ward:code,province_code,name',
            'group:id,name,code,default_discount_percent',
        ]);
    }

    public function updateCustomer(Customer $customer, array $data): Customer
    {
        $rawPhone = isset($data['customer_phone']) ? trim((string) $data['customer_phone']) : '';

        if ((int) $customer->id === 1 && ($rawPhone === '' || $rawPhone === '0000000000')) {
            $storedPhone = $rawPhone !== '' ? $rawPhone : '0000000000';
            $normalizedPhone = null;
        } else {
            $normalizedPhone = PhoneNormalizer::normalizeOrFail($rawPhone, 'customer_phone');
            $this->ensureUniquePhone($normalizedPhone, (int) $customer->id);
            $storedPhone = $normalizedPhone;
        }

        [$province, $ward] = $this->resolveLocation(
            $data['province_code'] ?? null,
            $data['ward_code'] ?? null
        );

        $payload = [
            'customer_name' => trim((string) $data['customer_name']),
            'customer_phone' => $storedPhone,
            'phone_normalized' => $normalizedPhone,
            'customer_email' => $this->nullableString($data['customer_email'] ?? null),
            'gender' => $this->nullableString($data['gender'] ?? null),
            'birthday' => $this->nullableString($data['birthday'] ?? null),
            'province_code' => $province?->code,
            'ward_code' => $ward?->code,
            'city' => $this->nullableString($data['city'] ?? null) ?? $province?->name ?? $customer->city,
            'country' => $this->nullableString($data['country'] ?? null) ?? $customer->country ?? 'Việt Nam',
            'address' => $this->nullableString($data['address'] ?? null),
            'note' => $this->nullableString($data['note'] ?? null),
            'customer_group_id' => array_key_exists('customer_group_id', $data)
                ? (!empty($data['customer_group_id']) ? (int) $data['customer_group_id'] : null)
                : $customer->customer_group_id,
        ];

        if (array_key_exists('next_reminder_at', $data)) {
            $payload['next_reminder_at'] = !empty($data['next_reminder_at'])
                ? Carbon::parse($data['next_reminder_at'])
                : null;
        }

        if (Gate::allows('manage_credit_limits')) {
            if (array_key_exists('credit_limit_amount', $data)) {
                $payload['credit_limit_amount'] = $data['credit_limit_amount'] !== null && $data['credit_limit_amount'] !== ''
                    ? ((int) round((float) $data['credit_limit_amount'])) * 100
                    : null;
            }
            if (array_key_exists('credit_limit_days', $data)) {
                $payload['credit_limit_days'] = $data['credit_limit_days'] !== null && $data['credit_limit_days'] !== ''
                    ? (int) $data['credit_limit_days']
                    : null;
            }
            if (!empty($data['credit_limit_mode']) && in_array($data['credit_limit_mode'], [Customer::CREDIT_MODE_BLOCK, Customer::CREDIT_MODE_WARN], true)) {
                $payload['credit_limit_mode'] = $data['credit_limit_mode'];
            }
        }

        $customer->update($payload);

        return $customer->refresh()->load([
            'province:code,name',
            'ward:code,province_code,name',
            'group:id,name,code,default_discount_percent',
        ]);
    }

    /**
     * Search customers for POS autocomplete by normalized phone, raw phone, or accented/unaccented name.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchForPos(string $rawQuery = '', int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $trimmed = trim($rawQuery);

        $builder = Customer::query()->with([
            'province:code,name',
            'ward:code,province_code,name',
            'group:id,name,code,default_discount_percent',
        ]);

        if ($trimmed === '') {
            $customers = $builder
                ->orderByRaw('CASE WHEN id = 1 THEN 0 ELSE 1 END')
                ->orderByDesc('id')
                ->limit($limit)
                ->get();

            return $this->formatCollectionForPos($customers);
        }

        $asciiQuery = Str::lower(Str::ascii($trimmed));
        $phoneQuery = preg_replace('/[\s.\-()]+/u', '', $trimmed) ?? '';
        if (str_starts_with($phoneQuery, '+84')) {
            $phoneQuery = '0' . ltrim(substr($phoneQuery, 3), '0');
        } elseif (preg_match('/^84[235789]\d*$/', $phoneQuery)) {
            $phoneQuery = '0' . substr($phoneQuery, 2);
        }

        $escapedLike = $this->escapeLike($trimmed);
        $escapedAsciiLike = $this->escapeLike($asciiQuery);
        $escapedPhoneLike = $this->escapeLike($phoneQuery);

        $builder->where(function ($q) use ($escapedLike, $escapedAsciiLike, $escapedPhoneLike, $phoneQuery) {
            $q->where('customer_name', 'like', '%' . $escapedLike . '%')
                ->orWhereRaw(
                    "REPLACE(REPLACE(LOWER(customer_name), 'đ', 'd'), 'Đ', 'd') LIKE ?",
                    ['%' . $escapedAsciiLike . '%']
                );

            if ($phoneQuery !== '') {
                $q->orWhere('phone_normalized', 'like', '%' . $escapedPhoneLike . '%')
                    ->orWhere('customer_phone', 'like', '%' . $escapedPhoneLike . '%');
            }
        });

        if ($phoneQuery !== '') {
            $builder->orderByRaw(
                'CASE WHEN phone_normalized = ? THEN 0 WHEN phone_normalized LIKE ? THEN 1 ELSE 2 END',
                [$phoneQuery, $escapedPhoneLike . '%']
            );
        }

        $customers = $builder
            ->orderBy('customer_name')
            ->limit($limit)
            ->get();

        return $this->formatCollectionForPos($customers);
    }

    /**
     * Format a Customer entity into POS JSON shape.
     *
     * @return array<string, mixed>
     */
    public function formatForPos(
        Customer $customer,
        ?Setting $setting = null,
        mixed $preloadedOldestDate = false
    ): array {
        $setting = $setting ?? Setting::without(['currency'])->first();
        $debtService = app(DebtService::class);
        $policy = (int) $customer->id === 1
            ? ['limit_amount' => null, 'limit_days' => null, 'mode' => Customer::CREDIT_MODE_BLOCK]
            : $debtService->resolveEffectiveCreditPolicy($customer, $setting);

        $oldestDate = $preloadedOldestDate;
        if ($oldestDate === false) {
            $oldestDate = (int) $customer->id === 1
                ? null
                : DB::table('sales')
                    ->where('customer_id', $customer->id)
                    ->where('status', '!=', 'Cancelled')
                    ->where('due_amount', '>', 0)
                    ->min('date');
        }

        $hasUnpaidInvoice = !empty($oldestDate);
        $oldestDebtDays = 0;
        if ($hasUnpaidInvoice) {
            $invDay = Carbon::parse($oldestDate)->startOfDay();
            $today = now()->startOfDay();
            $oldestDebtDays = $invDay->greaterThan($today) ? 0 : (int) $invDay->diffInDays($today);
        }

        $isOverdue = $policy['limit_days'] !== null && $hasUnpaidInvoice && $oldestDebtDays > $policy['limit_days'];

        return [
            'id' => (int) $customer->id,
            'customer_name' => (string) $customer->customer_name,
            'customer_phone' => (int) $customer->id === 1 && $customer->phone_normalized === null
                ? ''
                : (string) ($customer->phone_normalized ?? $customer->customer_phone ?? ''),
            'phone_normalized' => $customer->phone_normalized,
            'customer_email' => $customer->customer_email,
            'province_code' => $customer->province_code,
            'province_name' => $customer->relationLoaded('province') ? $customer->province?->name : null,
            'ward_code' => $customer->ward_code,
            'ward_name' => $customer->relationLoaded('ward') ? $customer->ward?->name : null,
            'address' => $customer->address,
            'full_address' => $customer->full_address,
            'note' => $customer->note,
            'customer_group_id' => $customer->customer_group_id ? (int) $customer->customer_group_id : null,
            'customer_group_name' => $customer->relationLoaded('group') ? $customer->group?->name : null,
            'customer_group_discount_percent' => $customer->relationLoaded('group') && $customer->group
                ? (int) ($customer->group->default_discount_percent ?? 0)
                : 0,
            'points' => (int) $customer->id === 1 ? 0 : (int) ($customer->points ?? 0),
            'debt_amount' => (int) round($customer->debt_amount ?? 0),
            'credit_limit_amount' => $policy['limit_amount'],
            'credit_limit_days' => $policy['limit_days'],
            'credit_limit_mode' => $policy['mode'],
            'has_unpaid_invoice' => $hasUnpaidInvoice,
            'oldest_debt_days' => $oldestDebtDays,
            'is_overdue' => $isOverdue,
        ];
    }

    /**
     * @param Collection<int, Customer> $customers
     * @return array<int, array<string, mixed>>
     */
    private function formatCollectionForPos(Collection $customers): array
    {
        if ($customers->isEmpty()) {
            return [];
        }

        $setting = Setting::without(['currency'])->first();
        $realIds = $customers->pluck('id')->filter(fn ($id) => (int) $id > 1)->all();
        $oldestDatesByCustomer = !empty($realIds)
            ? DB::table('sales')
                ->whereIn('customer_id', $realIds)
                ->where('status', '!=', 'Cancelled')
                ->where('due_amount', '>', 0)
                ->select('customer_id', DB::raw('MIN(date) as oldest_date'))
                ->groupBy('customer_id')
                ->pluck('oldest_date', 'customer_id')
            : collect();

        return $customers
            ->map(fn (Customer $customer) => $this->formatForPos(
                $customer,
                $setting,
                $oldestDatesByCustomer->get($customer->id, null)
            ))
            ->values()
            ->all();
    }

    public function ensureUniquePhone(string $normalizedPhone, ?int $ignoreId = null): void
    {
        $query = Customer::query()->where('phone_normalized', $normalizedPhone);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        $existing = $query->first();
        if ($existing !== null) {
            throw ValidationException::withMessages([
                'customer_phone' => [
                    sprintf(
                        'Số điện thoại %s đã được đăng ký cho khách hàng "%s".',
                        $normalizedPhone,
                        $existing->customer_name
                    ),
                ],
            ]);
        }
    }

    /**
     * Validate 2-level province/ward codes if present in database.
     *
     * @return array{0: ?Province, 1: ?Ward}
     */
    public function resolveLocation(?string $provinceCode, ?string $wardCode): array
    {
        $provinceCode = $this->nullableString($provinceCode);
        $wardCode = $this->nullableString($wardCode);

        $province = null;
        $ward = null;

        if ($provinceCode !== null) {
            $province = Province::query()->find($provinceCode);
            if ($province === null) {
                throw ValidationException::withMessages([
                    'province_code' => ['Tỉnh / Thành phố đã chọn không tồn tại.'],
                ]);
            }
        }

        if ($wardCode !== null) {
            $ward = Ward::query()->with('province')->find($wardCode);
            if ($ward === null) {
                throw ValidationException::withMessages([
                    'ward_code' => ['Xã / Phường / Đặc khu đã chọn không tồn tại.'],
                ]);
            }

            if ($province !== null && $ward->province_code !== $province->code) {
                throw ValidationException::withMessages([
                    'ward_code' => ['Xã / Phường đã chọn không thuộc Tỉnh / Thành phố tương ứng.'],
                ]);
            }

            if ($province === null) {
                $province = $ward->province;
            }
        }

        return [$province, $ward];
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
