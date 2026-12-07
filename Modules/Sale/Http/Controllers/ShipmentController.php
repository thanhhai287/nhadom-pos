<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Milon\Barcode\Facades\DNS1DFacade;
use Milon\Barcode\Facades\DNS2DFacade;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\Shipment;
use Modules\Sale\Http\Requests\CancelShipmentRequest;
use Modules\Sale\Http\Requests\QuoteShipmentRequest;
use Modules\Sale\Http\Requests\ReconcileShipmentCodRequest;
use Modules\Sale\Http\Requests\StoreShipmentRequest;
use Modules\Sale\Http\Requests\SyncShipmentRequest;
use Modules\Sale\Services\ShippingService;

class ShipmentController extends Controller
{
    private const ALLOWED_LABEL_SIZES = ['a6', 'k80'];

    public function __construct(
        private readonly ShippingService $shippingService
    ) {
    }

    public function index(Request $request): Renderable
    {
        abort_if(Gate::denies('access_shipments'), 403);

        $statusFilter = trim((string) $request->query('status', ''));
        $providerFilter = strtolower(trim((string) $request->query('provider', '')));
        $codStatusFilter = strtolower(trim((string) $request->query('cod_status', '')));
        $search = trim((string) $request->query('q', ''));

        $baseQuery = Shipment::query();

        $statusCounts = [
            'all' => (clone $baseQuery)->count(),
            Shipment::STATUS_READY_TO_PICK => (clone $baseQuery)
                ->whereIn('status', [Shipment::STATUS_PENDING, Shipment::STATUS_READY_TO_PICK, Shipment::STATUS_PICKING])
                ->count(),
            Shipment::STATUS_DELIVERING => (clone $baseQuery)->where('status', Shipment::STATUS_DELIVERING)->count(),
            Shipment::STATUS_DELIVERED => (clone $baseQuery)->where('status', Shipment::STATUS_DELIVERED)->count(),
            'unreconciled_cod' => (clone $baseQuery)
                ->where('status', Shipment::STATUS_DELIVERED)
                ->whereNull('cod_reconciled_at')
                ->where('cod_amount', '>', 0)
                ->count(),
            Shipment::STATUS_CANCELLED => (clone $baseQuery)
                ->whereIn('status', [Shipment::STATUS_CANCELLED, Shipment::STATUS_RETURN, Shipment::STATUS_RETURNED])
                ->count(),
        ];

        $unreconciledCodCents = (int) (clone $baseQuery)
            ->where('status', Shipment::STATUS_DELIVERED)
            ->whereNull('cod_reconciled_at')
            ->where('cod_amount', '>', 0)
            ->sum('cod_amount');
        $unreconciledCodVnd = (int) round($unreconciledCodCents / 100);

        $query = Shipment::query()->with(['sale', 'cashVoucher', 'feeVoucher']);

        if ($statusFilter === 'unreconciled_cod') {
            $query->where('status', Shipment::STATUS_DELIVERED)
                ->whereNull('cod_reconciled_at')
                ->where('cod_amount', '>', 0);
        } elseif ($statusFilter === Shipment::STATUS_READY_TO_PICK) {
            $query->whereIn('status', [
                Shipment::STATUS_PENDING,
                Shipment::STATUS_READY_TO_PICK,
                Shipment::STATUS_PICKING,
            ]);
        } elseif ($statusFilter === Shipment::STATUS_CANCELLED) {
            $query->whereIn('status', [
                Shipment::STATUS_CANCELLED,
                Shipment::STATUS_RETURN,
                Shipment::STATUS_RETURNED,
            ]);
        } elseif (array_key_exists($statusFilter, Shipment::STATUS_LABELS)) {
            $query->where('status', $statusFilter);
        }

        if (in_array($providerFilter, [Shipment::PROVIDER_GHN, Shipment::PROVIDER_GHTK], true)) {
            $query->where('provider', $providerFilter);
        }

        if ($codStatusFilter === 'unreconciled') {
            $query->whereNull('cod_reconciled_at')->where('cod_amount', '>', 0);
        } elseif ($codStatusFilter === 'reconciled') {
            $query->whereNotNull('cod_reconciled_at');
        } elseif ($codStatusFilter === 'no_cod') {
            $query->where('cod_amount', '<=', 0);
        }

        if ($search !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(static function ($sub) use ($escaped): void {
                $sub->where('tracking_code', 'like', $escaped)
                    ->orWhere('receiver_name', 'like', $escaped)
                    ->orWhere('receiver_phone', 'like', $escaped)
                    ->orWhereHas('sale', static function ($saleSub) use ($escaped): void {
                        $saleSub->where('reference', 'like', $escaped);
                    });
            });
        }

        $shipments = $query
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $cashAccounts = Schema::hasTable('cash_accounts')
            ? CashAccount::query()->where('is_active', true)->orderBy('id')->get()
            : collect();

        $providerStatuses = $this->shippingService->providerStatuses();

        return view('sale::shipments.index', compact(
            'shipments',
            'statusCounts',
            'unreconciledCodVnd',
            'statusFilter',
            'providerFilter',
            'codStatusFilter',
            'search',
            'cashAccounts',
            'providerStatuses'
        ));
    }

