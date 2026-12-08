@php
    $currentUser = auth()->user();
    $hasUploadedAvatar = $currentUser && method_exists($currentUser, 'hasMedia') && $currentUser->hasMedia('avatars');
    $avatarUrl = $hasUploadedAvatar ? $currentUser->getFirstMediaUrl('avatars') : '';
    $trimmedUserName = trim((string) ($currentUser->name ?? 'N'));
    $avatarInitial = mb_strtoupper(mb_substr($trimmedUserName !== '' ? $trimmedUserName : 'N', 0, 1, 'UTF-8'), 'UTF-8');
    $primaryRoleName = ($currentUser && method_exists($currentUser, 'getRoleNames'))
        ? ($currentUser->getRoleNames()->first() ?: 'Nhân viên')
        : 'Nhân viên';

    $canCreateCashVoucher = $currentUser && $currentUser->can('create_cash_vouchers') && $currentUser->can('access_cashbook');
    $hasQuickCreate = $currentUser && (
        $currentUser->can('create_pos_sales')
        || $currentUser->can('create_products')
        || $currentUser->can('create_purchases')
        || $currentUser->can('create_stocktakes')
        || $canCreateCashVoucher
        || $currentUser->can('manage_promotions')
    );
    $pendingOnlineCount = (int) ($pendingOnlineOrdersCount ?? 0);
@endphp

<div class="nd-header__left">
    @auth
        <button
            class="c-header-toggler c-class-toggler nd-header__toggler d-lg-none"
            type="button"
            data-target="#sidebar"
            data-class="c-sidebar-show"
            aria-label="Mở menu điều hướng"
            title="Mở menu điều hướng"
        >
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>

        <button
            class="c-header-toggler c-class-toggler nd-header__toggler d-md-down-none"
            type="button"
            data-target="#sidebar"
            data-class="c-sidebar-lg-show"
            responsive="true"
            aria-label="Thu gọn menu điều hướng"
            title="Ẩn hoặc hiện thanh menu"
        >
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>

        <button
            type="button"
            class="nd-cmd-trigger"
            data-command-palette-trigger
            data-testid="command-palette-trigger"
            aria-label="Tìm nhanh chức năng (Ctrl K)"
            aria-haspopup="dialog"
            title="Tìm nhanh chức năng (Ctrl + K)"
        >
            <i class="bi bi-search nd-cmd-trigger__icon" aria-hidden="true"></i>
            <span class="nd-cmd-trigger__label">Tìm nhanh chức năng...</span>
            <kbd class="nd-cmd-trigger__kbd">Ctrl K</kbd>
        </button>
    @endauth
</div>

