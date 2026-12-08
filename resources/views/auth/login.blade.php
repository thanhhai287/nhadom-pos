<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
    <meta name="theme-color" content="#0e873f">

    <title>{{ __('Login') }} — Nha Dom POS</title>

    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
    @livewireStyles
</head>

<body class="nd-auth-body">
    <main class="nd-auth-shell">
        <div class="nd-auth-card" data-testid="login-split-card">
            <section class="nd-auth-brand" data-testid="login-brand-panel" aria-label="Giới thiệu Nha Dom POS">
                <div>
                    <div class="nd-auth-brand__badge">
                        <span class="nd-auth-brand__logo-box">
                            <img src="{{ asset('images/favicon.png') }}" alt="Biểu tượng Nha Dom POS" width="30" height="30">
                        </span>
                        <span class="nd-auth-brand__name">Nha Dom POS</span>
                    </div>

                    <h2 class="nd-auth-brand__headline">
                        Bán lẻ đa kênh nhanh gọn, chuẩn xác từng đồng doanh thu
                    </h2>
                    <p class="nd-auth-brand__desc">
                        Hệ thống quản lý bán hàng, kho vận và dòng tiền tối ưu cho cửa hàng bán lẻ Việt Nam.
                    </p>
                </div>

                <ul class="nd-auth-highlights">
                    <li class="nd-auth-highlights__item">
                        <span class="nd-auth-highlights__icon" aria-hidden="true">
                            <i class="bi bi-qr-code-scan"></i>
                        </span>
                        <span>Bán hàng tại quầy &amp; VietQR tốc độ cao</span>
                    </li>
                    <li class="nd-auth-highlights__item">
                        <span class="nd-auth-highlights__icon" aria-hidden="true">
                            <i class="bi bi-wallet2"></i>
                        </span>
                        <span>Quản lý tồn kho, công nợ &amp; sổ quỹ chính xác</span>
                    </li>
                    <li class="nd-auth-highlights__item">
                        <span class="nd-auth-highlights__icon" aria-hidden="true">
                            <i class="bi bi-wifi-off"></i>
                        </span>
                        <span>Sẵn sàng bán ngoại tuyến ngay cả khi mất mạng</span>
                    </li>
                </ul>
            </section>

            <section class="nd-auth-form-pane" data-testid="login-form-panel">
                @if(Session::has('account_deactivated'))
                    <div class="alert alert-danger mb-3" role="alert">
                        {{ Session::get('account_deactivated') }}
                    </div>
                @endif

                <form method="post" action="{{ url('/login') }}">
                    @csrf
                    <h1 class="nd-auth-title">{{ __('Login') }}</h1>
                    <p class="nd-auth-subtitle">{{ __('Sign In to your account') }}</p>

                    <div class="nd-auth-field">
                        <label class="nd-auth-label" for="login_email">{{ __('Email Address') }}</label>
                        <div class="nd-auth-input-wrap">
                            <i class="bi bi-person nd-auth-input-icon" aria-hidden="true"></i>
                            <input
                                id="login_email"
                                type="email"
                                class="form-control nd-auth-input @error('email') is-invalid @enderror"
                                name="email"
                                value="{{ old('email') }}"
                                placeholder="{{ __('Email Address') }}"
                                autocomplete="email"
                                autofocus
                            >
                        </div>
                        @error('email')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="nd-auth-field">
                        <div class="nd-auth-label-row">
                            <label class="nd-auth-label mb-0" for="login_password">{{ __('Password') }}</label>
                            <a class="nd-auth-forgot-link" href="{{ route('password.request') }}">
                                {{ __('Forgot Your Password?') }}
                            </a>
                        </div>
                        <div class="nd-password-field">
                            <i class="bi bi-lock nd-auth-input-icon" aria-hidden="true"></i>
                            <input
                                id="login_password"
                                type="password"
                                class="form-control nd-auth-input nd-auth-input--password @error('password') is-invalid @enderror"
                                placeholder="{{ __('Password') }}"
                                name="password"
                                autocomplete="current-password"
                            >
                            <button
                                type="button"
                                class="nd-password-toggle"
                                data-password-toggle
                                data-password-target="login_password"
                                aria-controls="login_password"
                                aria-label="Hiện hoặc ẩn mật khẩu"
                                aria-pressed="false"
                                title="Hiện hoặc ẩn mật khẩu"
                            >
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        @error('password')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>

                    <button class="btn btn-primary btn-block nd-auth-submit" type="submit">
                        <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
                        <span>{{ __('Login') }}</span>
                    </button>

                    @if(Route::has('register'))
                        <div class="text-center mt-3 pt-2 border-top">
                            <a class="btn btn-outline-primary btn-sm" href="{{ route('register') }}">
                                {{ __('Register Now!') }}
                            </a>
                        </div>
                    @endif
                </form>
            </section>
        </div>
    </main>
</body>
</html>
