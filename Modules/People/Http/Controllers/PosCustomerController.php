<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Province;
use Modules\People\Entities\Ward;
use Modules\People\Http\Requests\StorePosCustomerRequest;
use Modules\People\Services\CustomerService;

class PosCustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $customerService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        abort_if(
            !Gate::any(['create_pos_sales', 'access_customers', 'create_customers']),
            403
        );

        $query = (string) $request->query('q', '');
        $customers = $this->customerService->searchForPos($query, 20);

        return response()->json([
            'data' => $customers,
        ]);
    }

    public function store(StorePosCustomerRequest $request): JsonResponse
    {
        abort_if(
            !Gate::any(['create_pos_sales', 'create_customers']),
            403
        );

        $customer = $this->customerService->createCustomer($request->validated());

        return response()->json([
            'data' => $this->customerService->formatForPos($customer),
        ], 201);
    }

    public function provinces(): JsonResponse
    {
        abort_if(
            !Gate::any([
                'create_pos_sales',
                'access_customers',
                'create_customers',
                'edit_customers',
                'access_suppliers',
                'create_suppliers',
                'edit_suppliers',
            ]),
            403
        );

        $provinces = Province::query()
            ->orderBy('name')
            ->get(['code', 'name', 'type'])
            ->map(static fn (Province $p) => [
                'code' => $p->code,
                'name' => $p->name,
                'type' => $p->type,
            ])
            ->values()
            ->all();

        return response()->json([
            'data' => $provinces,
        ]);
    }

    public function wards(string $code): JsonResponse
    {
        abort_if(
            !Gate::any([
                'create_pos_sales',
                'access_customers',
                'create_customers',
                'edit_customers',
                'access_suppliers',
                'create_suppliers',
                'edit_suppliers',
            ]),
            403
        );

        $province = Province::query()->findOrFail($code);

        $wards = Ward::query()
            ->where('province_code', $province->code)
            ->orderBy('name')
            ->get(['code', 'province_code', 'name', 'type'])
            ->map(static fn (Ward $w) => [
                'code' => $w->code,
                'province_code' => $w->province_code,
                'name' => $w->name,
                'type' => $w->type,
            ])
            ->values()
            ->all();

        return response()->json([
            'data' => $wards,
        ]);
    }
}
