<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
    <meta name="theme-color" content="#0e873f">

    <title>{{ __('Send Password Reset Link') }} — Nha Dom POS</title>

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

                @if (session('status'))
                    <div class="alert alert-success" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                <form method="post" action="{{ url('/password/email') }}">
                    @csrf
                    <h1 class="nd-auth-title">{{ __('Reset Your Password') }}</h1>
                    <p class="nd-auth-subtitle">{{ __('Enter Email to reset password') }}</p>

                    <div class="nd-auth-field">
                        <label class="nd-auth-label" for="reset_request_email">{{ __('Email Address') }}</label>
                        <div class="nd-auth-input-wrap">
                            <i class="bi bi-envelope nd-auth-input-icon" aria-hidden="true"></i>
                            <input
                                id="reset_request_email"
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

                    <button class="btn btn-primary btn-block nd-auth-submit" type="submit">
                        <i class="bi bi-envelope" aria-hidden="true"></i>
                        <span>{{ __('Send Password Reset Link') }}</span>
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
