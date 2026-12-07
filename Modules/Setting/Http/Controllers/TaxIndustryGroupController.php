<?php

namespace Modules\Setting\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Setting\Entities\TaxIndustryGroup;
use Modules\Setting\Http\Requests\ManageTaxSettingsRequest;
use Modules\Setting\Http\Requests\StoreTaxIndustryGroupRequest;
use Modules\Setting\Http\Requests\UpdateTaxIndustryGroupRequest;
use Modules\Setting\Services\TaxSettingService;

class TaxIndustryGroupController extends Controller
{
    public function __construct(
        private readonly TaxSettingService $taxSettingService
    ) {
    }

    public function store(StoreTaxIndustryGroupRequest $request)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $this->taxSettingService->createGroup(
            validated: $request->validated(),
            isDefault: $request->boolean('is_default'),
            isActive: $request->has('is_active') ? $request->boolean('is_active') : true
        );

        toast('Đã thêm nhóm ngành thuế cấu hình!', 'success');

        return redirect()->route('settings.index');
    }

    public function update(UpdateTaxIndustryGroupRequest $request, TaxIndustryGroup $taxIndustryGroup)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $this->taxSettingService->updateGroup(
            group: $taxIndustryGroup,
            validated: $request->validated(),
            isDefault: $request->boolean('is_default'),
            isActive: $request->has('is_active') ? $request->boolean('is_active') : (bool) $taxIndustryGroup->is_active
        );

        toast('Đã cập nhật nhóm ngành thuế!', 'success');

        return redirect()->route('settings.index');
    }

    public function toggle(ManageTaxSettingsRequest $request, TaxIndustryGroup $taxIndustryGroup)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $updated = $this->taxSettingService->toggleGroup($taxIndustryGroup);

        toast(
            $updated->is_active ? 'Đã bật nhóm ngành thuế!' : 'Đã tạm ngưng nhóm ngành thuế!',
            'info'
        );

        return redirect()->route('settings.index');
    }

    public function destroy(ManageTaxSettingsRequest $request, TaxIndustryGroup $taxIndustryGroup)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $this->taxSettingService->deleteGroup($taxIndustryGroup);

        toast('Đã xóa nhóm ngành thuế!', 'warning');

        return redirect()->route('settings.index');
    }
}
