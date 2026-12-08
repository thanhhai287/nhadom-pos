<?php

namespace Modules\Product\Http\Controllers;

use Illuminate\Http\Request;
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
use Modules\Product\Services\ProductVariantService;
use Modules\Product\Services\StockService;
use Modules\Upload\Support\DropzoneFile;

class ProductController extends Controller
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly ProductUnitService $productUnitService,
        private readonly ProductVariantService $productVariantService
    ) {
    }

    public function index(ProductDataTable $dataTable)
    {
        abort_if(Gate::denies('access_products'), 403);

        $categories = \Modules\Product\Entities\Category::query()
            ->orderBy('category_name')
            ->get(['id', 'category_name']);

        $stockCounts = [
            'all' => Product::without(['media'])->count(),
            'low' => Product::without(['media'])
                ->where('product_quantity', '>', 0)
                ->whereColumn('product_quantity', '<=', 'product_stock_alert')
                ->count(),
            'out' => Product::without(['media'])
                ->where('product_quantity', '<=', 0)
                ->count(),
        ];

        return $dataTable->render('product::products.index', compact('categories', 'stockCounts'));
    }

    public function create()
    {
        abort_if(Gate::denies('create_products'), 403);

        return view('product::products.create');
    }

    public function store(StoreProductRequest $request)
    {
        // Chỉ lấy các trường đã qua FormRequest (Product dùng $guarded = []): khoá lạ như id, created_at,
        // product_discount_* (khi tạo) hay cột không tồn tại không được lọt vào create()/update().
        $payload = collect($request->validated())->except([
            'document',
            'units',
            'units_submitted',
            'variants_submitted',
            'has_variants',
            'auto_generate_variants',
            'variant_attributes',
            'variants',
        ])->all();

        $hasUnitsInput = $request->has('units') || $request->boolean('units_submitted');
        $submittedUnits = $hasUnitsInput ? (array) $request->input('units', []) : null;

        $hasVariantsInput = $request->has('variants')
            || $request->has('variant_attributes')
            || $request->boolean('variants_submitted');
        $variantsEnabled = $request->has('has_variants')
            ? $request->boolean('has_variants')
            : (!empty($request->input('variants')) || !empty($request->input('variant_attributes')));

        $submittedAttributes = $variantsEnabled ? (array) $request->input('variant_attributes', []) : [];
        $submittedVariants = $variantsEnabled ? (array) $request->input('variants', []) : [];
        $autoGenerate = $request->boolean('auto_generate_variants');

        $initialQuantity = (int) ($payload['product_quantity'] ?? 0);
        $payload['product_quantity'] = 0;
        $payload['product_stock_alert'] = $payload['product_stock_alert'] ?? 0;

        if (array_key_exists('product_code', $payload) && trim((string) $payload['product_code']) === '') {
            $payload['product_code'] = null;
        }
        if (array_key_exists('product_barcode', $payload) && trim((string) $payload['product_barcode']) === '') {
            $payload['product_barcode'] = null;
        }
        if (array_key_exists('tax_industry_group_id', $payload) && ($payload['tax_industry_group_id'] === '' || $payload['tax_industry_group_id'] === null)) {
            $payload['tax_industry_group_id'] = null;
        }
        if (!isset($payload['product_unit']) || trim((string) $payload['product_unit']) === '') {
            $payload['product_unit'] = 'Cái';
        }
        $payload['is_online'] = $request->boolean('is_online');
        if (Gate::denies('view_cost_and_profit')) {
            $payload['product_cost'] = 0;
        }

        $product = DB::transaction(function () use (
            $payload,
            $initialQuantity,
            $submittedUnits,
            $hasVariantsInput,
            $variantsEnabled,
            $submittedAttributes,
            $submittedVariants,
            $autoGenerate,
            $request
        ): Product {
            $created = Product::create($payload);

            if ($submittedUnits !== null) {
                $this->productUnitService->syncUnitsForProduct($created, $submittedUnits);
            }

            if ($hasVariantsInput && $variantsEnabled && (!empty($submittedVariants) || (!empty($submittedAttributes) && $autoGenerate))) {
                $this->productVariantService->syncVariantsForProduct(
                    product: $created,
                    submittedAttributes: $submittedAttributes,
                    submittedVariants: $submittedVariants,
                    userId: $request->user()?->id,
                    autoGenerateWhenVariantsEmpty: $autoGenerate
                );
            } elseif ($initialQuantity !== 0) {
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

            return $created->fresh();
        });

        if ($request->has('document')) {
            $this->attachDropzoneImages($product, (array) $request->input('document', []));
        }

        toast('Đã tạo sản phẩm thành công!', 'success');

        return redirect()->route('products.index');
    }

    public function show(Product $product)
    {
        abort_if(Gate::denies('show_products'), 403);

        $product->load(['units', 'productAttributes.values', 'variants']);

        return view('product::products.show', compact('product'));
    }

    public function edit(Product $product)
    {
        abort_if(Gate::denies('edit_products'), 403);

        $product->load(['units', 'productAttributes.values', 'variants']);

        return view('product::products.edit', compact('product'));
    }

    public function update(UpdateProductRequest $request, Product $product)
    {
        // Chỉ lấy các trường đã qua FormRequest (Product dùng $guarded = []): khoá lạ như id, created_at,
        // product_discount_* (khi tạo) hay cột không tồn tại không được lọt vào create()/update().
        $productUpdate = collect($request->validated())->except([
            'document',
            'units',
            'units_submitted',
            'variants_submitted',
            'has_variants',
            'auto_generate_variants',
            'variant_attributes',
            'variants',
        ])->all();

        $hasUnitsInput = $request->has('units') || $request->boolean('units_submitted');
        $submittedUnits = $hasUnitsInput ? (array) $request->input('units', []) : null;

        $hasVariantsInput = $request->has('variants')
            || $request->has('variant_attributes')
            || $request->boolean('variants_submitted');
        $variantsEnabled = $request->has('has_variants')
            ? $request->boolean('has_variants')
            : (!empty($request->input('variants')) || !empty($request->input('variant_attributes')));

        $submittedAttributes = $variantsEnabled ? (array) $request->input('variant_attributes', []) : [];
        $submittedVariants = $variantsEnabled ? (array) $request->input('variants', []) : [];
        $autoGenerate = $request->boolean('auto_generate_variants');

        // Stock is never changed from the product edit form: a quantity rendered at page load is stale as soon
        // as any sale/purchase happens, and writing it back would erase those movements. Stock changes go through
        // adjustments, stocktakes, write-offs and documents (all via StockService).
        unset($productUpdate['product_quantity']);

        if (array_key_exists('product_code', $productUpdate) && trim((string) $productUpdate['product_code']) === '') {
            $productUpdate['product_code'] = null;
        }
        if (array_key_exists('product_barcode', $productUpdate) && trim((string) $productUpdate['product_barcode']) === '') {
            $productUpdate['product_barcode'] = null;
        }
        if (array_key_exists('tax_industry_group_id', $productUpdate) && ($productUpdate['tax_industry_group_id'] === '' || $productUpdate['tax_industry_group_id'] === null)) {
            $productUpdate['tax_industry_group_id'] = null;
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
        if ($request->has('is_online')) {
            $productUpdate['is_online'] = $request->boolean('is_online');
        }
        if (Gate::denies('view_cost_and_profit')) {
            unset($productUpdate['product_cost']);
        }

        DB::transaction(function () use (
            $product,
            $productUpdate,
            $submittedUnits,
            $hasVariantsInput,
            $variantsEnabled,
            $submittedAttributes,
            $submittedVariants,
            $autoGenerate,
            $request
        ): void {
            $product->update($productUpdate);

            if ($submittedUnits !== null) {
                $this->productUnitService->syncUnitsForProduct($product->fresh(), $submittedUnits);
            }

            if ($hasVariantsInput) {
                $this->productVariantService->syncVariantsForProduct(
                    product: $product->fresh(),
                    submittedAttributes: $variantsEnabled ? $submittedAttributes : [],
                    submittedVariants: $variantsEnabled ? $submittedVariants : [],
                    userId: $request->user()?->id,
                    autoGenerateWhenVariantsEmpty: $variantsEnabled && $autoGenerate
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

            $newFiles = array_filter(
                (array) $request->input('document', []),
                fn ($file) => !in_array($file, $media, true)
            );

            $this->attachDropzoneImages($product, $newFiles);
        }

        toast('Đã cập nhật sản phẩm!', 'info');

        return redirect()->route('products.index');
    }

    public function destroy(Product $product)
    {
        abort_if(Gate::denies('delete_products'), 403);

        if ($product->hasTransactionHistory()) {
            toast(
                sprintf(
                    'Không thể xóa "%s" vì sản phẩm đã có lịch sử kho hoặc chứng từ (thẻ kho, bán, nhập, trả, kiểm kho...). Hãy tắt bán trên cửa hàng hoặc đổi tên thành "Ngừng kinh doanh" thay vì xóa.',
                    $product->product_name
                ),
                'error'
            );

            return redirect()->route('products.index');
        }

        $product->delete();

        toast('Đã xóa sản phẩm!', 'warning');

        return redirect()->route('products.index');
    }

    public function toggleOnline(Request $request, Product $product)
    {
        abort_if(Gate::denies('edit_products'), 403);

        $product->is_online = !(bool) ($product->is_online ?? false);
        $product->save();

        \Modules\Sale\Services\PosCatalogService::clearProductsCache();

        $message = $product->is_online
            ? sprintf('Đã bật bán "%s" trên cửa hàng online (/shop)!', $product->product_name)
            : sprintf('Đã tắt hiển thị "%s" trên cửa hàng online (/shop).', $product->product_name);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'product_id' => (int) $product->id,
                'is_online' => (bool) $product->is_online,
            ]);
        }

        toast($message, 'success');

        return redirect()->back();
    }

    /**
     * Gắn ảnh đã tải lên qua Dropzone vào sản phẩm.
     *
     * Chỉ chấp nhận tên file do server sinh ra trong thư mục tạm (DropzoneFile);
     * tên lạ hoặc path traversal bị bỏ qua để không thể gắn/xóa file tùy ý trên server.
     */
    private function attachDropzoneImages(Product $product, array $fileNames): void
    {
        foreach (array_unique($fileNames) as $fileName) {
            $path = DropzoneFile::existingPath($fileName);

            if ($path === null) {
                continue;
            }

            $product->addMedia($path)->toMediaCollection('images');
        }
    }
}
