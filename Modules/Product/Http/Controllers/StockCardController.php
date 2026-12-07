<?php

namespace Modules\Product\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;

class StockCardController extends Controller
{
    public function index(Request $request)
    {
        abort_if(Gate::denies('access_products'), 403);

        if ($request->filled('product_id')) {
            $target = Product::without(['media'])->findOrFail((int) $request->query('product_id'));
            return redirect()->route('products.stock-card', $target->id);
        }

        $products = Product::without(['media'])
            ->orderBy('product_name')
            ->get(['id', 'product_name', 'product_code', 'product_quantity', 'product_unit']);

        $recentMovements = StockMovement::with(['product' => fn ($q) => $q->without(['media']), 'variant', 'user', 'reference'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);

        return view('product::stock-card.index', compact('products', 'recentMovements'));
    }

    public function show(Request $request, Product $product)
    {
        abort_if(Gate::denies('access_products'), 403);

        $product->load(['units', 'variants']);

        $selectedType = trim((string) $request->query('type', ''));
        if ($selectedType !== '' && !array_key_exists($selectedType, StockMovement::TYPE_LABELS)) {
            $selectedType = '';
        }

        $selectedVariantId = $request->filled('variant_id') ? (int) $request->query('variant_id') : null;
        $startDate = trim((string) $request->query('start_date', ''));
        $endDate = trim((string) $request->query('end_date', ''));

        $query = StockMovement::with(['user', 'reference', 'variant'])
            ->where('product_id', $product->id);

        if ($selectedType !== '') {
            $query->where('type', $selectedType);
        }

        if ($selectedVariantId !== null && $selectedVariantId > 0) {
            $query->where('variant_id', $selectedVariantId);
        }

        if ($startDate !== '') {
            try {
                $parsedStart = Carbon::parse($startDate)->startOfDay();
                $query->where('created_at', '>=', $parsedStart);
            } catch (\Throwable) {
                $startDate = '';
            }
        }

        if ($endDate !== '') {
            try {
                $parsedEnd = Carbon::parse($endDate)->endOfDay();
                $query->where('created_at', '<=', $parsedEnd);
            } catch (\Throwable) {
                $endDate = '';
            }
        }

        $totalIn = (int) (clone $query)->where('quantity', '>', 0)->sum('quantity');
        $totalOut = (int) abs((int) (clone $query)->where('quantity', '<', 0)->sum('quantity'));
        $netLedgerBalance = (int) StockMovement::query()->where('product_id', $product->id)->sum('quantity');

        $movements = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $allProducts = Product::without(['media'])
            ->orderBy('product_name')
            ->get(['id', 'product_name', 'product_code']);

        $typeLabels = StockMovement::TYPE_LABELS;

        return view('product::stock-card.show', compact(
            'product',
            'movements',
            'allProducts',
            'typeLabels',
            'selectedType',
            'selectedVariantId',
            'startDate',
            'endDate',
            'totalIn',
            'totalOut',
            'netLedgerBalance'
        ));
    }
}