    public function quote(QuoteShipmentRequest $request, ?Sale $sale = null): JsonResponse|RedirectResponse
    {
        abort_if(Gate::denies('manage_shipments'), 403);

        $validated = $request->validated();

        if ($sale === null || !$sale->exists) {
            $saleId = (int) ($validated['sale_id'] ?? 0);
            if ($saleId <= 0) {
                throw ValidationException::withMessages([
                    'sale_id' => ['Vui lòng chọn đơn hàng cần báo phí vận chuyển.'],
                ]);
            }
            $sale = Sale::query()->findOrFail($saleId);
        }

        $quote = $this->shippingService->quoteForSale($sale, $validated);

        if (!$quote->success) {
            $errMsg = $quote->errorMessage ?: 'Không thể lấy báo phí vận chuyển.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $errMsg,
                    'errors' => [
                        'shipping' => [$errMsg],
                    ],
                ], 422);
            }

            toast($errMsg, 'error');

            return redirect()->back()->withErrors(['shipping' => $errMsg])->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'provider' => $quote->provider,
                'shipping_fee' => $quote->shippingFeeVnd,
                'formatted_fee' => format_currency($quote->shippingFeeVnd),
                'service_name' => $quote->serviceName,
                'expected_delivery_time' => $quote->expectedDeliveryTime,
            ]);
        }

        toast(
            sprintf('Báo phí %s: %s', strtoupper($quote->provider), format_currency($quote->shippingFeeVnd)),
            'info'
        );

        return redirect()->back()
            ->with('shipping_quote', [
                'sale_id' => $sale->id,
                'provider' => $quote->provider,
                'shipping_fee' => $quote->shippingFeeVnd,
                'formatted_fee' => format_currency($quote->shippingFeeVnd),
                'service_name' => $quote->serviceName,
                'expected_delivery_time' => $quote->expectedDeliveryTime,
            ])
            ->withInput();
    }

    public function store(StoreShipmentRequest $request, Sale $sale): JsonResponse|RedirectResponse
    {
        abort_if(Gate::denies('manage_shipments'), 403);

        $shipment = $this->shippingService->createShipmentForSale(
            $sale,
            $request->validated(),
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đã tạo vận đơn thành công.',
                'shipment' => [
                    'id' => $shipment->id,
                    'sale_id' => $shipment->sale_id,
                    'provider' => $shipment->provider,
                    'tracking_code' => $shipment->tracking_code,
                    'status' => $shipment->status,
                    'status_label_vi' => $shipment->status_label_vi,
                    'fee_payer' => $shipment->fee_payer,
                    'shipping_fee' => (int) round((float) $shipment->shipping_fee),
                    'cod_amount' => (int) round((float) $shipment->cod_amount),
                ],
            ], 201);
        }

        toast(
            sprintf('Đã tạo vận đơn %s (%s)!', $shipment->tracking_code, $shipment->provider_short_label),
            'success'
        );

        return redirect()->back();
    }

    public function sync(SyncShipmentRequest $request, Shipment $shipment): JsonResponse|RedirectResponse
    {
        abort_if(Gate::denies('manage_shipments'), 403);

        $updated = $this->shippingService->syncStatus($shipment, $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đã đồng bộ trạng thái vận đơn.',
                'shipment' => [
                    'id' => $updated->id,
                    'tracking_code' => $updated->tracking_code,
                    'status' => $updated->status,
                    'status_label_vi' => $updated->status_label_vi,
                    'shipping_fee' => (int) round((float) $updated->shipping_fee),
                    'cod_amount' => (int) round((float) $updated->cod_amount),
                ],
            ]);
        }

        toast('Đã đồng bộ trạng thái vận đơn: ' . $updated->status_label_vi . '!', 'success');

        return redirect()->back();
    }

    public function cancel(CancelShipmentRequest $request, Shipment $shipment): JsonResponse|RedirectResponse
    {
        abort_if(Gate::denies('manage_shipments'), 403);

        $cancelled = $this->shippingService->cancelShipment(
            $shipment,
            $request->validated('reason'),
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đã hủy vận đơn thành công.',
                'shipment' => [
                    'id' => $cancelled->id,
                    'tracking_code' => $cancelled->tracking_code,
                    'status' => $cancelled->status,
                    'status_label_vi' => $cancelled->status_label_vi,
                ],
            ]);
        }

        toast('Đã hủy vận đơn ' . ($cancelled->tracking_code ?: ('#' . $cancelled->id)) . '.', 'warning');

        return redirect()->back();
    }

    public function label(Request $request, Shipment $shipment): Renderable
    {
        abort_if(!Gate::any(['access_shipments', 'manage_shipments']), 403);

        $shipment->load(['sale.saleDetails', 'sale.shippingProvince', 'sale.shippingWard']);
        $setting = settings();

        $requestedSize = strtolower(trim((string) ($request->query('size') ?: $request->query('paper', 'a6'))));
        $size = in_array($requestedSize, self::ALLOWED_LABEL_SIZES, true) ? $requestedSize : 'a6';
        $autoPrint = $request->boolean('autoprint');

        $codeTarget = trim((string) ($shipment->tracking_code ?: ($shipment->sale?->reference ?: ('SHP-' . $shipment->id))));

        $barcodeSvg = null;
        try {
            $raw1d = DNS1DFacade::getBarcodeSVG($codeTarget, 'C128', 1.4, 46, 'black', false);
            $barcodeSvg = trim(preg_replace('/<\?xml[^>]*\?>/i', '', (string) $raw1d) ?? (string) $raw1d);
        } catch (\Throwable) {
            $barcodeSvg = null;
        }

        $qrSvg = null;
        try {
            $raw2d = DNS2DFacade::getBarcodeSVG($codeTarget, 'QRCODE', 3, 3, 'black');
            $qrSvg = trim(preg_replace('/<\?xml[^>]*\?>/i', '', (string) $raw2d) ?? (string) $raw2d);
        } catch (\Throwable) {
            $qrSvg = null;
        }

        return view('sale::shipments.label', compact(
            'shipment',
            'setting',
            'size',
            'autoPrint',
            'codeTarget',
            'barcodeSvg',
            'qrSvg'
        ));
    }

    public function reconcileCod(ReconcileShipmentCodRequest $request, Shipment $shipment): JsonResponse|RedirectResponse
    {
        abort_if(Gate::denies('manage_shipments'), 403);

        $outcome = $this->shippingService->reconcileCod(
            $shipment,
            $request->validated(),
            $request->user()
        );

        $reconciledShipment = $outcome['shipment'];
        $reconciledSale = $outcome['sale'];
        $receiptVoucher = $outcome['receipt_voucher'];
        $feeVoucher = $outcome['fee_voucher'];

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đã đối soát thu hộ COD và ghi nhận vào Sổ quỹ.',
                'shipment_id' => $reconciledShipment->id,
                'sale_id' => $reconciledSale->id,
                'sale_status' => $reconciledSale->status,
                'payment_status' => $reconciledSale->payment_status,
                'cod_amount' => (int) round((float) $reconciledShipment->cod_amount),
                'cash_voucher_id' => $receiptVoucher?->id,
                'cash_voucher_code' => $receiptVoucher?->code,
                'fee_voucher_id' => $feeVoucher?->id,
                'fee_voucher_code' => $feeVoucher?->code,
                'cod_reconciled_at' => $reconciledShipment->cod_reconciled_at?->format('Y-m-d H:i:s'),
            ]);
        }

        $msg = sprintf(
            'Đã đối soát COD %s cho vận đơn %s%s!',
            format_currency($reconciledShipment->cod_amount),
            $reconciledShipment->tracking_code ?: ('#' . $reconciledShipment->id),
            $receiptVoucher ? (' — sinh phiếu thu ' . $receiptVoucher->code) : ''
        );
        if ($feeVoucher !== null) {
            $msg .= sprintf(' (kèm phiếu chi phí vận chuyển %s)', $feeVoucher->code);
        }

        toast($msg, 'success');

        return redirect()->back();
    }
}
