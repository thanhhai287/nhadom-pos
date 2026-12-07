<?php

namespace Modules\People\Services;

use Modules\People\Entities\Supplier;

class SupplierService
{
    public function __construct(
        private readonly CustomerService $customerService
    ) {
    }

    public function createSupplier(array $data): Supplier
    {
        $normalizedPhone = PhoneNormalizer::normalizeOrFail(
            $data['supplier_phone'] ?? null,
            'supplier_phone'
        );

        [$province, $ward] = $this->customerService->resolveLocation(
            $data['province_code'] ?? null,
            $data['ward_code'] ?? null
        );

        return Supplier::create([
            'supplier_name' => trim((string) $data['supplier_name']),
            'supplier_phone' => $normalizedPhone,
            'supplier_email' => $this->nullableString($data['supplier_email'] ?? null),
            'province_code' => $province?->code,
            'ward_code' => $ward?->code,
            'city' => $this->nullableString($data['city'] ?? null) ?? $province?->name,
            'country' => $this->nullableString($data['country'] ?? null) ?? 'Việt Nam',
            'address' => $this->nullableString($data['address'] ?? null),
            'note' => $this->nullableString($data['note'] ?? null),
        ]);
    }

    public function updateSupplier(Supplier $supplier, array $data): Supplier
    {
        $normalizedPhone = PhoneNormalizer::normalizeOrFail(
            $data['supplier_phone'] ?? null,
            'supplier_phone'
        );

        [$province, $ward] = $this->customerService->resolveLocation(
            $data['province_code'] ?? null,
            $data['ward_code'] ?? null
        );

        $supplier->update([
            'supplier_name' => trim((string) $data['supplier_name']),
            'supplier_phone' => $normalizedPhone,
            'supplier_email' => $this->nullableString($data['supplier_email'] ?? null),
            'province_code' => $province?->code,
            'ward_code' => $ward?->code,
            'city' => $this->nullableString($data['city'] ?? null) ?? $province?->name ?? $supplier->city,
            'country' => $this->nullableString($data['country'] ?? null) ?? $supplier->country ?? 'Việt Nam',
            'address' => $this->nullableString($data['address'] ?? null),
            'note' => $this->nullableString($data['note'] ?? null),
        ]);

        return $supplier->refresh();
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
