<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0e873f">
    <title>{{ $storeInfo['name'] }} — Cửa hàng trực tuyến</title>
    <meta name="description" content="{{ $storeInfo['description'] }}">
    <link rel="canonical" href="{{ route('shop.index') }}">
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">

    <meta property="og:locale" content="vi_VN">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $storeInfo['name'] }}">
    <meta property="og:title" content="{{ $storeInfo['name'] }} — Đặt hàng trực tuyến">
    <meta property="og:description" content="{{ $storeInfo['description'] }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $storeInfo['og_image'] }}">

    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
</head>
<body class="nd-shop-body">
    <div
        id="nd-shop-root"
        class="nd-shop"
        data-wards-url="{{ route('shop.locations.wards', [], false) }}"
        data-order-url="{{ route('shop.orders.store', [], false) }}"
    >
        <header class="nd-shop__header">
            <div class="container nd-shop__header-inner">
                <a href="{{ route('shop.index') }}" class="nd-shop__brand">
                    <span class="nd-shop__brand-icon" aria-hidden="true">
                        <i class="bi bi-shop"></i>
                    </span>
                    <span>
                        <strong class="nd-shop__brand-name">{{ $storeInfo['name'] }}</strong>
                        <small class="nd-shop__brand-sub">
                            @if($storeInfo['phone'] !== '')
                                Liên hệ: {{ $storeInfo['phone'] }}
                            @else
                                Cửa hàng trực tuyến chính thức
                            @endif
                        </small>
                    </span>
                </a>

                <button
                    type="button"
                    class="btn btn-primary nd-shop__cart-btn"
                    data-shop-open-cart
                    data-testid="shop-open-cart-btn"
                >
                    <i class="bi bi-bag-check mr-1" aria-hidden="true"></i>
                    <span>Giỏ hàng</span>
                    <span class="badge badge-light ml-1" data-shop-cart-count>0</span>
                </button>
            </div>
        </header>

        <section class="nd-shop__hero">
            <div class="container">
                <div class="nd-shop__hero-card">
                    <div>
                        <h1 class="nd-shop__hero-title">Đặt hàng nhanh tại {{ $storeInfo['name'] }}</h1>
                        <p class="nd-shop__hero-desc mb-0">
                            Chọn sản phẩm, điền địa chỉ nhận hàng và thanh toán tiện lợi khi nhận hàng (COD) hoặc quét mã VietQR.
                            @if($storeInfo['address'] !== '')
                                <span class="d-block mt-1 small">
                                    <i class="bi bi-geo-alt-fill text-primary mr-1" aria-hidden="true"></i> Địa chỉ cửa hàng: {{ $storeInfo['address'] }}
                                </span>
                            @endif
                        </p>
                    </div>
                </div>

                <form action="{{ route('shop.index') }}" method="GET" class="nd-shop__filter-bar mt-3" data-testid="shop-search-form">
                    <div class="nd-shop__search-box">
                        <i class="bi bi-search nd-shop__search-icon" aria-hidden="true"></i>
                        <input
                            type="search"
                            name="q"
                            value="{{ $search }}"
                            class="form-control nd-shop__search-input"
                            placeholder="Tìm theo tên hoặc mã sản phẩm..."
                            aria-label="Tìm kiếm sản phẩm"
                            data-shop-search-input
                        >
                    </div>
                    <div class="nd-shop__category-select">
                        <select name="category_id" class="form-control" aria-label="Lọc theo danh mục" data-shop-category-select>
                            <option value="">Tất cả danh mục</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" {{ (int) $selectedCategoryId === (int) $cat->id ? 'selected' : '' }}>
                                    {{ $cat->category_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary nd-shop__filter-submit">
                        <i class="bi bi-funnel mr-1" aria-hidden="true"></i> Lọc sản phẩm
                    </button>
                    @if($search !== '' || $selectedCategoryId)
                        <a href="{{ route('shop.index') }}" class="btn btn-outline-secondary">Xóa lọc</a>
                    @endif
                </form>

                @if($categories->isNotEmpty())
                    <nav class="nd-shop__cat-pills" aria-label="Chọn nhanh danh mục sản phẩm" data-testid="shop-category-pills">
                        <a
                            href="{{ route('shop.index', array_filter(['q' => $search !== '' ? $search : null])) }}"
                            class="nd-shop__cat-pill {{ !$selectedCategoryId ? 'is-active' : '' }}"
                        >
                            <i class="bi bi-grid-fill" aria-hidden="true"></i>
                            <span>Tất cả</span>
                        </a>
                        @foreach($categories as $cat)
                            <a
                                href="{{ route('shop.index', array_filter(['q' => $search !== '' ? $search : null, 'category_id' => $cat->id])) }}"
                                class="nd-shop__cat-pill {{ (int) $selectedCategoryId === (int) $cat->id ? 'is-active' : '' }}"
                            >
                                {{ $cat->category_name }}
                            </a>
                        @endforeach
                    </nav>
                @endif
            </div>
        </section>

        <main class="container py-4">
            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <strong>Không thể gửi đơn đặt hàng:</strong>
                    <ul class="mb-0 pl-3 mt-1">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($products->isEmpty())
                <x-empty-state
                    data-testid="empty-state-shop"
                    icon="bi bi-bag-x"
                    title="Chưa tìm thấy sản phẩm phù hợp"
                    description="Hiện chưa có sản phẩm nào khớp với từ khóa tìm kiếm hoặc danh mục đã chọn."
                    :action-label="($search !== '' || $selectedCategoryId) ? 'Xem toàn bộ sản phẩm' : null"
                    :action-url="($search !== '' || $selectedCategoryId) ? route('shop.index') : null"
                />
            @else
                <div class="nd-shop__grid" data-testid="shop-product-grid">
                    @foreach($products as $product)
                        @php
                            $basePrice = (int) round($product->product_price);
                            $effectivePrice = $product->getEffectivePrice();
                            $hasDiscount = $effectivePrice < $basePrice;
                            $imgUrl = $product->getFirstMediaUrl('images') ?: asset('images/fallback_product_image.png');
                            $activeVariants = $product->activeVariants;
                            $saleUnits = $product->units;
                        @endphp
                        <article
                            class="nd-shop__card nd-shop-card"
                            data-testid="shop-product-card"
                            data-shop-card
                            data-product-id="{{ $product->id }}"
                            data-category-id="{{ (int) $product->category_id }}"
                            data-search-text="{{ mb_strtolower($product->product_name . ' ' . $product->product_code) }}"
                        >
                            <div class="nd-shop__card-img-wrap">
                                <img
                                    src="{{ $imgUrl }}"
                                    alt="{{ $product->product_name }}"
                                    class="nd-shop__card-img"
                                    loading="lazy"
                                >
                                @if($hasDiscount)
                                    <span class="nd-shop__discount-badge">Ưu đãi</span>
                                @endif
                            </div>

                            <div class="nd-shop__card-body">
                                <div class="nd-shop__card-cat">
                                    {{ $product->category?->category_name ?? 'Sản phẩm' }}
                                </div>
                                <h2 class="nd-shop__card-title">{{ $product->product_name }}</h2>

                                <div class="nd-shop__price-box">
                                    <strong class="nd-shop__price-current" data-card-price>
                                        {{ format_currency($effectivePrice) }}
                                    </strong>
                                    <span class="nd-shop__price-unit" data-card-unit>
                                        / {{ $product->product_unit ?: 'Cái' }}
                                    </span>
                                    @if($hasDiscount)
                                        <del class="nd-shop__price-old">{{ format_currency($basePrice) }}</del>
                                    @endif
                                </div>

                                @if($activeVariants->isNotEmpty())
                                    <div class="form-group mb-2 mt-2">
                                        <label class="small text-muted mb-1" for="shop-variant-{{ $product->id }}">Phân loại</label>
                                        <select
                                            id="shop-variant-{{ $product->id }}"
                                            class="form-control form-control-sm"
                                            data-card-variant-select
                                        >
                                            @foreach($activeVariants as $variant)
                                                <option
                                                    value="{{ $variant->id }}"
                                                    data-price="{{ $variant->getEffectivePrice($product, null) }}"
                                                    data-label="{{ $variant->variant_label }}"
                                                >
                                                    {{ $variant->variant_label }} — {{ format_currency($variant->getEffectivePrice($product, null)) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif

                                @if($saleUnits->count() > 1)
                                    <div class="form-group mb-2 mt-1">
                                        <label class="small text-muted mb-1" for="shop-unit-{{ $product->id }}">Đơn vị tính</label>
                                        <select
                                            id="shop-unit-{{ $product->id }}"
                                            class="form-control form-control-sm"
                                            data-card-unit-select
                                        >
                                            @foreach($saleUnits as $u)
                                                <option
                                                    value="{{ $u->id }}"
                                                    data-price="{{ $product->getEffectivePriceForUnit($u) }}"
                                                    data-unit-name="{{ $u->unit_name }}"
                                                >
                                                    {{ $u->unit_name }} — {{ format_currency($product->getEffectivePriceForUnit($u)) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif

                                <div class="mt-auto pt-2">
                                    <button
                                        type="button"
                                        class="btn btn-primary btn-block nd-shop__add-btn"
                                        data-shop-add-btn
                                        data-product-id="{{ $product->id }}"
                                    >
                                        <i class="bi bi-cart-plus mr-1" aria-hidden="true"></i>
                                        <span>Thêm vào giỏ</span>
                                    </button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
                @if($products->hasPages())
                    <nav class="d-flex justify-content-center mt-4" aria-label="Phân trang sản phẩm" data-testid="shop-pagination">
                        {{ $products->onEachSide(1)->links('pagination::bootstrap-4') }}
                    </nav>
                @endif
            @endif
        </main>

        <div class="nd-shop__sticky-bar" data-shop-sticky-bar hidden>
            <div class="container d-flex align-items-center justify-content-between" style="gap: 0.75rem;">
                <div>
                    <strong data-shop-cart-count>0</strong> sản phẩm •
                    <strong class="text-success" data-shop-cart-total>0 ₫</strong>
                </div>
                <button type="button" class="btn btn-primary btn-sm nd-shop__sticky-cta" data-shop-open-cart>
                    <span>Đặt hàng ngay</span>
                    <i class="bi bi-arrow-right ml-1" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div class="nd-shop__backdrop" data-shop-backdrop hidden></div>

        <aside
            class="nd-shop__drawer"
            aria-label="Giỏ hàng và thông tin đặt hàng"
            data-shop-drawer
            data-testid="shop-cart-drawer"
            hidden
        >
            <div class="nd-shop__drawer-header">
                <h2 class="h5 mb-0 font-weight-bold">
                    <i class="bi bi-bag-check text-success mr-1" aria-hidden="true"></i> Giỏ hàng của bạn
                </h2>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-shop-close-cart aria-label="Đóng giỏ hàng">
                    Đóng
                </button>
            </div>

            <div class="nd-shop__drawer-body">
                <div data-shop-empty-notice class="text-center text-muted py-4">
                    <i class="bi bi-cart3 d-block mb-2" style="font-size: 2rem;" aria-hidden="true"></i>
                    Giỏ hàng đang trống. Hãy chọn sản phẩm để bắt đầu đặt mua.
                </div>

                <div data-shop-cart-items class="nd-shop__cart-list"></div>

                <div class="nd-shop__cart-summary" data-shop-summary-box hidden>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="font-weight-bold">Tạm tính (<span data-shop-cart-count>0</span> sản phẩm)</span>
                        <strong class="h5 mb-0 text-success" data-shop-cart-total>0 ₫</strong>
                    </div>
                </div>

                <form
                    action="{{ route('shop.orders.store') }}"
                    method="POST"
                    class="nd-shop__checkout-panel"
                    data-shop-checkout-form
                    data-testid="shop-checkout-form"
                >
                    @csrf
                    <input type="hidden" name="items" value="[]" data-shop-items-input>

                    <div class="nd-shop__honeypot" aria-hidden="true">
                        <label for="shop_website_url">Trang liên kết</label>
                        <input
                            type="text"
                            id="shop_website_url"
                            name="website_url"
                            value=""
                            tabindex="-1"
                            autocomplete="off"
                        >
                    </div>

                    <div class="alert alert-danger d-none" role="alert" data-shop-form-error></div>

                    <h3 class="h6 font-weight-bold mb-3">
                        <i class="bi bi-geo-alt text-primary mr-1" aria-hidden="true"></i> Thông tin nhận hàng
                    </h3>

                    <div class="form-group">
                        <label class="font-weight-bold" for="shop_customer_name">Họ và tên người nhận <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            id="shop_customer_name"
                            name="customer_name"
                            class="form-control"
                            required
                            placeholder="Nhập họ và tên..."
                            value="{{ old('customer_name') }}"
                        >
                    </div>

                    <div class="form-group">
                        <label class="font-weight-bold" for="shop_customer_phone">Số điện thoại <span class="text-danger">*</span></label>
                        <input
                            type="tel"
                            id="shop_customer_phone"
                            name="customer_phone"
                            class="form-control"
                            required
                            placeholder="VD: 0901234567"
                            value="{{ old('customer_phone') }}"
                        >
                    </div>

                    <div class="form-row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label class="font-weight-bold" for="shop_province_code">Tỉnh / Thành phố <span class="text-danger">*</span></label>
                                <select
                                    id="shop_province_code"
                                    name="province_code"
                                    class="form-control"
                                    required
                                    data-shop-province-select
                                >
                                    <option value="">-- Chọn Tỉnh/Thành --</option>
                                    @foreach($provinces as $prov)
                                        <option value="{{ $prov->code }}" {{ old('province_code') === $prov->code ? 'selected' : '' }}>
                                            {{ $prov->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="form-group">
                                <label class="font-weight-bold" for="shop_ward_code">Xã / Phường <span class="text-danger">*</span></label>
                                <select
                                    id="shop_ward_code"
                                    name="ward_code"
                                    class="form-control"
                                    required
                                    disabled
                                    data-shop-ward-select
                                >
                                    <option value="">-- Chọn Xã/Phường --</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="font-weight-bold" for="shop_address_detail">Số nhà, tên đường, thôn/xóm <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            id="shop_address_detail"
                            name="address_detail"
                            class="form-control"
                            required
                            placeholder="VD: 125 Nguyễn Huệ"
                            value="{{ old('address_detail') }}"
                        >
                    </div>

                    <div class="form-group">
                        <label class="d-block font-weight-bold">Phương thức thanh toán <span class="text-danger">*</span></label>
                        <div class="nd-shop__pay-option">
                            <div class="custom-control custom-radio">
                                <input
                                    type="radio"
                                    id="pay_cod"
                                    name="payment_method"
                                    value="cod"
                                    class="custom-control-input"
                                    checked
                                >
                                <label class="custom-control-label font-weight-bold" for="pay_cod">
                                    Thanh toán tiền mặt khi nhận hàng (COD)
                                </label>
                            </div>
                        </div>
                        <div class="nd-shop__pay-option mt-2">
                            <div class="custom-control custom-radio">
                                <input
                                    type="radio"
                                    id="pay_vietqr"
                                    name="payment_method"
                                    value="vietqr"
                                    class="custom-control-input"
                                >
                                <label class="custom-control-label font-weight-bold" for="pay_vietqr">
                                    Chuyển khoản ngân hàng qua mã VietQR
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="font-weight-bold" for="shop_note">Ghi chú giao hàng</label>
                        <textarea
                            id="shop_note"
                            name="note"
                            rows="2"
                            class="form-control"
                            placeholder="Khung giờ nhận hàng hoặc dặn dò thêm..."
                        >{{ old('note') }}</textarea>
                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary btn-lg btn-block"
                        data-shop-submit-btn
                        data-testid="shop-submit-order-btn"
                    >
                        <i class="bi bi-check2-circle mr-1" aria-hidden="true"></i>
                        <span>Xác nhận đặt hàng</span>
                    </button>
                </form>
            </div>
        </aside>

        <footer class="nd-shop__footer">
            <div class="container text-center small text-muted py-3">
                <strong>{{ $storeInfo['name'] }}</strong> — Nền tảng bán hàng đa kênh Nha Dom POS
            </div>
        </footer>
    </div>

    <script type="application/json" id="nd-shop-catalog-data">@json($catalogPayload)</script>
</body>
</html>
