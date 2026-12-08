<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\People\DataTables\SuppliersDataTable;
use Modules\People\Entities\Province;
use Modules\People\Entities\Supplier;
use Modules\People\Entities\Ward;
use Modules\People\Http\Requests\StoreSupplierRequest;
use Modules\People\Http\Requests\UpdateSupplierRequest;
use Modules\People\Services\SupplierService;

class SuppliersController extends Controller
{
    public function __construct(
        private readonly SupplierService $supplierService
    ) {
    }

    public function index(SuppliersDataTable $dataTable)
    {
        abort_if(Gate::denies('access_suppliers'), 403);

        return $dataTable->render('people::suppliers.index');
    }

    public function create()
    {
        abort_if(Gate::denies('create_suppliers'), 403);

        $provinces = Province::query()->orderBy('name')->get(['code', 'name']);
        $selectedProvince = old('province_code');
        $wards = $selectedProvince
            ? Ward::query()->where('province_code', $selectedProvince)->orderBy('name')->get(['code', 'name'])
            : collect();

        return view('people::suppliers.create', compact('provinces', 'wards'));
    }

    public function store(StoreSupplierRequest $request)
    {
        abort_if(Gate::denies('create_suppliers'), 403);

        $this->supplierService->createSupplier($request->validated());

        toast('Đã thêm nhà cung cấp mới!', 'success');

        return redirect()->route('suppliers.index');
    }

    public function show(Supplier $supplier)
    {
        abort_if(Gate::denies('show_suppliers'), 403);

        $supplier->load(['province', 'ward']);

        return view('people::suppliers.show', compact('supplier'));
    }

    public function edit(Supplier $supplier)
    {
        abort_if(Gate::denies('edit_suppliers'), 403);

        $provinces = Province::query()->orderBy('name')->get(['code', 'name']);
        $selectedProvince = old('province_code', $supplier->province_code);
        $wards = $selectedProvince
            ? Ward::query()->where('province_code', $selectedProvince)->orderBy('name')->get(['code', 'name'])
            : collect();

        return view('people::suppliers.edit', compact('supplier', 'provinces', 'wards'));
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier)
    {
        abort_if(Gate::denies('edit_suppliers'), 403);

        $this->supplierService->updateSupplier($supplier, $request->validated());

        toast('Đã cập nhật thông tin nhà cung cấp!', 'info');

        return redirect()->route('suppliers.index');
    }

    public function destroy(Supplier $supplier)
    {
        abort_if(Gate::denies('delete_suppliers'), 403);

        $blockReason = $this->supplierDeleteBlockReason($supplier);
        if ($blockReason !== null) {
            toast($blockReason, 'error');

            return redirect()->route('suppliers.index');
        }

        $supplier->delete();

        toast('Đã xóa nhà cung cấp!', 'warning');

        return redirect()->route('suppliers.index');
    }

    /**
     * Không xóa nhà cung cấp còn công nợ hoặc đã có phiếu nhập / trả hàng nhập / điều chỉnh công nợ.
     */
    private function supplierDeleteBlockReason(Supplier $supplier): ?string
    {
        $debtCents = (int) ($supplier->getRawOriginal('debt_amount') ?? 0);
        if ($debtCents !== 0) {
            return sprintf(
                'Không thể xóa nhà cung cấp "%s" vì còn công nợ %s. Vui lòng tất toán hoặc điều chỉnh công nợ trước.',
                $supplier->supplier_name,
                format_currency($debtCents / 100)
            );
        }

        $historyChecks = [
            ['purchases', 'supplier_id', null],
            ['purchase_returns', 'supplier_id', null],
            ['debt_adjustments', 'adjustable_id', $supplier->getMorphClass()],
        ];

        foreach ($historyChecks as [$table, $column, $morphType]) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $query = DB::table($table)->where($column, $supplier->id);
            if ($morphType !== null) {
                $query->where('adjustable_type', $morphType);
            }

            if ($query->exists()) {
                return sprintf(
                    'Không thể xóa nhà cung cấp "%s" vì đã có lịch sử giao dịch (phiếu nhập, trả hàng nhập hoặc công nợ).',
                    $supplier->supplier_name
                );
            }
        }

        return null;
    }
}
