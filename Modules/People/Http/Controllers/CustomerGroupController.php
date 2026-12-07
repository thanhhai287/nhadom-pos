<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\People\Entities\CustomerGroup;
use Modules\People\Http\Requests\SaveCustomerGroupRequest;

class CustomerGroupController extends Controller
{
    public function index()
    {
        abort_if(!Gate::any(['manage_customer_groups', 'access_price_lists', 'access_customers']), 403);

        $groups = CustomerGroup::query()
            ->withCount(['customers', 'priceLists'])
            ->orderBy('min_spend')
            ->orderBy('name')
            ->get();

        return view('people::customer-groups.index', compact('groups'));
    }

    public function store(SaveCustomerGroupRequest $request)
    {
        abort_if(Gate::denies('manage_customer_groups'), 403);

        $validated = $request->validated();
        $group = CustomerGroup::create([
            'name' => trim((string) $validated['name']),
            'code' => Str::upper(trim((string) $validated['code'])),
            'default_discount_percent' => (int) ($validated['default_discount_percent'] ?? 0),
            'min_spend' => (float) ($validated['min_spend'] ?? 0),
            'auto_upgrade' => array_key_exists('auto_upgrade', $validated)
                ? (bool) $validated['auto_upgrade']
                : true,
            'description' => isset($validated['description']) && trim((string) $validated['description']) !== ''
                ? trim((string) $validated['description'])
                : null,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['data' => $group], 201);
        }

        toast('Đã thêm nhóm khách hàng "' . $group->name . '"!', 'success');

        return redirect()->back();
    }

    public function update(SaveCustomerGroupRequest $request, CustomerGroup $customerGroup)
    {
        abort_if(Gate::denies('manage_customer_groups'), 403);

        $validated = $request->validated();
        $customerGroup->update([
            'name' => trim((string) $validated['name']),
            'code' => Str::upper(trim((string) $validated['code'])),
            'default_discount_percent' => (int) ($validated['default_discount_percent'] ?? 0),
            'min_spend' => (float) ($validated['min_spend'] ?? 0),
            'auto_upgrade' => array_key_exists('auto_upgrade', $validated)
                ? (bool) $validated['auto_upgrade']
                : (bool) ($customerGroup->auto_upgrade ?? true),
            'description' => isset($validated['description']) && trim((string) $validated['description']) !== ''
                ? trim((string) $validated['description'])
                : null,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['data' => $customerGroup->fresh()]);
        }

        toast('Đã cập nhật nhóm khách hàng!', 'info');

        return redirect()->back();
    }

    public function destroy(CustomerGroup $customerGroup)
    {
        abort_if(Gate::denies('manage_customer_groups'), 403);

        $customerGroup->delete();

        toast('Đã xóa nhóm khách hàng!', 'warning');

        return redirect()->back();
    }
}
