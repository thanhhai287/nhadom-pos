<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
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

        $supplier->delete();

        toast('Đã xóa nhà cung cấp!', 'warning');

        return redirect()->route('suppliers.index');
    }
}
