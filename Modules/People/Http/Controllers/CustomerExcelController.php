<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Modules\People\Exports\CustomersExport;
use Modules\People\Exports\CustomersTemplateExport;
use Modules\People\Http\Requests\CommitCustomerImportRequest;
use Modules\People\Http\Requests\PreviewCustomerImportRequest;
use Modules\People\Services\CustomerExcelService;

class CustomerExcelController extends Controller
{
    public function __construct(
        private readonly CustomerExcelService $customerExcelService
    ) {
    }

    public function index()
    {
        abort_if(Gate::denies('create_customers'), 403);

        return view('people::customers.import', [
            'preview' => null,
        ]);
    }

    public function template()
    {
        abort_if(Gate::denies('create_customers'), 403);

        return Excel::download(new CustomersTemplateExport(), 'Mau_Nhap_Khach_Hang.xlsx');
    }

    public function preview(PreviewCustomerImportRequest $request)
    {
        abort_if(Gate::denies('create_customers'), 403);

        $preview = $this->customerExcelService->preview(
            $request->file('file'),
            $request->user()?->id
        );

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $preview,
            ]);
        }

        return view('people::customers.import', [
            'preview' => $preview,
        ]);
    }

    public function commit(CommitCustomerImportRequest $request)
    {
        abort_if(Gate::denies('create_customers'), 403);

        $validated = $request->validated();
        $stats = $this->customerExcelService->commit(
            $validated['preview_token'] ?? null,
            $request->file('file'),
            (string) $validated['duplicate_mode'],
            $request->user()?->id
        );

        $summaryMessage = sprintf(
            'Hoàn tất nhập Excel khách hàng: Tạo mới %d, Cập nhật %d, Bỏ qua %d.',
            $stats['created'],
            $stats['updated'],
            $stats['skipped']
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $summaryMessage,
                'stats' => $stats,
            ]);
        }

        toast($summaryMessage, 'success');

        return redirect()->route('customers.index');
    }

    public function export(Request $request)
    {
        abort_if(Gate::denies('access_customers'), 403);

        $searchParam = $request->query('q', '');
        if ($searchParam === '' && is_array($request->query('search'))) {
            $searchParam = (string) ($request->query('search')['value'] ?? '');
        }

        $filters = [
            'province_code' => $request->query('province_code'),
            'ward_code' => $request->query('ward_code'),
            'customer_group_id' => $request->query('customer_group_id'),
            'q' => $searchParam,
        ];

        $filename = 'Danh_Sach_Khach_Hang_' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(new CustomersExport($filters), $filename);
    }
}
