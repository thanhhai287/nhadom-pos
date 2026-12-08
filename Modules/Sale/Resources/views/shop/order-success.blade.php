<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0e873f">
    <title>Đặt hàng thành công {{ $sale->reference }} — {{ $storeInfo['name'] }}</title>
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
</head>
<body class="nd-shop-body">
    <div class="nd-shop">
        <header class="nd-shop__header">
            <div class="container nd-shop__header-inner">
                <a href="{{ route('shop.index') }}" class="nd-shop__brand">
                    <span class="nd-shop__brand-icon" aria-hidden="true">
                        <i class="bi bi-shop"></i>
                    </span>
                    <span>
                        <strong class="nd-shop__brand-name">{{ $storeInfo['name'] }}</strong>
                        <small class="nd-shop__brand-sub">Chi tiết đơn đặt hàng trực tuyến</small>
                    </span>
                </a>
                <a href="{{ route('shop.index') }}" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-arrow-left mr-1" aria-hidden="true"></i> Về cửa hàng
                </a>
            </div>
        </header>

        <main class="container py-4">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="card nd-shop-order-card nd-shop-order-card--hero mb-3" data-testid="shop-order-success-card">
                        <div class="card-body p-4 text-center">
                            <div class="text-success mb-2" style="font-size: 3rem;" aria-hidden="true">
                                <i class="bi bi-check-circle-fill"></i>
                            </div>
                            <h1 class="h4 font-weight-bold text-dark">Cảm ơn Quý khách đã đặt hàng!</h1>
                            <p class="text-muted mb-3">
                                Đơn hàng của Quý khách đã được tiếp nhận. Cửa hàng sẽ liên hệ xác nhận trong thời gian sớm nhất.
                            </p>
                            <div class="d-inline-flex flex-wrap align-items-center justify-content-center" style="gap: 8px;">
                                <span class="nd-status-badge nd-status-badge--secondary" style="font-size: 0.92rem;">
                                    Mã đơn: <strong>{{ $sale->reference }}</strong>
                                </span>
                                <span class="badge badge-{{ $sale->status_badge_class }} px-3 py-2" style="font-size: 0.92rem; border-radius: 999px;">
                                    Trạng thái: {{ $sale->status_label_vi }}
                                </span>
                            </div>
                        </div>
                    </div>

                    @if($isCancelled)
                        <div class="alert alert-secondary mb-3" role="status" data-testid="shop-order-cancelled">
                            Đơn hàng này đã bị hủy. Vui lòng liên hệ cửa hàng nếu Quý khách cần hỗ trợ thêm.
                        </div>
                    @endif

                    @if($isVietQr)
                        <div class="card nd-shop-order-card nd-shop-order-card--vietqr mb-3" data-testid="shop-order-vietqr">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <span class="font-weight-bold">
                                    <i class="bi bi-qr-code-scan text-primary mr-1" aria-hidden="true"></i>
                                    Thông tin chuyển khoản VietQR
                                </span>
                                <span class="nd-status-badge nd-status-badge--primary">Quét mã tự điền số tiền</span>
                            </div>
                            <div class="card-body">
                                <div class="row align-items-center">
                                    @if($vietQrUrl)
                                        <div class="col-md-5 text-center mb-3 mb-md-0">
                                            <div class="nd-shop-vietqr-frame">
                                                <img
                                                    src="{{ $vietQrUrl }}"
                                                    alt="Mã VietQR thanh toán đơn {{ $sale->reference }}"
                                                    class="img-fluid"
                                                    style="max-width: 210px;"
                                                    data-testid="shop-order-vietqr-img"
                                                >
                                            </div>
                                        </div>
                                    @endif
                                    <div class="{{ $vietQrUrl ? 'col-md-7' : 'col-12' }}">
                                        <p class="small text-muted mb-2">
                                            Quét mã VietQR bằng ứng dụng ngân hàng để tự động điền đúng số tiền và nội dung chuyển khoản:
                                        </p>
                                        <table class="table table-sm table-borderless nd-shop-transfer-table mb-0">
                                            <tbody>
                                                @if($storeInfo['bank_short_name'] !== '' || $storeInfo['bank_bin'] !== '')
                                                    <tr>
                                                        <td class="text-muted">Ngân hàng:</td>
                                                        <td class="font-weight-bold text-right">
                                                            {{ $storeInfo['bank_short_name'] ?: $storeInfo['bank_bin'] }}
                                                        </td>
                                                    </tr>
                                                @endif
                                                @if($storeInfo['bank_account_no'] !== '')
                                                    <tr>
                                                        <td class="text-muted">Số tài khoản:</td>
                                                        <td class="font-weight-bold text-right">{{ $storeInfo['bank_account_no'] }}</td>
                                                    </tr>
                                                @endif
                                                @if($storeInfo['bank_account_name'] !== '')
                                                    <tr>
                                                        <td class="text-muted">Chủ tài khoản:</td>
                                                        <td class="font-weight-bold text-right">{{ $storeInfo['bank_account_name'] }}</td>
                                                    </tr>
                                                @endif
                                                <tr>
                                                    <td class="text-muted">Số tiền chuyển:</td>
                                                    <td class="font-weight-bold text-success text-right">{{ format_currency($transferAmountVnd) }}</td>
                                                </tr>
                                                <tr>
                                                    <td class="text-muted">Nội dung CK:</td>
                                                    <td class="font-weight-bold text-right"><code>{{ $transferMemo }}</code></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="card nd-shop-order-card mb-3">
                        <div class="card-header font-weight-bold">
                            <i class="bi bi-geo-alt text-primary mr-1" aria-hidden="true"></i> Thông tin người nhận
                        </div>
                        <div class="card-body">
                            <div class="mb-1"><strong>Người nhận:</strong> {{ $sale->shipping_receiver_name }}</div>
                            <div class="mb-1"><strong>Số điện thoại:</strong> {{ $sale->shipping_receiver_phone }}</div>
                            <div class="mb-1"><strong>Địa chỉ giao hàng:</strong> {{ $sale->formatted_shipping_address }}</div>
                            <div class="mb-0"><strong>Thanh toán:</strong> {{ format_payment_method_vi($sale->payment_method) }}</div>
                        </div>
                    </div>

                    <div class="card nd-shop-order-card mb-4">
                        <div class="card-header font-weight-bold">
                            <i class="bi bi-box-seam text-primary mr-1" aria-hidden="true"></i> Sản phẩm đã đặt
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Sản phẩm</th>
                                            <th class="text-center">Số lượng</th>
                                            <th class="text-right">Đơn giá</th>
                                            <th class="text-right">Thành tiền</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($sale->saleDetails as $detail)
                                            <tr>
                                                <td>
                                                    <div class="font-weight-bold">{{ $detail->product_name }}</div>
                                                    @if(!empty($detail->variant_label))
                                                        <span class="badge badge-info">{{ $detail->variant_label }}</span>
                                                    @endif
                                                </td>
                                                <td class="text-center">
                                                    {{ $detail->quantity }} {{ $detail->unit_name ?: '' }}
                                                </td>
                                                <td class="text-right">{{ format_currency($detail->unit_price) }}</td>
                                                <td class="text-right font-weight-bold">{{ format_currency($detail->sub_total) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <th colspan="3" class="text-right">Tổng thanh toán:</th>
                                            <th class="text-right text-success h5 mb-0">{{ format_currency($totalVnd) }}</th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="text-center">
                        <a href="{{ route('shop.index') }}" class="btn btn-primary">
                            <i class="bi bi-bag-plus mr-1" aria-hidden="true"></i> Tiếp tục mua sắm tại cửa hàng
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        try {
            window.localStorage.removeItem('nhadom.shop.cart.v1');
        } catch (e) {}
    </script>
</body>
</html>
