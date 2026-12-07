<?php

namespace Modules\Product\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Modules\Product\DataTables\ProductDataTable;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Http\Requests\StoreProductRequest;
use Modules\Product\Http\Requests\UpdateProductRequest;
use Modules\Product\Services\ProductUnitService;
use Modules\Product\Services\StockService;

class ProductController extends Controller
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly ProductUnitService $productUnitService
    ) {
    }

    public function index(ProductDataTable $dataTable)
    {
        abort_if(Gate::denies('access_products'), 403);

        return $dataTable->render('product::products.index');
    }

    public function create()
    {
        abort_if(Gate::denies('create_products'), 403);

        return view('product::products.create');
    }

    public function store(StoreProductRequest $request)
    {
        $payload = $request->except(['document', 'units', 'units_submitted']);
        $hasUnitsInput = $request->has('units') || $request->boolean('units_submitted');
        $submittedUnits = $hasUnitsInput ? (array) $request->input('units', []) : null;

        $initialQuantity = (int) ($payload['product_quantity'] ?? 0);
        $payload['product_quantity'] = 0;
        $payload['product_stock_alert'] = $payload['product_stock_alert'] ?? 0;

        if (array_key_exists('product_code', $payload) && trim((string) $payload['product_code']) === '') {
            $payload['product_code'] = null;
        }
        if (array_key_exists('product_barcode', $payload) && trim((string) $payload['product_barcode']) === '') {
            $payload['product_barcode'] = null;
        }
        if (!isset($payload['product_unit']) || trim((string) $payload['product_unit']) === '') {
            $payload['product_unit'] = 'Cái';
        }

        $product = DB::transaction(function () use ($payload, $initialQuantity, $submittedUnits, $request): Product {
            $created = Product::create($payload);

            if ($submittedUnits !== null) {
                $this->productUnitService->syncUnitsForProduct($created, $submittedUnits);
            }

            if ($initialQuantity !== 0) {
                $this->stockService->move(
                    product: $created,
                    quantityDelta: $initialQuantity,
                    type: StockMovement::TYPE_OPENING,
                    reference: $created,
                    note: 'Tồn kho đầu kỳ khi tạo sản phẩm',
                    unitCostVnd: (int) round($created->product_cost),
                    userId: $request->user()?->id
                );
            }

            return $created;
        });

        if ($request->has('document')) {
            foreach ($request->input('document', []) as $file) {
                $product->addMedia(Storage::path('temp/dropzone/' . $file))->toMediaCollection('images');
            }
        }

        toast('Đã tạo sản phẩm thành công!', 'success');

        return redirect()->route('products.index');
    }

    public function show(Product $product)
    {
        abort_if(Gate::denies('show_products'), 403);

        $product->load('units');

        return view('product::products.show', compact('product'));
    }

    public function edit(Product $product)
    {
        abort_if(Gate::denies('edit_products'), 403);

        $product->load('units');

        return view('product::products.edit', compact('product'));
    }

    public function update(UpdateProductRequest $request, Product $product)
    {
        $productUpdate = $request->except(['document', 'units', 'units_submitted']);
        $hasUnitsInput = $request->has('units') || $request->boolean('units_submitted');
        $submittedUnits = $hasUnitsInput ? (array) $request->input('units', []) : null;

        $requestedQuantity = null;
        if (array_key_exists('product_quantity', $productUpdate)) {
            if ($productUpdate['product_quantity'] !== null && $productUpdate['product_quantity'] !== '') {
                $requestedQuantity = (int) $productUpdate['product_quantity'];
            }
            unset($productUpdate['product_quantity']);
        }

        if (array_key_exists('product_code', $productUpdate) && trim((string) $productUpdate['product_code']) === '') {
            $productUpdate['product_code'] = null;
        }
        if (array_key_exists('product_barcode', $productUpdate) && trim((string) $productUpdate['product_barcode']) === '') {
            $productUpdate['product_barcode'] = null;
        }
        if (!isset($productUpdate['product_is_discount'])) {
            $productUpdate['product_is_discount'] = 0;
        }
        if (!isset($productUpdate['product_discount_percentage'])) {
            $productUpdate['product_discount_percentage'] = 0;
        }
        if (!isset($productUpdate['product_discount_amount'])) {
            $productUpdate['product_discount_amount'] = 0;
        }
        if ($productUpdate['product_discount_percentage'] > 0 && $productUpdate['product_discount_amount'] > 0) {
            $productUpdate['product_discount_amount'] = 0;
        }

        DB::transaction(function () use ($product, $productUpdate, $requestedQuantity, $submittedUnits, $request): void {
            $product->update($productUpdate);

            if ($submittedUnits !== null) {
                $this->productUnitService->syncUnitsForProduct($product->fresh(), $submittedUnits);
            }

            if ($requestedQuantity !== null && $requestedQuantity !== (int) $product->product_quantity) {
                $this->stockService->setTo(
                    product: $product,
                    targetQuantity: $requestedQuantity,
                    type: StockMovement::TYPE_ADJUSTMENT,
                    reference: $product,
                    note: 'Điều chỉnh tồn kho khi cập nhật sản phẩm',
                    unitCostVnd: (int) round($product->product_cost),
                    userId: $request->user()?->id
                );
            }
        });

        if ($request->has('document')) {
            if (count($product->getMedia('images')) > 0) {
                foreach ($product->getMedia('images') as $media) {
                    if (!in_array($media->file_name, $request->input('document', []))) {
                        $media->delete();
                    }
                }
            }

            $media = $product->getMedia('images')->pluck('file_name')->toArray();

            foreach ($request->input('document', []) as $file) {
                if (count($media) === 0 || !in_array($file, $media)) {
                    $product->addMedia(Storage::path('temp/dropzone/' . $file))->toMediaCollection('images');
                }
            }
        }

        toast('Đã cập nhật sản phẩm!', 'info');

        return redirect()->route('products.index');
    }

    public function destroy(Product $product)
    {
        abort_if(Gate::denies('delete_products'), 403);

        $product->delete();

        toast('Đã xóa sản phẩm!', 'warning');

        return redirect()->route('products.index');
    }
}
