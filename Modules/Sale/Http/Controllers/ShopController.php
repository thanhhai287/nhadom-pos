<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\People\Entities\Province;
use Modules\People\Entities\Ward;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Http\Requests\StoreOnlineOrderRequest;
use Modules\Sale\Services\OnlineOrderService;

class ShopController extends Controller
{
    /** Public storefront page size: the catalogue is public and must not be loaded unbounded. */
    private const PRODUCTS_PER_PAGE = 48;

    public function __construct(
        private readonly OnlineOrderService $onlineOrderService
    ) {
    }

    public function index(Request $request): Renderable
    {
        $storeInfo = $this->resolveStoreInfo();
        $search = trim((string) $request->query('q', ''));
        $categoryId = $request->filled('category_id') ? (int) $request->query('category_id') : null;

        $categories = Category::query()
            ->whereHas('products', static function ($q): void {
                $q->where('is_online', true);
            })
            ->orderBy('category_name')
            ->get(['id', 'category_name']);

        $productsQuery = Product::query()
            ->with(['category:id,category_name', 'units', 'activeVariants', 'media'])
            ->where('is_online', true);

        if ($categoryId !== null && $categoryId > 0) {
            $productsQuery->where('category_id', $categoryId);
        }

        if ($search !== '') {
            $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $productsQuery->where(static function ($sub) use ($escaped): void {
                $sub->where('product_name', 'like', $escaped)
                    ->orWhere('product_code', 'like', $escaped)
                    ->orWhere('product_barcode', 'like', $escaped);
            });
        }

        $products = $productsQuery
            ->orderBy('product_name')
            ->orderBy('id')
            ->paginate(self::PRODUCTS_PER_PAGE)
            ->withQueryString();

        $catalogPayload = $products->getCollection()->map(static function (Product $product): array {
            $baseRetail = (int) round($product->product_price);
            $effectivePrice = $product->getEffectivePrice();
            $imageUrl = $product->getFirstMediaUrl('images');

            $units = $product->units->map(static fn ($unit): array => [
                'id' => (int) $unit->id,
                'unit_name' => (string) $unit->unit_name,
                'ratio' => max(1, (int) $unit->ratio),
                'price' => $product->getEffectivePriceForUnit($unit),
                'base_price' => (int) round($unit->price),
            ])->values()->all();

            $variants = $product->activeVariants->map(static fn ($variant): array => [
                'id' => (int) $variant->id,
                'sku' => (string) $variant->sku,
                'variant_label' => (string) $variant->variant_label,
                'price' => $variant->getEffectivePrice($product, null),
                'base_price' => (int) round($variant->price),
                'quantity' => (int) $variant->quantity,
            ])->values()->all();

            return [
                'id' => (int) $product->id,
                'category_id' => (int) ($product->category_id ?? 0),
                'category_name' => (string) ($product->category?->category_name ?? 'Khác'),
                'product_name' => (string) $product->product_name,
                'product_code' => (string) ($product->product_code ?? ''),
                'product_unit' => (string) ($product->product_unit ?: 'Cái'),
                'base_price' => $baseRetail,
                'effective_price' => $effectivePrice,
                'has_discount' => $effectivePrice < $baseRetail,
                'image_url' => $imageUrl ?: asset('images/fallback_product_image.png'),
                'quantity' => (int) ($product->product_quantity ?? 0),
                'units' => $units,
                'variants' => $variants,
            ];
        })->values()->all();

        $provinces = Province::query()
            ->orderBy('name')
            ->get(['code', 'name']);

        return view('sale::shop.index', [
            'storeInfo' => $storeInfo,
            'categories' => $categories,
            'products' => $products,
            'catalogPayload' => $catalogPayload,
            'provinces' => $provinces,
            'search' => $search,
            'selectedCategoryId' => $categoryId,
        ]);
    }

    public function wards(Request $request): JsonResponse
    {
        $provinceCode = trim((string) $request->query('province_code', ''));
        if ($provinceCode === '') {
            return response()->json(['wards' => []]);
        }

        $wards = Ward::query()
            ->where('province_code', $provinceCode)
            ->orderBy('name')
            ->get(['code', 'name', 'province_code']);

        return response()->json([
            'wards' => $wards,
        ]);
    }

