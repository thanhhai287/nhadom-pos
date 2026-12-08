<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
    <meta name="theme-color" content="#0e873f">

    <title>{{ __('Reset Password') }} — Nha Dom POS</title>

    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
</head>
<body class="nd-auth-body">
    <main class="nd-auth-shell nd-auth-shell--compact">
        <div class="nd-auth-card nd-auth-card--single">
            <section class="nd-auth-form-pane">
                <div class="d-flex align-items-center mb-3 pb-2 border-bottom" style="gap: 0.6rem;">
                    <img src="{{ asset('images/favicon.png') }}" alt="Biểu tượng Nha Dom POS" width="28" height="28">
                    <strong class="text-primary">Nha Dom POS</strong>
                </div>

                <form method="post" action="{{ url('/password/reset') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token ?? '' }}">

                    <h1 class="nd-auth-title">{{ __('Reset Password') }}</h1>
                    <p class="nd-auth-subtitle">{{ __('Enter email and new password') }}</p>

                    <div class="nd-auth-field">
                        <label class="nd-auth-label" for="reset_email">{{ __('Email Address') }}</label>
                        <div class="nd-auth-input-wrap">
                            <i class="bi bi-envelope nd-auth-input-icon" aria-hidden="true"></i>
                            <input
                                id="reset_email"
                                type="email"
                                class="form-control nd-auth-input @error('email') is-invalid @enderror"
                                name="email"
                                value="{{ $email ?? old('email') }}"
                                placeholder="{{ __('Email Address') }}"
                                autocomplete="email"
                            >
                        </div>
                        @error('email')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="nd-auth-field">
                        <label class="nd-auth-label" for="reset_password">{{ __('Password') }}</label>
                        <div class="nd-password-field">
                            <i class="bi bi-lock nd-auth-input-icon" aria-hidden="true"></i>
                            <input
                                id="reset_password"
                                type="password"
                                class="form-control nd-auth-input nd-auth-input--password @error('password') is-invalid @enderror"
                                name="password"
                                placeholder="{{ __('Password') }}"
                                autocomplete="new-password"
                            >
                            <button
                                type="button"
                                class="nd-password-toggle"
                                data-password-toggle
                                data-password-target="reset_password"
                                aria-controls="reset_password"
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

                    <div class="nd-auth-field">
                        <label class="nd-auth-label" for="reset_password_confirmation">{{ __('Confirm Password') }}</label>
                        <div class="nd-password-field">
                            <i class="bi bi-lock nd-auth-input-icon" aria-hidden="true"></i>
                            <input
                                id="reset_password_confirmation"
                                type="password"
                                name="password_confirmation"
                                class="form-control nd-auth-input nd-auth-input--password"
                                placeholder="{{ __('Confirm Password') }}"
                                autocomplete="new-password"
                            >
                            <button
                                type="button"
                                class="nd-password-toggle"
                                data-password-toggle
                                data-password-target="reset_password_confirmation"
                                aria-controls="reset_password_confirmation"
                                aria-label="Hiện hoặc ẩn mật khẩu"
                                aria-pressed="false"
                                title="Hiện hoặc ẩn mật khẩu"
                            >
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block nd-auth-submit">
                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                        <span>{{ __('Reset Password') }}</span>
                    </button>

                    <div class="text-center mt-3">
                        <a href="{{ route('login') }}" class="nd-auth-forgot-link">
                            <i class="bi bi-arrow-left" aria-hidden="true"></i> Quay lại đăng nhập
                        </a>
                    </div>
                </form>
            </section>
        </div>
    </main>
</body>
</html>
