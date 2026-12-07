<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Sale\Entities\Voucher;
use Modules\Sale\Exports\VouchersExport;
use Modules\Sale\Http\Requests\GenerateBulkVouchersRequest;
use Modules\Sale\Http\Requests\SaveVoucherRequest;
use Modules\Sale\Services\VoucherService;

class VoucherController extends Controller
{
    public function __construct(
        private readonly VoucherService $voucherService
    ) {
    }

    public function index(Request $request)
    {
        abort_if(Gate::denies('access_vouchers'), 403);

        $filters = $request->only(['q', 'status', 'discount_type', 'prefix']);
        $query = VouchersExport::applyFilters(
            Voucher::query()->orderByDesc('is_active')->orderByDesc('id'),
            $filters
        );

        $vouchers = $query->paginate(25)->withQueryString();

        return view('sale::vouchers.index', compact('vouchers', 'filters'));
    }

    public function store(SaveVoucherRequest $request)
    {
        abort_if(Gate::denies('manage_vouchers'), 403);

        $payload = array_merge($request->validated(), [
            'is_stackable' => $request->boolean('is_stackable', true),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $voucher = $this->voucherService->createVoucher($payload);

        if ($request->expectsJson()) {
            return response()->json(['data' => $voucher], 201);
        }

        toast('Đã tạo mã giảm giá "' . $voucher->code . '"!', 'success');

        return redirect()->route('vouchers.index');
    }

    public function generateBulk(GenerateBulkVouchersRequest $request)
    {
        abort_if(Gate::denies('manage_vouchers'), 403);

        $payload = array_merge($request->validated(), [
            'is_stackable' => $request->boolean('is_stackable', true),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $created = $this->voucherService->generateBulk($payload);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'count' => $created->count(),
                    'codes' => $created->pluck('code')->values()->all(),
                ],
            ], 201);
        }

        toast(sprintf('Đã sinh thành công %d mã voucher mới!', $created->count()), 'success');

        return redirect()->route('vouchers.index', [
            'prefix' => !empty($payload['prefix']) ? $payload['prefix'] : null,
        ]);
    }

    public function export(Request $request)
    {
        abort_if(Gate::denies('access_vouchers'), 403);

        $filters = $request->only(['q', 'status', 'discount_type', 'prefix']);
        $filename = 'danh-sach-voucher-' . now()->format('Ymd-His') . '.xlsx';

        return Excel::download(new VouchersExport($filters), $filename);
    }

    public function update(SaveVoucherRequest $request, Voucher $voucher)
    {
        abort_if(Gate::denies('manage_vouchers'), 403);

        $payload = array_merge($request->validated(), [
            'is_stackable' => $request->boolean('is_stackable', (bool) $voucher->is_stackable),
            'is_active' => $request->boolean('is_active', (bool) $voucher->is_active),
        ]);

        $updated = $this->voucherService->updateVoucher($voucher, $payload);

        if ($request->expectsJson()) {
            return response()->json(['data' => $updated]);
        }

        toast('Đã cập nhật mã giảm giá "' . $updated->code . '"!', 'info');

        return redirect()->route('vouchers.index');
    }

    public function toggle(Request $request, Voucher $voucher)
    {
        abort_if(Gate::denies('manage_vouchers'), 403);

        $voucher->update([
            'is_active' => !$voucher->is_active,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['data' => $voucher->fresh()]);
        }

        toast(
            $voucher->is_active ? 'Đã kích hoạt mã voucher!' : 'Đã tạm ngưng mã voucher!',
            'info'
        );

        return redirect()->back();
    }

    public function destroy(Request $request, Voucher $voucher)
    {
        abort_if(Gate::denies('manage_vouchers'), 403);

        $voucher->delete();

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        toast('Đã xóa mã giảm giá!', 'warning');

        return redirect()->route('vouchers.index');
    }
}