<ul class="c-header-nav nd-header__actions ml-auto">
    @can('create_pos_sales')
        <li class="c-header-nav-item">
            @if(request()->routeIs('app.pos.*'))
                <a
                    class="btn btn-outline-primary btn-sm nd-header__pos-btn nd-header__pos-btn--active"
                    href="{{ route('home') }}"
                    title="Quay về bảng điều khiển quản trị"
                    data-testid="header-pos-home-cta"
                >
                    <i class="bi bi-grid-1x2" aria-hidden="true"></i>
                    <span class="d-none d-sm-inline">Trang chủ</span>
                </a>
            @else
                <a
                    class="btn btn-primary btn-sm nd-header__pos-btn"
                    href="{{ route('app.pos.index') }}"
                    title="Mở màn hình Bán hàng tại quầy (POS)"
                    data-testid="header-pos-cta"
                >
                    <i class="bi bi-shop" aria-hidden="true"></i>
                    <span class="d-none d-sm-inline">Bán hàng POS</span>
                </a>
            @endif
        </li>
    @endcan

    @if($hasQuickCreate)
        <li class="c-header-nav-item dropdown">
            <button
                type="button"
                class="btn btn-light btn-sm nd-header__quick-btn dropdown-toggle"
                data-toggle="dropdown"
                aria-haspopup="true"
                aria-expanded="false"
                aria-label="Mở menu tạo nhanh"
                title="Tạo nhanh nghiệp vụ"
                data-testid="header-quick-create-toggle"
            >
                <i class="bi bi-plus-lg nd-header__quick-icon" aria-hidden="true"></i>
                <span class="d-none d-md-inline">Tạo nhanh</span>
            </button>
            <div class="dropdown-menu dropdown-menu-right nd-quick-create-menu" data-testid="header-quick-create-menu">
                <div class="dropdown-header nd-dropdown-header">Tạo nhanh nghiệp vụ</div>
                @can('create_pos_sales')
                    <a class="dropdown-item nd-quick-create-item" href="{{ route('app.pos.index') }}" data-quick-create-item>
                        <i class="bi bi-shop text-primary" aria-hidden="true"></i>
                        <span>Bán hàng tại quầy (POS)</span>
                    </a>
                @endcan
                @can('create_products')
                    <a class="dropdown-item nd-quick-create-item" href="{{ route('products.create') }}" data-quick-create-item>
                        <i class="bi bi-journal-plus text-primary" aria-hidden="true"></i>
                        <span>Thêm sản phẩm</span>
                    </a>
                @endcan
                @can('create_purchases')
                    <a class="dropdown-item nd-quick-create-item" href="{{ route('purchases.create') }}" data-quick-create-item>
                        <i class="bi bi-bag-plus text-primary" aria-hidden="true"></i>
                        <span>Tạo phiếu nhập hàng</span>
                    </a>
                @endcan
                @can('create_stocktakes')
                    <a class="dropdown-item nd-quick-create-item" href="{{ route('stocktakes.create') }}" data-quick-create-item>
                        <i class="bi bi-upc-scan text-primary" aria-hidden="true"></i>
                        <span>Lập phiếu kiểm kho</span>
                    </a>
                @endcan
                @if($canCreateCashVoucher)
                    <a class="dropdown-item nd-quick-create-item" href="{{ route('cashbook.index') }}" data-quick-create-item>
                        <i class="bi bi-wallet2 text-primary" aria-hidden="true"></i>
                        <span>Lập phiếu thu / chi Sổ quỹ</span>
                    </a>
                @endif
                @can('manage_promotions')
                    <a class="dropdown-item nd-quick-create-item" href="{{ route('promotions.create') }}" data-quick-create-item>
                        <i class="bi bi-stars text-primary" aria-hidden="true"></i>
                        <span>Tạo khuyến mãi</span>
                    </a>
                @endcan
            </div>
        </li>
    @endif

    @can('access_online_orders')
        <li class="c-header-nav-item">
            <a
                class="nd-header__online-pill {{ $pendingOnlineCount > 0 ? 'nd-header__online-pill--pending' : '' }}"
                href="{{ route('online-orders.index', ['status' => 'Pending']) }}"
                title="Đơn đặt hàng trực tuyến chờ xác nhận"
                data-testid="header-online-orders-badge"
            >
                <i class="bi bi-bag-check" aria-hidden="true"></i>
                <span class="d-none d-xl-inline">Đơn trực tuyến</span>
                <span
                    class="badge {{ $pendingOnlineCount > 0 ? 'badge-danger' : 'badge-secondary' }}"
                    data-testid="header-online-orders-count"
                >{{ $pendingOnlineCount }}</span>
            </a>
        </li>
    @endcan

    @if($currentUser)
        <li class="c-header-nav-item dropdown">
            <a
                class="nd-user-pill"
                data-toggle="dropdown"
                href="#"
                role="button"
                aria-haspopup="true"
                aria-expanded="false"
                data-testid="header-user-menu"
            >
                <span class="nd-user-pill__avatar">
                    @if($hasUploadedAvatar && $avatarUrl !== '')
                        <img class="nd-user-pill__avatar-img" src="{{ $avatarUrl }}" alt="Ảnh đại diện">
                    @else
                        <span class="nd-user-pill__avatar-initial" data-testid="header-user-avatar-initial" aria-hidden="true">{{ $avatarInitial }}</span>
                    @endif
                </span>
                <span class="nd-user-pill__meta d-none d-sm-flex">
                    <span class="nd-user-pill__name">{{ $currentUser->name }}</span>
                    <span class="nd-user-pill__role" data-testid="header-user-role">{{ $primaryRoleName }}</span>
                </span>
                <i class="bi bi-chevron-down nd-user-pill__caret d-none d-sm-inline" aria-hidden="true"></i>
            </a>
            <div class="dropdown-menu dropdown-menu-right nd-user-dropdown pt-0">
                <div class="nd-user-dropdown__summary">
                    <strong class="d-block text-truncate">{{ $currentUser->name }}</strong>
                    <span class="nd-user-dropdown__role">{{ $primaryRoleName }}</span>
                </div>
                <a class="dropdown-item" href="{{ route('profile.edit') }}">
                    <i class="bi bi-person" aria-hidden="true"></i>
                    <span>{{ __('Profile') }}</span>
                </a>
                <button type="button" class="dropdown-item" data-command-palette-trigger>
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <span>Tìm nhanh chức năng (Ctrl + K)</span>
                </button>
                <div class="dropdown-divider my-1"></div>
                <a
                    class="dropdown-item text-danger"
                    href="#"
                    onclick="event.preventDefault(); document.getElementById('logout-form').submit();"
                >
                    <i class="bi bi-box-arrow-left" aria-hidden="true"></i>
                    <span>{{ __('Logout') }}</span>
                </a>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                    @csrf
                </form>
            </div>
        </li>
    @endif
</ul>
