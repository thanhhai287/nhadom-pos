<?php

namespace Modules\Setting\Services;

use App\Services\DashboardService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\TaxIndustryGroup;

class TaxSettingService
{
    /**
     * Update store-level tax configuration & threshold (stored BIGINT × 100).
     *
     * @param array<string, mixed> $validated
     */
    public function updateTaxSettings(array $validated): Setting
    {
        $setting = Setting::firstOrFail();

        $thresholdVnd = isset($validated['tax_revenue_threshold']) && $validated['tax_revenue_threshold'] !== null && $validated['tax_revenue_threshold'] !== ''
            ? (int) round((float) $validated['tax_revenue_threshold'])
            : null;

        $setting->update([
            'tax_code' => !empty($validated['tax_code']) ? trim((string) $validated['tax_code']) : null,
            'business_type' => isset($validated['business_type']) && trim((string) $validated['business_type']) !== ''
                ? trim((string) $validated['business_type'])
                : null,
            'tax_method' => isset($validated['tax_method']) && trim((string) $validated['tax_method']) !== ''
                ? trim((string) $validated['tax_method'])
                : null,
            'primary_industry' => isset($validated['primary_industry']) && trim((string) $validated['primary_industry']) !== ''
                ? trim((string) $validated['primary_industry'])
                : null,
            'tax_revenue_threshold' => $thresholdVnd !== null ? ($thresholdVnd * 100) : null,
            'tax_threshold_note' => isset($validated['tax_threshold_note']) && trim((string) $validated['tax_threshold_note']) !== ''
                ? trim((string) $validated['tax_threshold_note'])
                : null,
        ]);

        Cache::forget('settings');
        DashboardService::clearCache();

        return $setting->fresh();
    }

    /**
     * Create a configurable tax industry group.
     *
     * @param array<string, mixed> $validated
     */
    public function createGroup(array $validated, bool $isDefault, bool $isActive): TaxIndustryGroup
    {
        return DB::transaction(function () use ($validated, $isDefault, $isActive): TaxIndustryGroup {
            if ($isDefault) {
                TaxIndustryGroup::query()->where('is_default', true)->update(['is_default' => false]);
            }

            return TaxIndustryGroup::create([
                'code' => strtoupper(trim((string) $validated['code'])),
                'name' => trim((string) $validated['name']),
                'vat_rate' => round((float) $validated['vat_rate'], 2),
                'pit_rate' => round((float) $validated['pit_rate'], 2),
                'is_default' => $isDefault,
                'is_active' => $isActive,
                'note' => isset($validated['note']) && trim((string) $validated['note']) !== ''
                    ? trim((string) $validated['note'])
                    : null,
            ]);
        });
    }

    /**
     * Update an existing configurable tax industry group.
     *
     * @param array<string, mixed> $validated
     */
    public function updateGroup(TaxIndustryGroup $group, array $validated, bool $isDefault, bool $isActive): TaxIndustryGroup
    {
        return DB::transaction(function () use ($group, $validated, $isDefault, $isActive): TaxIndustryGroup {
            if ($isDefault) {
                TaxIndustryGroup::query()
                    ->where('id', '!=', $group->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $group->update([
                'code' => strtoupper(trim((string) $validated['code'])),
                'name' => trim((string) $validated['name']),
                'vat_rate' => round((float) $validated['vat_rate'], 2),
                'pit_rate' => round((float) $validated['pit_rate'], 2),
                'is_default' => $isDefault,
                'is_active' => $isActive,
                'note' => isset($validated['note']) && trim((string) $validated['note']) !== ''
                    ? trim((string) $validated['note'])
                    : null,
            ]);

            return $group->fresh();
        });
    }

    public function toggleGroup(TaxIndustryGroup $group): TaxIndustryGroup
    {
        $group->update([
            'is_active' => !$group->is_active,
        ]);

        return $group->fresh();
    }

    public function deleteGroup(TaxIndustryGroup $group): void
    {
        $group->delete();
    }
}
