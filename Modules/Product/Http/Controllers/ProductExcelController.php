<?php

namespace Modules\Product\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Product\Exports\ProductsExport;
use Modules\Product\Exports\ProductsTemplateExport;
use Modules\Product\Http\Requests\CommitProductImportRequest;
use Modules\Product\Http\Requests\PreviewProductImportRequest;
use Modules\Product\Services\ProductExcelService;

class ProductExcelController extends Controller
{
    public function __construct(
        private readonly ProductExcelService $productExcelService
    ) {
    }

    public function index()
    {
        abort_if(Gate::denies('create_products'), 403);

        return view('product::products.import', [
            'preview' => null,
        ]);
    }

    public function template()
    {
        abort_if(Gate::denies('create_products'), 403);

        return Excel::download(new ProductsTemplateExport(), 'Mau_Nhap_San_Pham.xlsx');
    }

    public function preview(PreviewProductImportRequest $request)
    {
        abort_if(Gate::denies('create_products'), 403);

        $preview = $this->productExcelService->preview(
            $request->file('file'),
            $request->user()?->id
        );

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $preview,
            ]);
        }

        return view('product::products.import', [
            'preview' => $preview,
        ]);
    }

    public function commit(CommitProductImportRequest $request)
    {
        abort_if(Gate::denies('create_products'), 403);

        $validated = $request->validated();
        $stats = $this->productExcelService->commit(
            $validated['preview_token'] ?? null,
            $request->file('file'),
            (string) $validated['duplicate_mode'],
            $request->user()?->id
        );

        $summaryMessage = sprintf(
            'Hoàn tất nhập Excel sản phẩm: Tạo mới %d, Cập nhật %d, Bỏ qua %d.',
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

        return redirect()->route('products.index');
    }

    public function export(Request $request)
    {
        abort_if(Gate::denies('access_products'), 403);

        $searchParam = $request->query('q', '');
        if ($searchParam === '' && is_array($request->query('search'))) {
            $searchParam = (string) ($request->query('search')['value'] ?? '');
        }

        $filters = [
            'category_id' => $request->query('category_id'),
            'stock_filter' => $request->query('stock_filter'),
            'q' => $searchParam,
        ];

        $filename = 'Danh_Sach_San_Pham_' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(new ProductsExport($filters), $filename);
    }
}
