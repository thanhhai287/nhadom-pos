<?php

namespace Modules\Product\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\CustomerGroup;
use Modules\Product\Entities\PriceList;
use Modules\Product\Entities\PriceListItem;
use Modules\Product\Entities\Product;
use Modules\Product\Http\Requests\SavePriceListRequest;

class PriceListController extends Controller
{
    public function index()
    {
        abort_if(Gate::denies('access_price_lists'), 403);

        $priceLists = PriceList::query()
            ->with(['customerGroup:id,name,code'])
            ->withCount('items')
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->paginate(20);

        $customerGroups = CustomerGroup::query()
            ->withCount('customers')
            ->orderBy('name')
            ->get();

        return view('product::price-lists.index', compact('priceLists', 'customerGroups'));
    }

    public function create()
    {
        abort_if(Gate::denies('manage_price_lists'), 403);

        $customerGroups = CustomerGroup::query()->orderBy('name')->get(['id', 'name', 'code']);
        $products = $this->loadProductsForEditor();

        return view('product::price-lists.form', [
            'priceList' => null,
            'customerGroups' => $customerGroups,
            'products' => $products,
        ]);
    }

    public function store(SavePriceListRequest $request)
    {
        abort_if(Gate::denies('manage_price_lists'), 403);

        $validated = $request->validated();

        $priceList = DB::transaction(function () use ($validated, $request): PriceList {
            $created = PriceList::create([
                'name' => trim((string) $validated['name']),
                'customer_group_id' => !empty($validated['customer_group_id']) ? (int) $validated['customer_group_id'] : null,
                'starts_at' => !empty($validated['starts_at']) ? $validated['starts_at'] : null,
                'ends_at' => !empty($validated['ends_at']) ? $validated['ends_at'] : null,
                'priority' => (int) ($validated['priority'] ?? 0),
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                'note' => isset($validated['note']) && trim((string) $validated['note']) !== ''
                    ? trim((string) $validated['note'])
                    : null,
            ]);

            $this->syncItems($created, (array) $validated['items']);

            return $created->fresh(['items', 'customerGroup']);
        });

        if ($request->expectsJson()) {
            return response()->json(['data' => $priceList], 201);
        }

        toast('Đã tạo bảng giá "' . $priceList->name . '"!', 'success');

        return redirect()->route('price-lists.index');
    }

    public function edit(PriceList $priceList)
    {
        abort_if(!Gate::any(['manage_price_lists', 'access_price_lists']), 403);

        $priceList->load(['items.product', 'items.unit', 'items.variant', 'customerGroup']);
        $customerGroups = CustomerGroup::query()->orderBy('name')->get(['id', 'name', 'code']);
        $products = $this->loadProductsForEditor();

        return view('product::price-lists.form', compact('priceList', 'customerGroups', 'products'));
    }

    public function update(SavePriceListRequest $request, PriceList $priceList)
    {
        abort_if(Gate::denies('manage_price_lists'), 403);

        $validated = $request->validated();

        DB::transaction(function () use ($priceList, $validated, $request): void {
            $priceList->update([
                'name' => trim((string) $validated['name']),
                'customer_group_id' => !empty($validated['customer_group_id']) ? (int) $validated['customer_group_id'] : null,
                'starts_at' => !empty($validated['starts_at']) ? $validated['starts_at'] : null,
                'ends_at' => !empty($validated['ends_at']) ? $validated['ends_at'] : null,
                'priority' => (int) ($validated['priority'] ?? 0),
                'is_active' => $request->boolean('is_active'),
                'note' => isset($validated['note']) && trim((string) $validated['note']) !== ''
                    ? trim((string) $validated['note'])
                    : null,
            ]);

            $priceList->items()->delete();
            $this->syncItems($priceList, (array) $validated['items']);
        });

        if ($request->expectsJson()) {
            return response()->json(['data' => $priceList->fresh(['items', 'customerGroup'])]);
        }

        toast('Đã cập nhật bảng giá "' . $priceList->name . '"!', 'info');

        return redirect()->route('price-lists.index');
    }

    public function destroy(PriceList $priceList)
    {
        abort_if(Gate::denies('manage_price_lists'), 403);

        $priceList->delete();

        toast('Đã xóa bảng giá!', 'warning');

        return redirect()->route('price-lists.index');
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private function syncItems(PriceList $priceList, array $items): void
    {
        foreach ($items as $row) {
            PriceListItem::create([
                'price_list_id' => $priceList->id,
                'product_id' => (int) $row['product_id'],
                'product_unit_id' => !empty($row['product_unit_id']) ? (int) $row['product_unit_id'] : null,
                'variant_id' => !empty($row['variant_id']) ? (int) $row['variant_id'] : null,
                'min_quantity' => max(1, (int) ($row['min_quantity'] ?? 1)),
                'price' => (float) $row['price'],
            ]);
        }
    }

    private function loadProductsForEditor()
    {
        return Product::without(['media'])
            ->with([
                'units:id,product_id,unit_name,ratio,price',
                'activeVariants:id,product_id,sku,variant_label,price',
            ])
            ->orderBy('product_name')
            ->get(['id', 'product_name', 'product_code', 'product_price', 'product_unit']);
    }
}
