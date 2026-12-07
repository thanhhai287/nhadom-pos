<?php

namespace Modules\Product\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Product\Entities\Product;
use Modules\Product\Http\Requests\PrintBarcodeSheetRequest;
use Modules\Product\Services\BarcodeLabelService;

class BarcodeController extends Controller
{
    public function __construct(
        private readonly BarcodeLabelService $barcodeLabelService
    ) {
    }

    public function printBarcode()
    {
        abort_if(Gate::denies('print_barcodes'), 403);

        $products = Product::without(['media'])
            ->with([
                'units:id,product_id,unit_name,ratio,price,barcode',
                'activeVariants:id,product_id,sku,barcode,variant_label,price',
            ])
            ->orderBy('product_name')
            ->get([
                'id',
                'product_name',
                'product_code',
                'product_barcode',
                'product_price',
                'product_unit',
                'product_is_discount',
                'product_discount_percentage',
                'product_discount_amount',
            ]);

        $paperSizes = BarcodeLabelService::PAPER_SIZES;

        return view('product::barcode.index', compact('products', 'paperSizes'));
    }

    public function renderSheet(PrintBarcodeSheetRequest $request)
    {
        abort_if(Gate::denies('print_barcodes'), 403);

        $validated = $request->validated();
        $sheet = $this->barcodeLabelService->buildSheet(
            (array) $validated['items'],
            (int) $validated['columns'],
            (string) $validated['paper_size']
        );

        $autoPrint = $request->boolean('autoprint');

        return view('product::barcode.print', [
            'sheet' => $sheet,
            'autoPrint' => $autoPrint,
        ]);
    }
}
