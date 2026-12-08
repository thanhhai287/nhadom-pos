<?php

namespace Modules\Adjustment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Adjustment\Entities\Stocktake;
use Modules\Adjustment\Entities\StocktakeItem;
use Modules\Adjustment\Http\Requests\ActionStocktakeRequest;
use Modules\Adjustment\Http\Requests\AddStocktakeItemsRequest;
use Modules\Adjustment\Http\Requests\ScanStocktakeItemRequest;
use Modules\Adjustment\Http\Requests\StoreStocktakeRequest;
use Modules\Adjustment\Http\Requests\UpdateStocktakeItemCountRequest;
use Modules\Adjustment\Http\Requests\UpdateStocktakeRequest;
use Modules\Adjustment\Services\StocktakeService;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;

class StocktakeController extends Controller
{
    public function __construct(
        private readonly StocktakeService $stocktakeService
    ) {
    }

    public function index(Request $request)
    {
        abort_if(Gate::denies('access_stocktakes'), 403);

        $query = Stocktake::query()
            ->with(['creator:id,name', 'balancer:id,name'])
            ->latest('id');

        if ($request->filled('status') && array_key_exists((string) $request->query('status'), Stocktake::STATUS_LABELS)) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('q')) {
            $keyword = trim((string) $request->query('q'));
            if ($keyword !== '') {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
                $query->where(function ($q) use ($escaped) {
                    $q->where('reference', 'like', '%' . $escaped . '%')
                        ->orWhere('note', 'like', '%' . $escaped . '%');
                });
            }
        }

        $stocktakes = $query->paginate(20)->withQueryString();

