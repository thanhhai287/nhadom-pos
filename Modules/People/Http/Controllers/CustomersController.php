<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\People\DataTables\CustomersDataTable;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Province;
use Modules\People\Entities\Ward;
use Modules\People\Http\Requests\StoreCustomerRequest;
use Modules\People\Http\Requests\UpdateCustomerRequest;
use Modules\People\Services\CustomerService;

class CustomersController extends Controller
{
    public function __construct(
        private readonly CustomerService $customerService
    ) {
    }

    public function index(CustomersDataTable $dataTable)
    {
        abort_if(Gate::denies('access_customers'), 403);

        $provinces = Province::query()->orderBy('name')->get(['code', 'name']);
        $hasNamedCustomers = Customer::query()->where('id', '!=', 1)->exists();

        return $dataTable->render('people::customers.index', compact('provinces', 'hasNamedCustomers'));
    }

    public function create()
    {
        abort_if(Gate::denies('create_customers'), 403);

        $provinces = Province::query()->orderBy('name')->get(['code', 'name']);
        $customerGroups = \Modules\People\Entities\CustomerGroup::query()->orderBy('name')->get(['id', 'name', 'code']);
        $selectedProvince = old('province_code');
        $wards = $selectedProvince
            ? Ward::query()->where('province_code', $selectedProvince)->orderBy('name')->get(['code', 'name'])
            : collect();

        return view('people::customers.create', compact('provinces', 'wards', 'customerGroups'));
    }

    public function store(StoreCustomerRequest $request)
    {
        abort_if(Gate::denies('create_customers'), 403);

        $this->customerService->createCustomer($request->validated());

        toast('Đã thêm khách hàng mới!', 'success');

        return redirect()->route('customers.index');
    }

    public function show(Customer $customer)
    {
        abort_if(Gate::denies('show_customers'), 403);

        $customer->load(['province', 'ward', 'group']);
        $loyaltyTransactions = $customer->loyaltyTransactions()
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit(50)
            ->get();
        $netSpendVnd = app(\Modules\People\Services\LoyaltyService::class)
            ->calculateCustomerNetSpendVnd((int) $customer->id);

        return view('people::customers.show', compact('customer', 'loyaltyTransactions', 'netSpendVnd'));
    }

    public function edit(Customer $customer)
    {
        abort_if(Gate::denies('edit_customers'), 403);

        $provinces = Province::query()->orderBy('name')->get(['code', 'name']);
        $customerGroups = \Modules\People\Entities\CustomerGroup::query()->orderBy('name')->get(['id', 'name', 'code']);
        $selectedProvince = old('province_code', $customer->province_code);
        $wards = $selectedProvince
            ? Ward::query()->where('province_code', $selectedProvince)->orderBy('name')->get(['code', 'name'])
            : collect();

        return view('people::customers.edit', compact('customer', 'provinces', 'wards', 'customerGroups'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer)
    {
        abort_if(Gate::denies('edit_customers'), 403);

        $this->customerService->updateCustomer($customer, $request->validated());

        toast('Đã cập nhật thông tin khách hàng!', 'info');

        return redirect()->route('customers.index');
    }

    public function destroy(Customer $customer)
    {
        abort_if(Gate::denies('delete_customers'), 403);

        if ((int) $customer->id === 1) {
            toast('Không thể xóa khách hàng mặc định "Khách lẻ".', 'error');

            return redirect()->route('customers.index');
        }

        $blockReason = $this->customerDeleteBlockReason($customer);
        if ($blockReason !== null) {
            toast($blockReason, 'error');

            return redirect()->route('customers.index');
        }

        $customer->delete();

        toast('Đã xóa khách hàng!', 'warning');

        return redirect()->route('customers.index');
    }

    /**
     * Không xóa khách hàng còn công nợ hoặc đã có lịch sử giao dịch: xóa sẽ làm mất dư nợ và
     * cắt liên kết khách hàng khỏi hóa đơn, phiếu trả, báo giá, lịch sử điểm.
     */
    private function customerDeleteBlockReason(Customer $customer): ?string
    {
        $debtCents = (int) ($customer->getRawOriginal('debt_amount') ?? 0);
        if ($debtCents !== 0) {
            return sprintf(
                'Không thể xóa khách hàng "%s" vì còn công nợ %s. Vui lòng tất toán hoặc điều chỉnh công nợ trước.',
                $customer->customer_name,
                format_currency($debtCents / 100)
            );
        }

        $historyChecks = [
            ['sales', 'customer_id', null],
            ['sale_returns', 'customer_id', null],
            ['quotations', 'customer_id', null],
            ['loyalty_transactions', 'customer_id', null],
            ['debt_adjustments', 'adjustable_id', $customer->getMorphClass()],
        ];

        foreach ($historyChecks as [$table, $column, $morphType]) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $query = DB::table($table)->where($column, $customer->id);
            if ($morphType !== null) {
                $query->where('adjustable_type', $morphType);
            }

            if ($query->exists()) {
                return sprintf(
                    'Không thể xóa khách hàng "%s" vì đã có lịch sử giao dịch (hóa đơn, trả hàng, báo giá, điểm tích lũy hoặc công nợ).',
                    $customer->customer_name
                );
            }
        }

        return null;
    }
}
