<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Sale\Services\PosCatalogService;

class PosCatalogController extends Controller
{
    public function __construct(
        private readonly PosCatalogService $catalogService
    ) {
    }

    public function products(): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        return response()->json([
            'data' => $this->catalogService->getProducts(),
        ]);
    }

    public function categories(): JsonResponse
    {
        abort_if(Gate::denies('create_pos_sales'), 403);

        return response()->json([
            'data' => $this->catalogService->getCategories(),
        ]);
    }
}
