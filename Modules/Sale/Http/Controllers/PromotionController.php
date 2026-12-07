<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\CustomerGroup;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Promotion;
use Modules\Sale\Http\Requests\SavePromotionRequest;

class PromotionController extends Controller
{
    public function index(Request $request)
    {
        abort_if(Gate::denies('access_promotions'), 403);

        $query = Promotion::query()
            ->withCount('salePromotions')
            ->orderByDesc('is_active')
            ->orderByDesc('priority')
            ->orderByDesc('id');

        if ($request->filled('type') && array_key_exists((string) $request->query('type'), Promotion::TYPE_LABELS)) {
            $query->where('type', (string) $request->query('type'));
        }

        if ($request->filled('status')) {
            if ($request->query('status') === 'active') {
                $query->where('is_active', true);
            } elseif ($request->query('status') === 'inactive') {
                $query->where('is_active', false);
            }
        }

        if ($request->filled('q')) {
            $kw = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $request->query('q'))) . '%';
            $query->where(function ($sub) use ($kw) {
                $sub->where('name', 'like', $kw)->orWhere('code', 'like', $kw);
            });
        }

        $promotions = $query->paginate(20)->withQueryString();
        $customerGroupsMap = CustomerGroup::query()->pluck('name', 'id');

        return view('sale::promotions.index', compact('promotions', 'customerGroupsMap'));
    }

    public function create()
    {
        abort_if(Gate::denies('manage_promotions'), 403);

        return view('sale::promotions.form', array_merge(
            ['promotion' => new Promotion(['type' => Promotion::TYPE_ORDER_DISCOUNT, 'auto_apply' => true, 'is_active' => true, 'is_stackable' => false, 'priority' => 0])],
            $this->loadFormLookups()
        ));
    }

    public function store(SavePromotionRequest $request)
    {
        abort_if(Gate::denies('manage_promotions'), 403);

        $promotion = Promotion::create($this->buildPayload($request));

        if ($request->expectsJson()) {
            return response()->json(['data' => $promotion], 201);
        }

        toast('Đã tạo chương trình khuyến mãi "' . $promotion->name . '"!', 'success');

        return redirect()->route('promotions.index');
    }

    public function edit(Promotion $promotion)
    {
        abort_if(Gate::denies('manage_promotions'), 403);

        return view('sale::promotions.form', array_merge(
            ['promotion' => $promotion],
            $this->loadFormLookups()
        ));
    }

    public function update(SavePromotionRequest $request, Promotion $promotion)
    {
        abort_if(Gate::denies('manage_promotions'), 403);

        $promotion->update($this->buildPayload($request));

        if ($request->expectsJson()) {
            return response()->json(['data' => $promotion->fresh()]);
        }

        toast('Đã cập nhật chương trình khuyến mãi!', 'info');

        return redirect()->route('promotions.index');
    }

    public function toggle(Request $request, Promotion $promotion)
    {
        abort_if(Gate::denies('manage_promotions'), 403);

        $promotion->update([
            'is_active' => !$promotion->is_active,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['data' => $promotion->fresh()]);
        }

        toast(
            $promotion->is_active ? 'Đã kích hoạt chương trình khuyến mãi!' : 'Đã tạm ngưng chương trình khuyến mãi!',
            'info'
        );

        return redirect()->back();
    }

    public function destroy(Request $request, Promotion $promotion)
    {
        abort_if(Gate::denies('manage_promotions'), 403);

        $promotion->delete();

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        toast('Đã xóa chương trình khuyến mãi!', 'warning');

        return redirect()->route('promotions.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(SavePromotionRequest $request): array
    {
        $validated = $request->validated();

        $days = isset($validated['days_of_week']) && is_array($validated['days_of_week'])
            ? array_values(array_unique(array_map('intval', $validated['days_of_week'])))
            : null;
        if (empty($days)) {
            $days = null;
        }

        $groupIds = isset($validated['customer_group_ids']) && is_array($validated['customer_group_ids'])
            ? array_values(array_unique(array_map('intval', $validated['customer_group_ids'])))
            : null;
        if (empty($groupIds)) {
            $groupIds = null;
        }

        return [
            'code' => $validated['code'] ?? null,
            'name' => trim((string) $validated['name']),
            'type' => (string) $validated['type'],
            'rules' => $validated['rules'],
            'starts_at' => !empty($validated['starts_at']) ? Carbon::parse($validated['starts_at']) : null,
            'ends_at' => !empty($validated['ends_at']) ? Carbon::parse($validated['ends_at']) : null,
            'time_from' => $validated['time_from'] ?? null,
            'time_to' => $validated['time_to'] ?? null,
            'days_of_week' => $days,
            'customer_group_ids' => $groupIds,
            'usage_limit' => isset($validated['usage_limit']) ? (int) $validated['usage_limit'] : null,
            'is_stackable' => $request->boolean('is_stackable', false),
            'auto_apply' => $request->boolean('auto_apply', true),
            'priority' => (int) ($validated['priority'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadFormLookups(): array
    {
        return [
            'products' => Product::without(['media'])
                ->orderBy('product_name')
                ->get(['id', 'product_name', 'product_code', 'product_price']),
            'categories' => Category::query()->orderBy('category_name')->get(['id', 'category_name']),
            'customerGroups' => CustomerGroup::query()->orderBy('min_spend')->orderBy('name')->get(['id', 'name', 'code']),
        ];
    }
}
