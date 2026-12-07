<?php

namespace Modules\Product\Http\Controllers;

use Modules\Product\DataTables\ProductDataTable;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Modules\Product\Entities\Product;
use Modules\Product\Http\Requests\StoreProductRequest;
use Modules\Product\Http\Requests\UpdateProductRequest;
use Modules\Upload\Entities\Upload;

class ProductController extends Controller
{

    public function index(ProductDataTable $dataTable) {
        abort_if(Gate::denies('access_products'), 403);

        return $dataTable->render('product::products.index');
    }


    public function create() {
        abort_if(Gate::denies('create_products'), 403);

        return view('product::products.create');
    }


    public function store(StoreProductRequest $request) {
        $payload = $request->except('document');
        $payload['product_quantity'] = $payload['product_quantity'] ?? 0;
        $payload['product_stock_alert'] = $payload['product_stock_alert'] ?? 0;
        if (array_key_exists('product_code', $payload) && trim((string) $payload['product_code']) === '') {
            $payload['product_code'] = null;
        }
        if (array_key_exists('product_barcode', $payload) && trim((string) $payload['product_barcode']) === '') {
            $payload['product_barcode'] = null;
        }

        $product = Product::create($payload);

        if ($request->has('document')) {
            foreach ($request->input('document', []) as $file) {
                $product->addMedia(Storage::path('temp/dropzone/' . $file))->toMediaCollection('images');
            }
        }

        toast('Product Created!', 'success');

        return redirect()->route('products.index');
    }


    public function show(Product $product) {
        abort_if(Gate::denies('show_products'), 403);

        return view('product::products.show', compact('product'));
    }


    public function edit(Product $product) {
        abort_if(Gate::denies('edit_products'), 403);

        return view('product::products.edit', compact('product'));
    }


    public function update(UpdateProductRequest $request, Product $product) {
        $productUpdate = $request->except('document');
        if (array_key_exists('product_code', $productUpdate) && trim((string) $productUpdate['product_code']) === '') {
            $productUpdate['product_code'] = null;
        }
        if (array_key_exists('product_barcode', $productUpdate) && trim((string) $productUpdate['product_barcode']) === '') {
            $productUpdate['product_barcode'] = null;
        }
        if (!isset($productUpdate["product_is_discount"])) $productUpdate["product_is_discount"] = 0;
        if (!isset($productUpdate["product_discount_percentage"])) $productUpdate["product_discount_percentage"] = 0;
        if (!isset($productUpdate["product_discount_amount"])) $productUpdate["product_discount_amount"] = 0;
        if ($productUpdate["product_discount_percentage"] > 0 && $productUpdate["product_discount_amount"] > 0) $productUpdate["product_discount_amount"] = 0;
        $product->update($productUpdate);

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

        toast('Product Updated!', 'info');

        return redirect()->route('products.index');
    }


    public function destroy(Product $product) {
        abort_if(Gate::denies('delete_products'), 403);

        $product->delete();

        toast('Product Deleted!', 'warning');

        return redirect()->route('products.index');
    }
}
