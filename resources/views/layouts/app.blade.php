<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>@hasSection('title')@yield('title') — @endif Nha Dom POS</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta content="Nha Dom POS" name="author">
    <meta content="width=device-width, initial-scale=1" name="viewport">
    <meta name="theme-color" content="#0e873f">

    <!-- Favicon & PWA Manifest -->
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ route('pwa.manifest', [], false) }}">

    @include('includes.main-css')
</head>

<body class="c-app">
    @canany(['access_user_management', 'access_activity_log', 'access_customers', 'access_suppliers', 'access_products'])
        @include('layouts.sidebar')
    @endcanany
    <div class="c-wrapper">
        <header class="c-header c-header-light c-header-fixed" style="@if(auth()->user()->name == 'thungan') background-color: #0e873f; @endif">
            @include('layouts.header')
        </header>
        <div class="c-body">
            @if(!request()->routeIs('app.pos.*'))
                @hasSection('breadcrumb')
                    <div class="c-subheader justify-content-between px-3 py-1 bg-white border-bottom">
                        @yield('breadcrumb')
                    </div>
                @endif
            @endif
            <main class="c-main" style="padding: 0!important;">
                @yield('content')
            </main>
        </div>
        @if(!request()->routeIs('app.pos.*'))
            @include('layouts.footer')
        @endif
    </div>

    @include('includes.main-js')
</body>
</html>
