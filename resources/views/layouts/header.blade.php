@canany(['access_user_management', 'access_activity_log', 'access_customers', 'access_suppliers', 'access_products', 'access_online_orders'])
    <button class="c-header-toggler c-class-toggler d-lg-none mfe-auto" type="button" data-target="#sidebar" data-class="c-sidebar-show" aria-label="Mở menu điều hướng">
        <i class="bi bi-list" style="font-size: 1.85rem;"></i>
    </button>

    <button class="c-header-toggler c-class-toggler mfs-3 d-md-down-none" type="button" data-target="#sidebar" data-class="c-sidebar-lg-show" responsive="true" aria-label="Thu gọn menu điều hướng">
        <i class="bi bi-list" style="font-size: 1.85rem;"></i>
    </button>
@endcanany

<ul class="c-header-nav ml-auto mr-3">
    @if(auth()->user()->name == 'thungan')
        <li class="c-header-nav-item mr-2">
            <a style="background-color: #0e873f; color: #fff" class="btn btn-pill {{ request()->routeIs('app.pos.index') ? 'd-none' : '' }}" href="{{ route('app.pos.index') }}">
                <i class="bi bi-cart mr-1"></i> Bán hàng (POS)
            </a>
        </li>

        <li class="c-header-nav-item mr-2">
            <a style="background-color: #0e873f; color: #fff" class="btn btn-pill {{ request()->routeIs('home') ? 'd-none' : '' }}" href="{{ route('home') }}">
                Tổng quan
            </a>
        </li>

        <li class="c-header-nav-item mr-2">
            <a style="background-color: #0e873f; color: #fff" class="btn btn-pill {{ request()->routeIs('sales.index') ? 'd-none' : '' }}" href="{{ route('sales.index') }}">
                Đơn bán hàng
            </a>
        </li>
    @endif

    @can('access_online_orders')
        <li class="c-header-nav-item mr-3">
            <a
                class="btn btn-sm {{ ($pendingOnlineOrdersCount ?? 0) > 0 ? 'btn-warning font-weight-bold text-dark' : 'btn-outline-secondary' }} d-inline-flex align-items-center"
                href="{{ route('online-orders.index', ['status' => 'Pending']) }}"
                title="Đơn đặt hàng trực tuyến chờ xác nhận"
                data-testid="header-online-orders-badge"
            >
                <i class="bi bi-bag-check mr-1" aria-hidden="true"></i>
                <span class="d-none d-sm-inline mr-1">Đơn trực tuyến</span>
                <span
                    class="badge {{ ($pendingOnlineOrdersCount ?? 0) > 0 ? 'badge-danger' : 'badge-secondary' }}"
                    data-testid="header-online-orders-count"
                >{{ $pendingOnlineOrdersCount ?? 0 }}</span>
            </a>
        </li>
    @endcan

    <li class="c-header-nav-item dropdown">
        <a class="c-header-nav-link" data-toggle="dropdown" href="#" role="button" aria-haspopup="true" aria-expanded="false">
            <div class="c-avatar mr-2">
                <img class="c-avatar rounded-circle" src="{{ auth()->user()->getFirstMediaUrl('avatars') }}" alt="Ảnh đại diện">
            </div>
            <div class="d-none d-sm-flex flex-column">
                <span class="font-weight-bold">{{ auth()->user()->name }}</span>
                <span class="font-italic small">Trực tuyến <i class="bi bi-circle-fill text-success" style="font-size: 10px;"></i></span>
            </div>
        </a>
        <div class="dropdown-menu dropdown-menu-right pt-0">
            <div class="dropdown-header bg-light py-2"><strong>{{ __('Account') }}</strong></div>
            <a class="dropdown-item" href="{{ route('profile.edit') }}">
                <i class="mfe-2 bi bi-person" style="font-size: 1.2rem;"></i> {{ __('Profile') }}
            </a>
            <a class="dropdown-item" href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                <i class="mfe-2 bi bi-box-arrow-left" style="font-size: 1.2rem;"></i> {{ __('Logout') }}
            </a>
            <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                @csrf
            </form>
        </div>
    </li>
</ul>
