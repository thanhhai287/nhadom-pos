<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Http\Requests\CancelOnlineOrderRequest;
use Modules\Sale\Http\Requests\CompleteOnlineOrderRequest;
use Modules\Sale\Services\OnlineOrderService;

class OnlineOrderController extends Controller
{
    public function __construct(
        private readonly OnlineOrderService $onlineOrderService
    ) {
    }

    public function index(Request $request): Renderable
    {
        abort_if(Gate::denies('access_online_orders'), 403);

        $statusFilter = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));

        $baseQuery = Sale::query()->where('channel', Sale::CHANNEL_ONLINE);

        $statusCounts = [
            'all' => (clone $baseQuery)->count(),
            Sale::STATUS_PENDING => (clone $baseQuery)->where('status', Sale::STATUS_PENDING)->count(),
            Sale::STATUS_CONFIRMED => (clone $baseQuery)->where('status', Sale::STATUS_CONFIRMED)->count(),
            Sale::STATUS_COMPLETED => (clone $baseQuery)->where('status', Sale::STATUS_COMPLETED)->count(),
            Sale::STATUS_CANCELLED => (clone $baseQuery)->where('status', Sale::STATUS_CANCELLED)->count(),
        ];

        $eagerRelations = ['saleDetails', 'shippingProvince', 'shippingWard'];
        if (Schema::hasTable('shipments') && method_exists(Sale::class, 'latestShipment')) {
            $eagerRelations[] = 'latestShipment';
        }

        $ordersQuery = Sale::query()
            ->with($eagerRelations)
            ->where('channel', Sale::CHANNEL_ONLINE);

        if (in_array($statusFilter, [
            Sale::STATUS_PENDING,
            Sale::STATUS_CONFIRMED,
            Sale::STATUS_COMPLETED,
            Sale::STATUS_CANCELLED,
        ], true)) {
            $ordersQuery->where('status', $statusFilter);
        }

        if ($search !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $ordersQuery->where(static function ($sub) use ($escaped): void {
                $sub->where('reference', 'like', $escaped)
                    ->orWhere('shipping_receiver_name', 'like', $escaped)
                    ->orWhere('shipping_receiver_phone', 'like', $escaped)
                    ->orWhere('customer_name', 'like', $escaped);
            });
        }

        $orders = $ordersQuery
            ->orderByRaw("CASE WHEN status = 'Pending' THEN 0 WHEN status = 'Confirmed' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('sale::online-orders.index', compact(
            'orders',
            'statusCounts',
            'statusFilter',
            'search'
        ));
    }

    public function show(Sale $sale): Renderable
    {
        abort_if(Gate::denies('access_online_orders'), 403);
        abort_if((string) $sale->channel !== Sale::CHANNEL_ONLINE, 404);

        $relations = ['saleDetails', 'salePayments', 'shippingProvince', 'shippingWard', 'user'];
        if (Schema::hasTable('shipments') && method_exists(Sale::class, 'shipments')) {
            $relations[] = 'shipments.cashVoucher';
            $relations[] = 'shipments.feeVoucher';
        }
        $sale->load($relations);

        return view('sale::online-orders.show', compact('sale'));
    }

    public function confirm(Request $request, Sale $sale): RedirectResponse
    {
        abort_if(Gate::denies('manage_online_orders'), 403);

        $confirmed = $this->onlineOrderService->confirmOrder($sale, $request->user());
        toast('Đã xác nhận đơn ' . $confirmed->reference . ' và trừ tồn kho!', 'success');

        return redirect()->back();
    }

    public function cancel(CancelOnlineOrderRequest $request, Sale $sale): RedirectResponse
    {
        $cancelled = $this->onlineOrderService->cancelOrder(
            $sale,
            $request->validated('reason'),
            $request->user()
        );
        toast('Đã hủy đơn đặt hàng ' . $cancelled->reference . '.', 'warning');

        return redirect()->back();
    }

    public function complete(CompleteOnlineOrderRequest $request, Sale $sale): RedirectResponse
    {
        $completed = $this->onlineOrderService->completeOrder(
            $sale,
            $request->validated(),
            $request->user()
        );
        toast('Đã hoàn thành đơn đặt hàng ' . $completed->reference . '!', 'success');

        return redirect()->back();
    }
}
