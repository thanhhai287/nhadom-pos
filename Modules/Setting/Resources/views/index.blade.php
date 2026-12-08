@extends('layouts.app')

@section('title', 'Cài đặt hệ thống')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Cài đặt hệ thống</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <x-page-header
            title="Cài đặt hệ thống"
            subtitle="Thiết lập thông tin cửa hàng, thanh toán VietQR, mẫu in hóa đơn, sổ quỹ, tích điểm, thuế và hóa đơn điện tử."
            icon="bi bi-sliders"
        />

        @include('utils.alerts')

        <div
            class="nd-settings-shell"
            data-settings-shell
            data-testid="settings-shell"
            data-error-fields='@json($errors->keys())'
        >
            {{-- Cột trái: Điều hướng Tab dọc nổi khối (265px trên desktop, pill cuộn ngang trên mobile) --}}
            <nav
                class="nd-settings-nav"
                role="tablist"
                aria-label="Danh mục cài đặt hệ thống"
                data-testid="settings-tablist"
            >
                <div class="nd-settings-nav__group">
                    <div class="nd-settings-nav__group-title">Thiết lập cửa hàng</div>

                    <button
                        type="button"
                        class="nd-settings-tab is-active"
                        role="tab"
                        id="settings-tab-store"
                        aria-controls="settings-panel-store"
                        aria-selected="true"
                        tabindex="0"
                        data-settings-tab="store"
                    >
                        <span class="nd-settings-tab__icon" aria-hidden="true">
                            <i class="bi bi-shop"></i>
                        </span>
                        <span class="nd-settings-tab__text">
                            <span class="nd-settings-tab__title">Cửa hàng &amp; Email</span>
                            <span class="nd-settings-tab__sub">Thông tin chung, tiền tệ &amp; SMTP</span>
                        </span>
                    </button>

                    <button
                        type="button"
                        class="nd-settings-tab"
                        role="tab"
                        id="settings-tab-vietqr"
                        aria-controls="settings-panel-vietqr"
                        aria-selected="false"
                        tabindex="-1"
                        data-settings-tab="vietqr"
                    >
                        <span class="nd-settings-tab__icon" aria-hidden="true">
                            <i class="bi bi-qr-code-scan"></i>
                        </span>
                        <span class="nd-settings-tab__text">
                            <span class="nd-settings-tab__title">Thanh toán VietQR</span>
                            <span class="nd-settings-tab__sub">Tài khoản nhận tiền &amp; mẫu QR</span>
                        </span>
                    </button>

                    <button
                        type="button"
                        class="nd-settings-tab"
                        role="tab"
                        id="settings-tab-receipt"
                        aria-controls="settings-panel-receipt"
                        aria-selected="false"
                        tabindex="-1"
                        data-settings-tab="receipt"
                    >
                        <span class="nd-settings-tab__icon" aria-hidden="true">
                            <i class="bi bi-printer"></i>
                        </span>
                        <span class="nd-settings-tab__text">
                            <span class="nd-settings-tab__title">Mẫu in hóa đơn</span>
                            <span class="nd-settings-tab__sub">Khổ K57, K80, A4 &amp; tự động in</span>
                        </span>
                    </button>
                </div>

                <div class="nd-settings-nav__group" data-testid="settings-advanced-group">
                    <div class="nd-settings-nav__group-title">Nâng cao &amp; Nghiệp vụ</div>

                    <button
                        type="button"
                        class="nd-settings-tab"
                        role="tab"
                        id="settings-tab-cashbook"
                        aria-controls="settings-panel-cashbook"
                        aria-selected="false"
                        tabindex="-1"
                        data-settings-tab="cashbook"
                    >
                        <span class="nd-settings-tab__icon" aria-hidden="true">
                            <i class="bi bi-wallet2"></i>
                        </span>
                        <span class="nd-settings-tab__text">
                            <span class="nd-settings-tab__title">Sổ quỹ &amp; Giá vốn</span>
                            <span class="nd-settings-tab__sub">Ca POS, tồn kho &amp; ánh xạ quỹ</span>
                        </span>
                    </button>

                    <button
                        type="button"
                        class="nd-settings-tab"
                        role="tab"
                        id="settings-tab-loyalty"
                        aria-controls="settings-panel-loyalty"
                        aria-selected="false"
                        tabindex="-1"
                        data-settings-tab="loyalty"
                    >
                        <span class="nd-settings-tab__icon" aria-hidden="true">
                            <i class="bi bi-stars"></i>
                        </span>
                        <span class="nd-settings-tab__text">
                            <span class="nd-settings-tab__title">Công nợ &amp; Tích điểm</span>
                            <span class="nd-settings-tab__sub">Hạn mức nợ &amp; điểm thành viên</span>
                        </span>
                    </button>

                    <button
                        type="button"
                        class="nd-settings-tab"
                        role="tab"
                        id="settings-tab-tax"
                        aria-controls="settings-panel-tax"
                        aria-selected="false"
                        tabindex="-1"
                        data-settings-tab="tax"
                    >
                        <span class="nd-settings-tab__icon" aria-hidden="true">
                            <i class="bi bi-file-earmark-check"></i>
                        </span>
                        <span class="nd-settings-tab__text">
                            <span class="nd-settings-tab__title">Thuế &amp; Hóa đơn điện tử</span>
                            <span class="nd-settings-tab__sub">MST, nhóm ngành thuế &amp; HĐĐT</span>
                        </span>
                    </button>
                </div>
            </nav>

            {{-- Cột phải: Nội dung phân khu đang chọn --}}
            <div class="nd-settings-content">
                {{-- TAB 1: Cửa hàng & Email --}}
                <section
                    class="nd-settings-panel is-active"
                    id="settings-panel-store"
                    role="tabpanel"
                    aria-labelledby="settings-tab-store"
                    data-settings-panel="store"
                >
                    <div class="card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-shop"></i></span>
                                <span>Thông tin cửa hàng</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('settings.update') }}" method="POST">
                                @csrf
                                @method('patch')
                                <div class="form-row">
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="company_name">Tên cửa hàng <span class="text-danger">*</span></label>
                                            <input type="text" id="company_name" class="form-control @error('company_name') is-invalid @enderror" name="company_name" value="{{ old('company_name', $settings->company_name) }}" required>
                                            @error('company_name')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="company_email">Email cửa hàng <span class="text-danger">*</span></label>
                                            <input type="text" id="company_email" class="form-control @error('company_email') is-invalid @enderror" name="company_email" value="{{ old('company_email', $settings->company_email) }}" required>
                                            @error('company_email')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="company_phone">Số điện thoại <span class="text-danger">*</span></label>
                                            <input type="text" id="company_phone" class="form-control @error('company_phone') is-invalid @enderror" name="company_phone" value="{{ old('company_phone', $settings->company_phone) }}" required>
                                            @error('company_phone')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="default_currency_id">Tiền tệ mặc định <span class="text-danger">*</span></label>
                                            <select name="default_currency_id" id="default_currency_id" class="form-control @error('default_currency_id') is-invalid @enderror" required>
                                                @foreach(\Modules\Currency\Entities\Currency::all() as $currency)
                                                    <option {{ (int) old('default_currency_id', $settings->default_currency_id) === (int) $currency->id ? 'selected' : '' }} value="{{ $currency->id }}">{{ $currency->currency_name }}</option>
                                                @endforeach
                                            </select>
                                            @error('default_currency_id')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="default_currency_position">Vị trí ký hiệu tiền tệ <span class="text-danger">*</span></label>
                                            <select name="default_currency_position" id="default_currency_position" class="form-control @error('default_currency_position') is-invalid @enderror" required>
                                                <option {{ old('default_currency_position', $settings->default_currency_position) == 'prefix' ? 'selected' : '' }} value="prefix">Trước số tiền</option>
                                                <option {{ old('default_currency_position', $settings->default_currency_position) == 'suffix' ? 'selected' : '' }} value="suffix">Sau số tiền</option>
                                            </select>
                                            @error('default_currency_position')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="notification_email">Email nhận thông báo <span class="text-danger">*</span></label>
                                            <input type="text" id="notification_email" class="form-control @error('notification_email') is-invalid @enderror" name="notification_email" value="{{ old('notification_email', $settings->notification_email) }}" required>
                                            @error('notification_email')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="col-lg-12">
                                        <div class="form-group">
                                            <label for="company_address">Địa chỉ cửa hàng <span class="text-danger">*</span></label>
                                            <input type="text" id="company_address" class="form-control @error('company_address') is-invalid @enderror" name="company_address" value="{{ old('company_address', $settings->company_address) }}">
                                            @error('company_address')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-lg"></i> Lưu thông tin cửa hàng
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    @if (session()->has('settings_smtp_message'))
                        <div class="alert alert-warning alert-dismissible fade show mt-3 mb-0" role="alert" data-settings-error="1">
                            <div class="alert-body">
                                <span>{{ session('settings_smtp_message') }}</span>
                                <button type="button" class="close" data-dismiss="alert" aria-label="Đóng">
                                    <span aria-hidden="true">×</span>
                                </button>
                            </div>
                        </div>
                    @endif

                    <div class="card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-envelope-at"></i></span>
                                <span>Cấu hình gửi Email (SMTP)</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('settings.smtp.update') }}" method="POST">
                                @csrf
                                @method('patch')
                                <div class="form-row">
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="mail_mailer">Trình gửi thư (SMTP) <span class="text-danger">*</span></label>
                                            <input id="mail_mailer" type="text" class="form-control @error('mail_mailer') is-invalid @enderror" name="mail_mailer" value="{{ old('mail_mailer', config('mail.default')) }}" required>
                                            @error('mail_mailer')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="mail_host">Máy chủ SMTP (HOST) <span class="text-danger">*</span></label>
                                            <input id="mail_host" type="text" class="form-control @error('mail_host') is-invalid @enderror" name="mail_host" value="{{ old('mail_host', config('mail.mailers.smtp.host')) }}" required>
                                            @error('mail_host')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="mail_port">Cổng kết nối (PORT) <span class="text-danger">*</span></label>
                                            <input id="mail_port" type="number" class="form-control @error('mail_port') is-invalid @enderror" name="mail_port" value="{{ old('mail_port', config('mail.mailers.smtp.port')) }}" required>
                                            @error('mail_port')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="mail_username">Tài khoản đăng nhập SMTP</label>
                                            <input id="mail_username" type="text" class="form-control @error('mail_username') is-invalid @enderror" name="mail_username" value="{{ old('mail_username', config('mail.mailers.smtp.username')) }}">
                                            @error('mail_username')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="mail_password">Mật khẩu ứng dụng SMTP</label>
                                            <input id="mail_password" type="password" class="form-control @error('mail_password') is-invalid @enderror" name="mail_password" value="" autocomplete="new-password" placeholder="Để trống nếu giữ nguyên mật khẩu hiện tại">
                                            @error('mail_password')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="mail_encryption">Chuẩn mã hóa (TLS / SSL)</label>
                                            <input id="mail_encryption" type="text" class="form-control @error('mail_encryption') is-invalid @enderror" name="mail_encryption" value="{{ old('mail_encryption', config('mail.mailers.smtp.encryption')) }}" placeholder="tls hoặc ssl">
                                            @error('mail_encryption')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="col-lg-6">
                                        <div class="form-group">
                                            <label for="mail_from_address">Địa chỉ Email người gửi</label>
                                            <input id="mail_from_address" type="email" class="form-control @error('mail_from_address') is-invalid @enderror" name="mail_from_address" value="{{ old('mail_from_address', config('mail.from.address')) }}">
                                            @error('mail_from_address')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-6">
                                        <div class="form-group">
                                            <label for="mail_from_name">Tên hiển thị người gửi <span class="text-danger">*</span></label>
                                            <input id="mail_from_name" type="text" class="form-control @error('mail_from_name') is-invalid @enderror" name="mail_from_name" value="{{ old('mail_from_name', config('mail.from.name')) }}" required>
                                            @error('mail_from_name')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-lg"></i> Lưu cấu hình Email
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>

                {{-- TAB 2: Thanh toán VietQR --}}
                <section
                    class="nd-settings-panel"
                    id="settings-panel-vietqr"
                    role="tabpanel"
                    aria-labelledby="settings-tab-vietqr"
                    data-settings-panel="vietqr"
                    hidden
                >
                    <div class="card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-qr-code-scan"></i></span>
                                <span>Tài khoản nhận tiền (VietQR động)</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('settings.vietqr.update') }}" method="POST">
                                @csrf
                                @method('patch')

                                <div class="form-group">
                                    <input type="hidden" name="vietqr_enabled" value="0">
                                    <div class="custom-control custom-switch">
                                        <input
                                            type="checkbox"
                                            class="custom-control-input"
                                            id="vietqr_enabled"
                                            name="vietqr_enabled"
                                            value="1"
                                            {{ ($settings->vietqr_enabled ?? true) ? 'checked' : '' }}
                                        >
                                        <label class="custom-control-label font-weight-bold" for="vietqr_enabled">
                                            Hiển thị mã VietQR động trên màn hình thanh toán POS
                                        </label>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="bank_bin">Ngân hàng nhận tiền (mã BIN chuẩn Napas)</label>
                                            <select name="bank_bin" id="bank_bin" class="form-control @error('bank_bin') is-invalid @enderror">
                                                <option value="">-- Chọn ngân hàng --</option>
                                                @foreach($vietqrBanks ?? [] as $bank)
                                                    <option
                                                        value="{{ $bank['bin'] }}"
                                                        {{ old('bank_bin', $settings->bank_bin) === $bank['bin'] ? 'selected' : '' }}
                                                    >
                                                        {{ $bank['shortName'] }} ({{ $bank['bin'] }}) — {{ $bank['name'] }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('bank_bin')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-lg-3">
                                        <div class="form-group">
                                            <label for="bank_account_no">Số tài khoản nhận tiền</label>
                                            <input
                                                type="text"
                                                class="form-control @error('bank_account_no') is-invalid @enderror"
                                                id="bank_account_no"
                                                name="bank_account_no"
                                                placeholder="VD: 1234567890"
                                                value="{{ old('bank_account_no', $settings->bank_account_no) }}"
                                            >
                                            @error('bank_account_no')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-lg-3">
                                        <div class="form-group">
                                            <label for="bank_account_name">Tên chủ tài khoản (IN HOA, không dấu)</label>
                                            <input
                                                type="text"
                                                class="form-control text-uppercase @error('bank_account_name') is-invalid @enderror"
                                                id="bank_account_name"
                                                name="bank_account_name"
                                                placeholder="VD: NGUYEN VAN A"
                                                value="{{ old('bank_account_name', $settings->bank_account_name) }}"
                                            >
                                            @error('bank_account_name')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <small class="form-text text-muted">Hệ thống tự động chuẩn hóa IN HOA không dấu khi lưu.</small>
                                        </div>
                                    </div>

                                    <div class="col-lg-2">
                                        <div class="form-group">
                                            <label for="vietqr_template">Mẫu khung QR</label>
                                            <select name="vietqr_template" id="vietqr_template" class="form-control @error('vietqr_template') is-invalid @enderror">
                                                @foreach(['compact2' => 'Khung gọn 2 (Mặc định)', 'compact' => 'Khung gọn 1', 'qr_only' => 'Chỉ mã QR', 'print' => 'Bản in đầy đủ'] as $tplKey => $tplLabel)
                                                    <option value="{{ $tplKey }}" {{ old('vietqr_template', $settings->vietqr_template ?: 'compact2') === $tplKey ? 'selected' : '' }}>
                                                        {{ $tplLabel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('vietqr_template')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-qr-code"></i> Lưu cài đặt VietQR
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>

                {{-- TAB 3: Mẫu in hóa đơn --}}
                <section
                    class="nd-settings-panel"
                    id="settings-panel-receipt"
                    role="tabpanel"
                    aria-labelledby="settings-tab-receipt"
                    data-settings-panel="receipt"
                    hidden
                >
                    <div class="card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-printer"></i></span>
                                <span>Mẫu in hóa đơn bán hàng (K57 / K80 / A4)</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('settings.receipt.update') }}" method="POST">
                                @csrf
                                @method('patch')

                                <div class="form-row">
                                    <div class="col-lg-3">
                                        <div class="form-group">
                                            <label for="receipt_paper_size">Khổ giấy in mặc định</label>
                                            <select name="receipt_paper_size" id="receipt_paper_size" class="form-control @error('receipt_paper_size') is-invalid @enderror">
                                                @foreach(['k80' => 'Khổ nhiệt K80 (80mm — Mặc định)', 'k57' => 'Khổ nhiệt K57 (57mm)', 'a4' => 'Khổ giấy A4'] as $sizeKey => $sizeLabel)
                                                    <option value="{{ $sizeKey }}" {{ old('receipt_paper_size', $settings->receipt_paper_size ?: 'k80') === $sizeKey ? 'selected' : '' }}>
                                                        {{ $sizeLabel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('receipt_paper_size')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-lg-9">
                                        <div class="form-group">
                                            <label for="receipt_thank_you_message">Lời cảm ơn cuối hóa đơn</label>
                                            <input
                                                type="text"
                                                class="form-control @error('receipt_thank_you_message') is-invalid @enderror"
                                                id="receipt_thank_you_message"
                                                name="receipt_thank_you_message"
                                                maxlength="255"
                                                placeholder="Cảm ơn quý khách và hẹn gặp lại!"
                                                value="{{ old('receipt_thank_you_message', $settings->receipt_thank_you_message ?? 'Cảm ơn quý khách và hẹn gặp lại!') }}"
                                            >
                                            @error('receipt_thank_you_message')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row mb-3">
                                    @foreach([
                                        'receipt_show_logo' => ['Hiện logo cửa hàng', $settings->receipt_show_logo ?? true],
                                        'receipt_show_address' => ['Hiện địa chỉ cửa hàng', $settings->receipt_show_address ?? true],
                                        'receipt_show_phone' => ['Hiện số điện thoại', $settings->receipt_show_phone ?? true],
                                        'receipt_show_qr' => ['Hiện mã VietQR trên hóa đơn', $settings->receipt_show_qr ?? true],
                                        'receipt_auto_print' => ['Tự động in ngay sau khi thanh toán POS', $settings->receipt_auto_print ?? false],
                                    ] as $flagName => [$flagLabel, $flagChecked])
                                        <div class="col-lg-4 col-md-6 mb-2">
                                            <input type="hidden" name="{{ $flagName }}" value="0">
                                            <div class="custom-control custom-switch">
                                                <input
                                                    type="checkbox"
                                                    class="custom-control-input"
                                                    id="{{ $flagName }}"
                                                    name="{{ $flagName }}"
                                                    value="1"
                                                    {{ $flagChecked ? 'checked' : '' }}
                                                >
                                                <label class="custom-control-label" for="{{ $flagName }}">{{ $flagLabel }}</label>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                <div class="form-group mb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-printer"></i> Lưu cài đặt mẫu in
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>

                {{-- TAB 4: Vận hành, Sổ quỹ & Giá vốn --}}
                <section
                    class="nd-settings-panel"
                    id="settings-panel-cashbook"
                    role="tabpanel"
                    aria-labelledby="settings-tab-cashbook"
                    data-settings-panel="cashbook"
                    hidden
                >
                    <div class="card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-clock-history"></i></span>
                                <span>Vận hành POS &amp; Ca bán hàng</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('settings.pos.update') }}" method="POST">
                                @csrf
                                @method('patch')
                                <div class="form-row mb-3">
                                    <div class="col-lg-6 mb-2">
                                        <input type="hidden" name="require_shift" value="0">
                                        <div class="custom-control custom-switch">
                                            <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                id="require_shift"
                                                name="require_shift"
                                                value="1"
                                                {{ ($settings->require_shift ?? false) ? 'checked' : '' }}
                                            >
                                            <label class="custom-control-label font-weight-bold" for="require_shift">
                                                Bắt buộc mở ca bán hàng trước khi thanh toán tại POS
                                            </label>
                                        </div>
                                    </div>

                                    <div class="col-lg-6 mb-2">
                                        <input type="hidden" name="allow_negative_stock" value="0">
                                        <div class="custom-control custom-switch">
                                            <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                id="allow_negative_stock"
                                                name="allow_negative_stock"
                                                value="1"
                                                {{ ($settings->allow_negative_stock ?? true) ? 'checked' : '' }}
                                            >
                                            <label class="custom-control-label" for="allow_negative_stock">
                                                Cho phép bán âm tồn kho tại POS
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row mb-3">
                                    <div class="col-lg-6">
                                        <div class="form-group mb-0">
                                            <label for="costing_method" class="font-weight-bold">Phương pháp tính giá vốn khi nhập hàng</label>
                                            @php($currentCosting = old('costing_method', $settings->costing_method ?: 'weighted_average'))
                                            <select name="costing_method" id="costing_method" class="form-control @error('costing_method') is-invalid @enderror">
                                                <option value="weighted_average" {{ $currentCosting === 'weighted_average' ? 'selected' : '' }}>
                                                    Giá vốn bình quân gia quyền (Tự động tính lại khi nhập hàng)
                                                </option>
                                                <option value="fixed" {{ $currentCosting === 'fixed' ? 'selected' : '' }}>
                                                    Giá vốn cố định (Giữ nguyên giá vốn hiện tại)
                                                </option>
                                            </select>
                                            @error('costing_method')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-clock"></i> Lưu cài đặt vận hành POS
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-wallet2"></i></span>
                                <span>Ánh xạ phương thức thanh toán vào Sổ quỹ</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('settings.cashbook.update') }}" method="POST">
                                @csrf
                                @method('patch')
                                <p class="text-muted mb-3">
                                    Chọn quỹ/tài khoản nhận tiền hoặc chi tiền tương ứng khi phát sinh giao dịch bán hàng, nhập hàng, hoàn trả hoặc thu/trả nợ. Nếu để trống, hệ thống tự động chọn quỹ mặc định cùng loại.
                                </p>
                                <div class="form-row">
                                    @foreach([
                                        'cash_account_cash_id' => ['Tiền mặt', '-- Mặc định: Quỹ tiền mặt --'],
                                        'cash_account_bank_transfer_id' => ['Chuyển khoản ngân hàng', '-- Mặc định: Tài khoản ngân hàng --'],
                                        'cash_account_card_id' => ['Quẹt thẻ', '-- Mặc định: Tài khoản ngân hàng --'],
                                        'cash_account_ewallet_id' => ['Ví điện tử', '-- Mặc định: Ví điện tử --'],
                                    ] as $fieldName => [$fieldLabel, $placeholder])
                                        <div class="col-lg-3 col-md-6">
                                            <div class="form-group">
                                                <label for="{{ $fieldName }}" class="font-weight-bold">{{ $fieldLabel }}</label>
                                                <select name="{{ $fieldName }}" id="{{ $fieldName }}" class="form-control @error($fieldName) is-invalid @enderror">
                                                    <option value="">{{ $placeholder }}</option>
                                                    @foreach($cashAccounts ?? [] as $acc)
                                                        <option value="{{ $acc->id }}" {{ (int) old($fieldName, $settings->{$fieldName} ?? 0) === (int) $acc->id ? 'selected' : '' }}>
                                                            {{ $acc->name }} ({{ $acc->type_label }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error($fieldName)
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                <div class="form-group mb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-wallet2"></i> Lưu ánh xạ Sổ quỹ
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>

                {{-- TAB 5: Công nợ & Tích điểm --}}
                <section
                    class="nd-settings-panel"
                    id="settings-panel-loyalty"
                    role="tabpanel"
                    aria-labelledby="settings-tab-loyalty"
                    data-settings-panel="loyalty"
                    hidden
                >
                    <div class="card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-shield-exclamation"></i></span>
                                <span>Hạn mức công nợ khách hàng mặc định</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('settings.credit-limit.update') }}" method="POST">
                                @csrf
                                @method('patch')
                                <p class="text-muted mb-3">
                                    Áp dụng cho khách hàng chưa có cấu hình hạn mức riêng. Để trống số tiền hoặc số ngày nếu không giới hạn tiêu chí đó.
                                </p>
                                <div class="form-row">
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="default_credit_limit_amount" class="font-weight-bold">Hạn mức nợ tối đa theo số tiền (₫)</label>
                                            <input
                                                type="text"
                                                data-money-input
                                                class="form-control @error('default_credit_limit_amount') is-invalid @enderror"
                                                id="default_credit_limit_amount"
                                                name="default_credit_limit_amount"
                                                placeholder="VD: 5.000.000 (Để trống = không giới hạn)"
                                                value="{{ old('default_credit_limit_amount', $settings->default_credit_limit_amount !== null ? (int) round($settings->default_credit_limit_amount) : '') }}"
                                            >
                                            @error('default_credit_limit_amount')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="default_credit_limit_days" class="font-weight-bold">Hạn mức nợ theo số ngày quá hạn (ngày)</label>
                                            <input
                                                type="number"
                                                min="0"
                                                step="1"
                                                class="form-control @error('default_credit_limit_days') is-invalid @enderror"
                                                id="default_credit_limit_days"
                                                name="default_credit_limit_days"
                                                placeholder="VD: 30 (Để trống = không giới hạn)"
                                                value="{{ old('default_credit_limit_days', $settings->default_credit_limit_days) }}"
                                            >
                                            @error('default_credit_limit_days')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="form-group">
                                            <label for="default_credit_limit_mode" class="font-weight-bold">Chế độ xử lý khi vượt hạn mức</label>
                                            @php($defaultCreditMode = old('default_credit_limit_mode', $settings->default_credit_limit_mode ?: 'block'))
                                            <select name="default_credit_limit_mode" id="default_credit_limit_mode" class="form-control @error('default_credit_limit_mode') is-invalid @enderror">
                                                <option value="block" {{ $defaultCreditMode === 'block' ? 'selected' : '' }}>Chặn bán ghi nợ khi vượt hạn mức</option>
                                                <option value="warn" {{ $defaultCreditMode === 'warn' ? 'selected' : '' }}>Chỉ cảnh báo thu ngân trên POS</option>
                                            </select>
                                            @error('default_credit_limit_mode')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-shield-exclamation"></i> Lưu hạn mức công nợ mặc định
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-stars"></i></span>
                                <span>Tích điểm &amp; Đổi điểm khách hàng thân thiết</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('settings.loyalty.update') }}" method="POST">
                                @csrf
                                @method('patch')

                                <div class="form-row mb-3">
                                    <div class="col-lg-6 mb-2">
                                        <input type="hidden" name="loyalty_enabled" value="0">
                                        <div class="custom-control custom-switch">
                                            <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                id="loyalty_enabled"
                                                name="loyalty_enabled"
                                                value="1"
                                                {{ ($settings->loyalty_enabled ?? true) ? 'checked' : '' }}
                                            >
                                            <label class="custom-control-label font-weight-bold" for="loyalty_enabled">
                                                Bật tính năng tích điểm &amp; thanh toán bằng điểm trên POS
                                            </label>
                                        </div>
                                    </div>

                                    <div class="col-lg-6 mb-2">
                                        <input type="hidden" name="loyalty_allow_on_discounted_orders" value="0">
                                        <div class="custom-control custom-switch">
                                            <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                id="loyalty_allow_on_discounted_orders"
                                                name="loyalty_allow_on_discounted_orders"
                                                value="1"
                                                {{ ($settings->loyalty_allow_on_discounted_orders ?? false) ? 'checked' : '' }}
                                            >
                                            <label class="custom-control-label" for="loyalty_allow_on_discounted_orders">
                                                Cho phép tích điểm cho đơn hàng có chiết khấu
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="col-lg-6">
                                        <div class="form-group">
                                            <label for="loyalty_earn_amount" class="font-weight-bold">
                                                Mức chi tiêu để tích 1 điểm (₫) <span class="text-danger">*</span>
                                            </label>
                                            <input
                                                type="text"
                                                data-money-input
                                                class="form-control @error('loyalty_earn_amount') is-invalid @enderror"
                                                id="loyalty_earn_amount"
                                                name="loyalty_earn_amount"
                                                value="{{ old('loyalty_earn_amount', (int) round($settings->loyalty_earn_amount ?? 10000)) }}"
                                                required
                                            >
                                            @error('loyalty_earn_amount')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <small class="form-text text-muted">
                                                Ví dụ: <code>10000</code> nghĩa là cứ 10.000 ₫ thanh toán (không tính phần trả bằng điểm) = cộng 1 điểm (làm tròn xuống phần nguyên).
                                            </small>
                                        </div>
                                    </div>
                                    <div class="col-lg-6">
                                        <div class="form-group">
                                            <label for="loyalty_point_value" class="font-weight-bold">
                                                Giá trị quy đổi 1 điểm khi thanh toán (₫) <span class="text-danger">*</span>
                                            </label>
                                            <input
                                                type="text"
                                                data-money-input
                                                class="form-control @error('loyalty_point_value') is-invalid @enderror"
                                                id="loyalty_point_value"
                                                name="loyalty_point_value"
                                                value="{{ old('loyalty_point_value', (int) round($settings->loyalty_point_value ?? 1000)) }}"
                                                required
                                            >
                                            @error('loyalty_point_value')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <small class="form-text text-muted">
                                                Ví dụ: <code>1000</code> nghĩa là 1 điểm trừ được 1.000 ₫ trên hóa đơn (không phát sinh dòng tiền Sổ quỹ).
                                            </small>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-stars"></i> Lưu cài đặt tích điểm
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>

                {{-- TAB 6: Thuế & Hóa đơn điện tử --}}
                <section
                    class="nd-settings-panel"
                    id="settings-panel-tax"
                    role="tabpanel"
                    aria-labelledby="settings-tab-tax"
                    data-settings-panel="tax"
                    hidden
                >
                    <div class="card" id="tax-settings-card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-calculator"></i></span>
                                <span>Thông tin thuế, Ngưỡng doanh thu &amp; Nhóm ngành thuế</span>
                            </h5>
                            <span class="nd-status-badge nd-status-badge--warning">Số liệu ước tính tham khảo theo cấu hình của cửa hàng</span>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-light border mb-3">
                                <i class="bi bi-info-circle text-primary mr-1"></i>
                                <strong>Số liệu ước tính tham khảo theo cấu hình của cửa hàng.</strong>
                                Các tỷ lệ % và ngưỡng cảnh báo dưới đây hoàn toàn do cửa hàng / kế toán tự thiết lập theo tình hình thực tế.
                            </div>

                            <form action="{{ route('settings.tax.update') }}" method="POST" class="mb-4">
                                @csrf
                                @method('patch')

                                <div class="form-row">
                                    <div class="col-lg-3 col-md-6">
                                        <div class="form-group">
                                            <label for="tax_code" class="font-weight-bold">Mã số thuế (MST)</label>
                                            <input
                                                type="text"
                                                class="form-control @error('tax_code') is-invalid @enderror"
                                                id="tax_code"
                                                name="tax_code"
                                                placeholder="VD: 0123456789 hoặc 0123456789-001"
                                                value="{{ old('tax_code', $settings->tax_code) }}"
                                            >
                                            @error('tax_code')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <small class="form-text text-muted">Định dạng 10 số hoặc 13 số có gạch ngang.</small>
                                        </div>
                                    </div>

                                    <div class="col-lg-3 col-md-6">
                                        <div class="form-group">
                                            <label for="business_type" class="font-weight-bold">Loại hình kinh doanh</label>
                                            <select name="business_type" id="business_type" class="form-control @error('business_type') is-invalid @enderror">
                                                <option value="">-- Chưa chọn --</option>
                                                @foreach(\Modules\Setting\Entities\Setting::BUSINESS_TYPES as $bKey => $bLabel)
                                                    <option value="{{ $bKey }}" {{ old('business_type', $settings->business_type) === $bKey ? 'selected' : '' }}>
                                                        {{ $bLabel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('business_type')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-lg-3 col-md-6">
                                        <div class="form-group">
                                            <label for="tax_method" class="font-weight-bold">Phương pháp tính thuế</label>
                                            <select name="tax_method" id="tax_method" class="form-control @error('tax_method') is-invalid @enderror">
                                                <option value="">-- Chưa chọn --</option>
                                                @foreach(\Modules\Setting\Entities\Setting::TAX_METHODS as $mKey => $mLabel)
                                                    <option value="{{ $mKey }}" {{ old('tax_method', $settings->tax_method) === $mKey ? 'selected' : '' }}>
                                                        {{ $mLabel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('tax_method')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-lg-3 col-md-6">
                                        <div class="form-group">
                                            <label for="primary_industry" class="font-weight-bold">Ngành nghề kinh doanh chính</label>
                                            <input
                                                type="text"
                                                class="form-control @error('primary_industry') is-invalid @enderror"
                                                id="primary_industry"
                                                name="primary_industry"
                                                placeholder="VD: Bán lẻ hàng tạp hóa, đồ uống"
                                                value="{{ old('primary_industry', $settings->primary_industry) }}"
                                            >
                                            @error('primary_industry')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="col-lg-4 col-md-6">
                                        <div class="form-group">
                                            <label for="tax_revenue_threshold" class="font-weight-bold">Ngưỡng cảnh báo doanh thu năm (₫)</label>
                                            <input
                                                type="text"
                                                data-money-input
                                                class="form-control @error('tax_revenue_threshold') is-invalid @enderror"
                                                id="tax_revenue_threshold"
                                                name="tax_revenue_threshold"
                                                placeholder="Nhập mức doanh thu năm cần theo dõi (Để trống = tắt)"
                                                value="{{ old('tax_revenue_threshold', $settings->tax_revenue_threshold !== null ? (int) round($settings->tax_revenue_threshold) : '') }}"
                                            >
                                            @error('tax_revenue_threshold')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <small class="form-text text-muted">
                                                Khi cấu hình &gt; 0, bảng điều khiển cảnh báo vàng ở mốc &gt;= 80% và cảnh báo đỏ ở mốc &gt;= 100%.
                                            </small>
                                        </div>
                                    </div>

                                    <div class="col-lg-8 col-md-6">
                                        <div class="form-group">
                                            <label for="tax_threshold_note" class="font-weight-bold">Ghi chú tham chiếu ngưỡng (do kế toán / chủ cửa hàng tự ghi)</label>
                                            <input
                                                type="text"
                                                class="form-control @error('tax_threshold_note') is-invalid @enderror"
                                                id="tax_threshold_note"
                                                name="tax_threshold_note"
                                                placeholder="Nhập ghi chú nội bộ hoặc văn bản tham chiếu do kế toán cung cấp..."
                                                value="{{ old('tax_threshold_note', $settings->tax_threshold_note) }}"
                                            >
                                            @error('tax_threshold_note')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-0 d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check2-circle"></i> Lưu thông tin thuế &amp; ngưỡng cảnh báo
                                    </button>
                                    @can('access_reports')
                                        <a href="{{ route('reports.tax-revenue') }}" class="btn btn-outline-primary">
                                            <i class="bi bi-bar-chart-steps"></i> Xem báo cáo doanh thu theo nhóm ngành thuế
                                        </a>
                                    @endcan
                                </div>
                            </form>

                            <hr>

                            <h6 class="font-weight-bold mb-2">Danh mục nhóm ngành thuế &amp; tỷ lệ % cấu hình</h6>
                            <p class="text-muted small mb-3">
                                Thiết lập các nhóm ngành thuế để gắn cho Danh mục hoặc Sản phẩm. Sản phẩm để trống sẽ kế thừa từ Danh mục của nó, nếu vẫn trống sẽ dùng nhóm được đánh dấu <strong>Mặc định</strong>.
                            </p>

                            @php($taxGroupFormMarker = old('_tax_group_form'))
                            <form action="{{ route('settings.tax-groups.store') }}" method="POST" class="border rounded p-3 bg-light mb-3">
                                @csrf
                                {{-- Identifies which tax-group form failed validation (all of them share field names). --}}
                                <input type="hidden" name="_tax_group_form" value="store">
                                <div class="form-row align-items-end">
                                    <div class="col-lg-2 col-md-4 mb-2">
                                        <label class="small font-weight-bold mb-1">Mã nhóm <span class="text-danger">*</span></label>
                                        <input type="text" name="code" value="{{ $taxGroupFormMarker === 'store' ? old('code') : '' }}" class="form-control form-control-sm text-uppercase {{ $taxGroupFormMarker === 'store' && $errors->has('code') ? 'is-invalid' : '' }}" placeholder="VD: NHOM_01" required>
                                    </div>
                                    <div class="col-lg-3 col-md-8 mb-2">
                                        <label class="small font-weight-bold mb-1">Tên nhóm ngành <span class="text-danger">*</span></label>
                                        <input type="text" name="name" value="{{ $taxGroupFormMarker === 'store' ? old('name') : '' }}" class="form-control form-control-sm {{ $taxGroupFormMarker === 'store' && $errors->has('name') ? 'is-invalid' : '' }}" placeholder="Tên nhóm ngành cấu hình" required>
                                    </div>
                                    <div class="col-lg-2 col-md-4 mb-2">
                                        <label class="small font-weight-bold mb-1">% GTGT <span class="text-danger">*</span></label>
                                        <input type="number" name="vat_rate" min="0" max="100" step="0.01" class="form-control form-control-sm {{ $taxGroupFormMarker === 'store' && $errors->has('vat_rate') ? 'is-invalid' : '' }}" value="{{ $taxGroupFormMarker === 'store' ? old('vat_rate', 0) : 0 }}" required>
                                    </div>
                                    <div class="col-lg-2 col-md-4 mb-2">
                                        <label class="small font-weight-bold mb-1">% TNCN <span class="text-danger">*</span></label>
                                        <input type="number" name="pit_rate" min="0" max="100" step="0.01" class="form-control form-control-sm {{ $taxGroupFormMarker === 'store' && $errors->has('pit_rate') ? 'is-invalid' : '' }}" value="{{ $taxGroupFormMarker === 'store' ? old('pit_rate', 0) : 0 }}" required>
                                    </div>
                                    <div class="col-lg-3 col-md-4 mb-2">
                                        <label class="small font-weight-bold mb-1">Ghi chú</label>
                                        <input type="text" name="note" value="{{ $taxGroupFormMarker === 'store' ? old('note') : '' }}" class="form-control form-control-sm" placeholder="Ghi chú tùy chọn">
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap justify-content-between align-items-center mt-1">
                                    <div class="d-flex align-items-center">
                                        <input type="hidden" name="is_default" value="0">
                                        <div class="custom-control custom-checkbox mr-3">
                                            <input type="checkbox" class="custom-control-input" id="new_tax_group_default" name="is_default" value="1">
                                            <label class="custom-control-label small font-weight-bold" for="new_tax_group_default">Đặt làm nhóm mặc định</label>
                                        </div>
                                        <input type="hidden" name="is_active" value="0">
                                        <div class="custom-control custom-checkbox">
                                            <input type="checkbox" class="custom-control-input" id="new_tax_group_active" name="is_active" value="1" checked>
                                            <label class="custom-control-label small" for="new_tax_group_active">Đang kích hoạt</label>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-primary font-weight-bold">
                                        <i class="bi bi-plus-circle"></i> Thêm nhóm ngành thuế
                                    </button>
                                </div>
                            </form>

                            <div class="table-responsive">
                                <table class="table table-bordered table-sm mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th style="width: 120px;">Mã nhóm</th>
                                            <th>Tên nhóm ngành</th>
                                            <th style="width: 105px;" class="text-right">% GTGT</th>
                                            <th style="width: 105px;" class="text-right">% TNCN</th>
                                            <th style="width: 110px;" class="text-center">Mặc định</th>
                                            <th style="width: 110px;" class="text-center">Trạng thái</th>
                                            <th>Ghi chú</th>
                                            <th style="width: 210px;" class="text-center">Thao tác</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($taxIndustryGroups ?? [] as $tGroup)
                                            @php($tGroupFailed = $taxGroupFormMarker === 'update-' . $tGroup->id)
                                            <tr>
                                                <td>
                                                    <input type="text" name="code" form="tax-group-update-{{ $tGroup->id }}" class="form-control form-control-sm text-uppercase{{ $tGroupFailed && $errors->has('code') ? ' is-invalid' : '' }}" value="{{ $tGroupFailed ? old('code', $tGroup->code) : $tGroup->code }}" required>
                                                </td>
                                                <td>
                                                    <input type="text" name="name" form="tax-group-update-{{ $tGroup->id }}" class="form-control form-control-sm{{ $tGroupFailed && $errors->has('name') ? ' is-invalid' : '' }}" value="{{ $tGroupFailed ? old('name', $tGroup->name) : $tGroup->name }}" required>
                                                </td>
                                                <td>
                                                    <input type="number" name="vat_rate" form="tax-group-update-{{ $tGroup->id }}" min="0" max="100" step="0.01" class="form-control form-control-sm text-right{{ $tGroupFailed && $errors->has('vat_rate') ? ' is-invalid' : '' }}" value="{{ $tGroupFailed ? old('vat_rate', $tGroup->vat_rate) : $tGroup->vat_rate }}" required>
                                                </td>
                                                <td>
                                                    <input type="number" name="pit_rate" form="tax-group-update-{{ $tGroup->id }}" min="0" max="100" step="0.01" class="form-control form-control-sm text-right{{ $tGroupFailed && $errors->has('pit_rate') ? ' is-invalid' : '' }}" value="{{ $tGroupFailed ? old('pit_rate', $tGroup->pit_rate) : $tGroup->pit_rate }}" required>
                                                </td>
                                                <td class="text-center align-middle">
                                                    <input type="hidden" name="is_default" form="tax-group-update-{{ $tGroup->id }}" value="0">
                                                    <input type="checkbox" name="is_default" form="tax-group-update-{{ $tGroup->id }}" value="1" {{ $tGroup->is_default ? 'checked' : '' }} title="Nhóm mặc định">
                                                </td>
                                                <td class="text-center align-middle">
                                                    <input type="hidden" name="is_active" form="tax-group-update-{{ $tGroup->id }}" value="{{ $tGroup->is_active ? '1' : '0' }}">
                                                    <span class="badge badge-{{ $tGroup->is_active ? 'success' : 'secondary' }}">
                                                        {{ $tGroup->is_active ? 'Đang bật' : 'Tạm ngưng' }}
                                                    </span>
                                                </td>
                                                <td>
                                                    <input type="text" name="note" form="tax-group-update-{{ $tGroup->id }}" class="form-control form-control-sm" value="{{ $tGroupFailed ? old('note', $tGroup->note) : $tGroup->note }}">
                                                </td>
                                                <td class="text-center align-middle text-nowrap">
                                                    <form id="tax-group-update-{{ $tGroup->id }}" action="{{ route('settings.tax-groups.update', $tGroup->id) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        @method('patch')
                                                        <input type="hidden" name="_tax_group_form" value="update-{{ $tGroup->id }}">
                                                        <button type="submit" class="btn btn-sm btn-primary" title="Lưu cập nhật">
                                                            <i class="bi bi-save"></i> Lưu
                                                        </button>
                                                    </form>
                                                    <form action="{{ route('settings.tax-groups.toggle', $tGroup->id) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        @method('patch')
                                                        <button type="submit" class="btn btn-sm btn-outline-{{ $tGroup->is_active ? 'warning' : 'success' }}" title="{{ $tGroup->is_active ? 'Tạm ngưng' : 'Kích hoạt' }}">
                                                            {{ $tGroup->is_active ? 'Tắt' : 'Bật' }}
                                                        </button>
                                                    </form>
                                                    <form action="{{ route('settings.tax-groups.destroy', $tGroup->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Xóa nhóm ngành thuế này? Các sản phẩm/danh mục đang gắn sẽ trở về kế thừa mặc định.');">
                                                        @csrf
                                                        @method('delete')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Xóa nhóm">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="text-center text-muted py-3">
                                                    Chưa có nhóm ngành thuế nào được thiết lập. Hãy thêm nhóm ngành và tỷ lệ % cấu hình ở biểu mẫu phía trên.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    @php($einvoiceConfigured = trim((string) config('services.einvoice.base_url', '')) !== '' && trim((string) config('services.einvoice.api_key', '')) !== '')
                    @php($currentEInvoiceMode = old('einvoice_issue_mode', $settings->einvoice_issue_mode ?: 'manual'))
                    <div class="card" id="einvoice-settings-card">
                        <div class="card-header nd-settings-card-header">
                            <h5 class="nd-settings-card-title">
                                <span class="nd-settings-card-title__icon" aria-hidden="true"><i class="bi bi-file-earmark-check"></i></span>
                                <span>Hóa đơn điện tử (HĐĐT)</span>
                            </h5>
                            <span class="nd-status-badge nd-status-badge--{{ $einvoiceConfigured ? 'success' : 'warning' }}">
                                {{ $einvoiceConfigured ? 'Đã kết nối cấu hình nhà cung cấp HĐĐT' : 'Chưa cấu hình tài khoản nhà cung cấp HĐĐT' }}
                            </span>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('settings.einvoice.update') }}" method="POST">
                                @csrf
                                @method('patch')
                                <p class="text-muted mb-3">
                                    Khóa xác thực (<code>EINVOICE_BASE_URL</code>, <code>EINVOICE_API_KEY</code>, <code>EINVOICE_SECRET</code>, <code>EINVOICE_TEMPLATE_CODE</code>, <code>EINVOICE_SERIES</code>) được bảo mật trong biến môi trường máy chủ. Người mua mặc định khi không nhập thông tin là <strong>"Người mua không lấy hóa đơn"</strong>.
                                </p>

                                <div class="form-row">
                                    <div class="col-lg-6">
                                        <div class="form-group">
                                            <label for="einvoice_issue_mode" class="font-weight-bold">Chế độ phát hành hóa đơn điện tử</label>
                                            <select name="einvoice_issue_mode" id="einvoice_issue_mode" class="form-control @error('einvoice_issue_mode') is-invalid @enderror">
                                                @foreach(\Modules\Sale\Services\EInvoiceService::ISSUE_MODES as $modeKey => $modeLabel)
                                                    <option value="{{ $modeKey }}" {{ $currentEInvoiceMode === $modeKey ? 'selected' : '' }}>
                                                        {{ $modeLabel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('einvoice_issue_mode')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-0 d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-file-earmark-check"></i> Lưu chế độ HĐĐT
                                    </button>
                                    @can('access_einvoices')
                                        <a href="{{ route('einvoices.index') }}" class="btn btn-outline-primary">
                                            <i class="bi bi-receipt-cutoff"></i> Quản lý &amp; phát hành HĐĐT cuối ngày
                                        </a>
                                    @endcan
                                </div>
                            </form>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
@endsection
