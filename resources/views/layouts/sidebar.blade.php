<div class="c-sidebar c-sidebar-light c-sidebar-fixed c-sidebar-lg-show nd-sidebar{{ request()->routeIs('app.pos.*') ? ' c-sidebar-minimized' : '' }}" id="sidebar" data-testid="app-sidebar">
    <div class="c-sidebar-brand nd-sidebar__brand d-md-down-none">
        <a href="{{ route('home') }}" class="nd-sidebar__brand-link" aria-label="Về trang chủ Nha Dom POS">
            <img class="c-sidebar-brand-full nd-sidebar__logo-full" src="{{ asset('images/logo-dark.png') }}" alt="Logo Nha Dom POS" width="112">
            <span class="c-sidebar-brand-minimized nd-sidebar__logo-mini" aria-hidden="true">
                <img src="{{ asset('images/favicon.png') }}" alt="Logo Nha Dom POS" width="26" height="26">
            </span>
        </a>
    </div>
    <ul class="c-sidebar-nav nd-sidebar__nav">
        @include('layouts.menu')
    </ul>
    <button
        class="c-sidebar-minimizer c-class-toggler nd-sidebar__minimizer"
        type="button"
        data-target="_parent"
        data-class="c-sidebar-minimized"
        aria-label="Thu gọn hoặc mở rộng thanh menu"
        title="Thu gọn hoặc mở rộng thanh menu"
    ></button>
</div>