        return view('adjustment::stocktakes.index', compact('stocktakes'));
    }

    public function create()
    {
        abort_if(Gate::denies('create_stocktakes'), 403);

        $categories = Category::query()->orderBy('category_name')->get(['id', 'category_name']);

        return view('adjustment::stocktakes.create', compact('categories'));
    }

    public function store(StoreStocktakeRequest $request)
    {
        abort_if(Gate::denies('create_stocktakes'), 403);

        $stocktake = $this->stocktakeService->createDraft(
            $request->validated(),
            $request->user()?->id
        );

        toast('Đã tạo phiếu kiểm kho nháp ' . $stocktake->reference . '!', 'success');

        return redirect()->route('stocktakes.show', $stocktake->id);
    }

    public function show(Stocktake $stocktake)
    {
        abort_if(Gate::denies('access_stocktakes'), 403);

        $stocktake->load([
            'items.product' => fn ($q) => $q->without(['media'])->with('category:id,category_name'),
            'items.variant',
            'creator:id,name',
            'balancer:id,name',
            'canceller:id,name',
        ]);

        $categories = Category::query()->orderBy('category_name')->get(['id', 'category_name']);
        $products = $stocktake->isDraft()
            ? Product::without(['media'])
                ->with(['activeVariants:id,product_id,sku,barcode,variant_label,quantity'])
                ->orderBy('product_name')
                ->get(['id', 'product_name', 'product_code', 'product_barcode', 'product_quantity', 'product_unit'])
            : collect();

        return view('adjustment::stocktakes.show', compact('stocktake', 'categories', 'products'));
    }

    public function scan(ScanStocktakeItemRequest $request, Stocktake $stocktake)
    {
        abort_if(!Gate::any(['create_stocktakes', 'approve_stocktakes']), 403);

        return $this->runGuardedLockAction($request, function () use ($request, $stocktake) {
            $validated = $request->validated();
            $result = $this->stocktakeService->scanOrAddCode(
                $stocktake,
                (string) $validated['code'],
                (int) ($validated['step'] ?? 1)
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $result['added_new']
                        ? sprintf('Đã thêm "%s" vào phiếu (+%d).', $this->formatItemLabel($result['item']), $result['increment'])
                        : sprintf('Đã cộng +%d cho "%s" (Thực đếm: %d).', $result['increment'], $this->formatItemLabel($result['item']), $result['item']->counted_quantity),
                    'added_new' => $result['added_new'],
                    'increment' => $result['increment'],
                    'item' => $this->serializeItem($result['item']),
                    'stocktake' => $this->serializeHeader($result['stocktake']),
                ]);
            }

            toast('Đã quét và cộng số lượng kiểm đếm!', 'success');

            return redirect()->route('stocktakes.show', $stocktake->id);
        });
    }

    public function addItem(AddStocktakeItemsRequest $request, Stocktake $stocktake)
    {
        abort_if(!Gate::any(['create_stocktakes', 'approve_stocktakes']), 403);

        return $this->runGuardedLockAction($request, function () use ($request, $stocktake) {
            $validated = $request->validated();
            $mode = (string) $validated['mode'];
            $defaultCountedMode = (string) ($validated['default_counted_mode'] ?? 'system');

            if ($mode === 'category') {
                $added = $this->stocktakeService->addByCategory(
                    $stocktake,
                    (int) $validated['category_id'],
                    $defaultCountedMode
                );
                toast(sprintf('Đã thêm %d mặt hàng thuộc danh mục vào phiếu kiểm kho.', $added), 'success');
            } elseif ($mode === 'all') {
                $added = $this->stocktakeService->addAllProducts($stocktake, $defaultCountedMode);
                toast(sprintf('Đã thêm %d mặt hàng đang kinh doanh vào phiếu kiểm kho.', $added), 'success');
            } else {
                $item = $this->stocktakeService->addManualItem(
                    $stocktake,
                    (int) $validated['product_id'],
                    !empty($validated['variant_id']) ? (int) $validated['variant_id'] : null,
                    isset($validated['counted_quantity']) && $validated['counted_quantity'] !== ''
                        ? (int) $validated['counted_quantity']
                        : null
                );

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Đã thêm sản phẩm vào phiếu kiểm kho.',
                        'item' => $this->serializeItem($item),
                        'stocktake' => $this->serializeHeader($stocktake->fresh()),
                    ]);
                }

                toast('Đã thêm sản phẩm vào phiếu kiểm kho!', 'success');
            }

            return redirect()->route('stocktakes.show', $stocktake->id);
        });
    }

    public function update(UpdateStocktakeRequest $request, Stocktake $stocktake)
    {
        abort_if(!Gate::any(['create_stocktakes', 'approve_stocktakes']), 403);

        return $this->runGuardedLockAction($request, function () use ($request, $stocktake) {
            $validated = $request->validated();
            $updated = $this->stocktakeService->updateDraftItems(
                $stocktake,
                (array) ($validated['items'] ?? []),
                $request->has('note') ? (string) ($validated['note'] ?? '') : null
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Đã lưu số đếm nháp thành công.',
                    'stocktake' => $this->serializeHeader($updated),
                ]);
            }

            toast('Đã lưu số lượng đếm nháp!', 'info');

            return redirect()->route('stocktakes.show', $stocktake->id);
        });
    }

    public function updateItem(UpdateStocktakeItemCountRequest $request, Stocktake $stocktake, StocktakeItem $item)
    {
        abort_if(!Gate::any(['create_stocktakes', 'approve_stocktakes']), 403);

        return $this->runGuardedLockAction($request, function () use ($request, $stocktake, $item) {
            $validated = $request->validated();
            $updatedItem = $this->stocktakeService->updateItemCount(
                $stocktake,
                $item,
                (int) $validated['counted_quantity'],
                $request->has('note') ? (string) ($validated['note'] ?? '') : null,
                $request->has('is_counted') ? $request->boolean('is_counted') : true
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Đã cập nhật số đếm thực tế.',
                    'item' => $this->serializeItem($updatedItem),
                    'stocktake' => $this->serializeHeader($stocktake->fresh()),
                ]);
            }

            toast('Đã cập nhật số đếm thực tế!', 'info');

            return redirect()->route('stocktakes.show', $stocktake->id);
        });
    }

    public function removeItem(ActionStocktakeRequest $request, Stocktake $stocktake, StocktakeItem $item)
    {
        abort_if(!Gate::any(['create_stocktakes', 'approve_stocktakes']), 403);

        return $this->runGuardedLockAction($request, function () use ($request, $stocktake, $item) {
            $this->stocktakeService->removeItem($stocktake, $item);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Đã xóa dòng khỏi phiếu kiểm kho.',
                    'stocktake' => $this->serializeHeader($stocktake->fresh()),
                ]);
            }

            toast('Đã xóa dòng khỏi phiếu kiểm kho!', 'warning');

            return redirect()->route('stocktakes.show', $stocktake->id);
        });
    }

    public function balance(ActionStocktakeRequest $request, Stocktake $stocktake)
    {
        abort_if(Gate::denies('approve_stocktakes'), 403);

        return $this->runGuardedLockAction($request, function () use ($request, $stocktake) {
            $balanced = $this->stocktakeService->balance($stocktake, $request->user()?->id);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Đã cân bằng kho và khóa phiếu ' . $balanced->reference . '.',
                    'stocktake' => $this->serializeHeader($balanced),
                ]);
            }

            toast('Đã cân bằng kho và khóa phiếu ' . $balanced->reference . '!', 'success');

            return redirect()->route('stocktakes.show', $balanced->id);
        });
    }

    public function cancel(ActionStocktakeRequest $request, Stocktake $stocktake)
    {
        abort_if(!Gate::any(['create_stocktakes', 'approve_stocktakes']), 403);

        return $this->runGuardedLockAction($request, function () use ($request, $stocktake) {
            $cancelled = $this->stocktakeService->cancel($stocktake, $request->user()?->id);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Đã hủy phiếu kiểm kho ' . $cancelled->reference . '.',
                    'stocktake' => $this->serializeHeader($cancelled),
                ]);
            }

            toast('Đã hủy phiếu kiểm kho ' . $cancelled->reference . '!', 'warning');

            return redirect()->route('stocktakes.show', $cancelled->id);
        });
    }

    public function destroy(ActionStocktakeRequest $request, Stocktake $stocktake)
    {
        abort_if(!Gate::any(['create_stocktakes', 'approve_stocktakes']), 403);

        return $this->runGuardedLockAction($request, function () use ($request, $stocktake) {
            $this->stocktakeService->assertDraft($stocktake);
            $stocktake->delete();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Đã xóa phiếu kiểm kho nháp.',
                ]);
            }

            toast('Đã xóa phiếu kiểm kho nháp!', 'warning');

            return redirect()->route('stocktakes.index');
        });
    }

    private function runGuardedLockAction(Request $request, callable $action)
    {
        try {
            return $action();
        } catch (ValidationException $e) {
            if (!$request->expectsJson() && array_key_exists('status', $e->errors())) {
                return response($e->getMessage(), 422);
            }

            throw $e;
        }
    }

    private function formatItemLabel(StocktakeItem $item): string
    {
        $name = $item->product?->product_name ?? ('SP #' . $item->product_id);
        if ($item->variant) {
            return $name . ' (' . $item->variant->variant_label . ')';
        }

        return $name;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeItem(StocktakeItem $item): array
    {
        $data = [
            'id' => (int) $item->id,
            'product_id' => (int) $item->product_id,
            'product_name' => (string) ($item->product?->product_name ?? ''),
            'product_code' => $item->variant ? (string) $item->variant->sku : (string) ($item->product?->product_code ?? ''),
            'barcode' => $item->variant ? ($item->variant->barcode ?: $item->variant->sku) : ($item->product?->product_barcode ?: $item->product?->product_code),
            'unit_name' => (string) ($item->product?->product_unit ?? 'Cái'),
            'variant_id' => $item->variant_id ? (int) $item->variant_id : null,
            'variant_label' => $item->variant?->variant_label,
            'system_quantity_initial' => (int) $item->system_quantity_initial,
            'system_quantity' => (int) $item->system_quantity,
            'in_progress_delta' => (int) $item->in_progress_delta,
            'counted_quantity' => (int) $item->counted_quantity,
            'is_counted' => (bool) $item->is_counted,
            'counted_at' => $item->counted_at?->format('d/m/Y H:i'),
            'difference_quantity' => (int) $item->difference_quantity,
            'unit_cost' => (int) round($item->unit_cost),
            'difference_value' => (int) round($item->difference_value),
            'note' => $item->note,
            'update_url' => route('stocktakes.items.update', ['stocktake' => $item->stocktake_id, 'item' => $item->id], false),
            'remove_url' => route('stocktakes.items.destroy', ['stocktake' => $item->stocktake_id, 'item' => $item->id], false),
        ];

        if (Gate::denies('view_cost_and_profit')) {
            unset($data['unit_cost'], $data['difference_value']);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeHeader(Stocktake $stocktake): array
    {
        $data = [
            'id' => (int) $stocktake->id,
            'reference' => (string) $stocktake->reference,
            'status' => (string) $stocktake->status,
            'status_label' => $stocktake->status_label,
            'total_items' => (int) $stocktake->total_items,
            'total_difference_qty' => (int) $stocktake->total_difference_qty,
            'total_difference_value' => (int) round($stocktake->total_difference_value),
        ];

        if (Gate::denies('view_cost_and_profit')) {
            unset($data['total_difference_value']);
        }

        return $data;
    }
}