    public function storeOrder(StoreOnlineOrderRequest $request): JsonResponse|RedirectResponse
    {
        $sale = $this->onlineOrderService->placeOrder($request->validated());
        $redirectUrl = route('shop.orders.show', ['public_token' => $sale->public_order_token]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đặt hàng thành công!',
                'redirect_url' => $redirectUrl,
                'order' => [
                    'id' => (int) $sale->id,
                    'reference' => (string) $sale->reference,
                    'public_order_token' => (string) $sale->public_order_token,
                    'channel' => (string) $sale->channel,
                    'status' => (string) $sale->status,
                    'payment_method' => (string) $sale->payment_method,
                    'total_amount' => (int) round($sale->total_amount),
                ],
            ], 201);
        }

        return redirect()->to($redirectUrl);
    }

    public function orderSuccess(string $public_token): Renderable
    {
        $cleanToken = trim($public_token);
        abort_if($cleanToken === '', 404);

        $sale = Sale::query()
            ->with(['saleDetails', 'shippingProvince', 'shippingWard'])
            ->where('channel', Sale::CHANNEL_ONLINE)
            ->where('public_order_token', $cleanToken)
            ->firstOrFail();

        $storeInfo = $this->resolveStoreInfo();
        $totalVnd = (int) round($sale->total_amount);
        $dueVnd = max(0, (int) round(((int) $sale->getRawOriginal('due_amount')) / 100));
        $isCancelled = $sale->status === Sale::STATUS_CANCELLED;
        // Only ask for a transfer while the order is still open and something is actually owed:
        // never show a payment QR for a cancelled or already-paid order.
        $isVietQr = strtolower((string) $sale->payment_method) === 'bank transfer'
            && !$isCancelled
            && $dueVnd > 0;
        $transferMemo = (string) ($sale->payment_ref ?: $sale->reference);
        $vietQrUrl = $isVietQr ? vietqr_image_url($dueVnd, $transferMemo) : null;

        return view('sale::shop.order-success', [
            'sale' => $sale,
            'storeInfo' => $storeInfo,
            'totalVnd' => $totalVnd,
            'transferAmountVnd' => $dueVnd,
            'isCancelled' => $isCancelled,
            'isVietQr' => $isVietQr,
            'transferMemo' => $transferMemo,
            'vietQrUrl' => $vietQrUrl,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveStoreInfo(): array
    {
        $s = settings();
        $rawName = trim((string) ($s->company_name ?? ''));
        $storeName = ($rawName !== '' && strcasecmp($rawName, 'Triangle POS') !== 0)
            ? $rawName
            : 'Nha Dom POS';

        $rawAddress = trim((string) ($s->company_address ?? ''));
        $storeAddress = ($rawAddress !== '' && strcasecmp($rawAddress, 'Tangail, Bangladesh') !== 0)
            ? $rawAddress
            : '';

        $rawPhone = trim((string) ($s->company_phone ?? ''));
        $storePhone = ($rawPhone !== '' && $rawPhone !== '012345678901')
            ? $rawPhone
            : '';

        return [
            'name' => $storeName,
            'phone' => $storePhone,
            'address' => $storeAddress,
            'description' => sprintf(
                'Đặt hàng trực tuyến nhanh chóng tại %s — sản phẩm chính hãng, giá niêm yết minh bạch, hỗ trợ thanh toán COD và chuyển khoản VietQR.',
                $storeName
            ),
            'og_image' => asset('images/pwa/icon-512x512.png'),
            'vietqr_enabled' => (bool) ($s->vietqr_enabled ?? true),
            'bank_bin' => (string) ($s->bank_bin ?? ''),
            'bank_short_name' => (string) ($s->bank_short_name ?? ''),
            'bank_account_no' => (string) ($s->bank_account_no ?? ''),
            'bank_account_name' => (string) ($s->bank_account_name ?? ''),
        ];
    }
}
