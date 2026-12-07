<?php

namespace Modules\Adjustment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Adjustment\Entities\StockWriteOff;
use Modules\Adjustment\Http\Requests\StoreStockWriteOffRequest;
use Modules\Adjustment\Services\StockWriteOffService;
use Modules\Product\Entities\Product;

class StockWriteOffController extends Controller
{
    public function __construct(
        private readonly StockWriteOffService $writeOffService
    ) {
    }

    public function index(Request $request)
    {
        abort_if(Gate::denies('access_write_offs'), 403);

        $query = StockWriteOff::query()
            ->with(['user:id,name'])
            ->withCount('items')
            ->latest('write_off_date')
            ->latest('id');

        if ($request->filled('reason_category') && array_key_exists((string) $request->query('reason_category'), StockWriteOff::REASON_LABELS)) {
            $query->where('reason_category', (string) $request->query('reason_category'));
        }

        if ($request->filled('q')) {
            $keyword = trim((string) $request->query('q'));
            if ($keyword !== '') {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
                $query->where(function ($q) use ($escaped) {
                    $q->where('reference', 'like', '%' . $escaped . '%')
                        ->orWhere('reason', 'like', '%' . $escaped . '%')
                        ->orWhere('note', 'like', '%' . $escaped . '%');
                });
            }
        }

        $writeOffs = $query->paginate(20)->withQueryString();

        return view('adjustment::write-offs.index', compact('writeOffs'));
    }

    public function create()
    {
        abort_if(Gate::denies('create_write_offs'), 403);

        $products = Product::without(['media'])
            ->with(['activeVariants:id,product_id,sku,barcode,variant_label,cost,quantity'])
            ->orderBy('product_name')
            ->get(['id', 'product_name', 'product_code', 'product_barcode', 'product_cost', 'product_quantity', 'product_unit']);

        $reasonCategories = StockWriteOff::REASON_LABELS;

        return view('adjustment::write-offs.create', compact('products', 'reasonCategories'));
    }

    public function store(StoreStockWriteOffRequest $request)
    {
        abort_if(Gate::denies('create_write_offs'), 403);

        $writeOff = $this->writeOffService->createWriteOff(
            $request->validated(),
            $request->user()?->id
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đã tạo phiếu xuất hủy ' . $writeOff->reference . ' và trừ tồn kho.',
                'id' => $writeOff->id,
                'reference' => $writeOff->reference,
            ], 201);
        }

        toast('Đã lập phiếu xuất hủy ' . $writeOff->reference . ' và trừ tồn kho!', 'success');

        return redirect()->route('write-offs.show', $writeOff->id);
    }

    public function show(StockWriteOff $writeOff)
    {
        abort_if(Gate::denies('access_write_offs'), 403);

        $writeOff->load([
            'items.product' => fn ($q) => $q->without(['media']),
            'items.variant',
            'user:id,name',
        ]);

        return view('adjustment::write-offs.show', compact('writeOff'));
    }
}
