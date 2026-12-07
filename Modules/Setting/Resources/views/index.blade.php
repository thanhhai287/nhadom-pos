@extends('layouts.app')

@section('title', 'Cài đặt hệ thống')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Cài đặt hệ thống</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-lg-12">
                @include('utils.alerts')
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Thông tin cửa hàng</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('settings.update') }}" method="POST">
                            @csrf
                            @method('patch')
                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="company_name">Tên cửa hàng <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="company_name" value="{{ $settings->company_name }}" required>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="company_email">Email cửa hàng <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="company_email" value="{{ $settings->company_email }}" required>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="company_phone">Số điện thoại <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="company_phone" value="{{ $settings->company_phone }}" required>
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="default_currency_id">Tiền tệ mặc định <span class="text-danger">*</span></label>
                                        <select name="default_currency_id" id="default_currency_id" class="form-control" required>
                                            @foreach(\Modules\Currency\Entities\Currency::all() as $currency)
                                                <option {{ $settings->default_currency_id == $currency->id ? 'selected' : '' }} value="{{ $currency->id }}">{{ $currency->currency_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="default_currency_position">Vị trí ký hiệu tiền tệ <span class="text-danger">*</span></label>
                                        <select name="default_currency_position" id="default_currency_position" class="form-control" required>
                                            <option {{ $settings->default_currency_position == 'prefix' ? 'selected' : '' }} value="prefix">Trước số tiền</option>
                                            <option {{ $settings->default_currency_position == 'suffix' ? 'selected' : '' }} value="suffix">Sau số tiền</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="notification_email">Email nhận thông báo <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="notification_email" value="{{ $settings->notification_email }}" required>
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-12">
                                    <div class="form-group">
                                        <label for="company_address">Địa chỉ cửa hàng <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="company_address" value="{{ $settings->company_address }}">
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <button type="submit" class="btn btn-primary"><i class="bi bi-check"></i> Lưu thông tin cửa hàng</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">Tài khoản nhận tiền (VietQR động)</h5>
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
                                        <select name="bank_bin" id="bank_bin" class="form-control">
                                            <option value="">-- Chọn ngân hàng --</option>
                                            @foreach($vietqrBanks ?? [] as $bank)
                                                <option
                                                    value="{{ $bank['bin'] }}"
                                                    {{ $settings->bank_bin === $bank['bin'] ? 'selected' : '' }}
                                                >
                                                    {{ $bank['shortName'] }} ({{ $bank['bin'] }}) — {{ $bank['name'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="bank_account_no">Số tài khoản nhận tiền</label>
                                        <input
                                            type="text"
                                            class="form-control"
                                            id="bank_account_no"
                                            name="bank_account_no"
                                            placeholder="VD: 1234567890"
                                            value="{{ $settings->bank_account_no }}"
                                        >
                                    </div>
                                </div>

                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="bank_account_name">Tên chủ tài khoản (IN HOA, không dấu)</label>
                                        <input
                                            type="text"
                                            class="form-control text-uppercase"
                                            id="bank_account_name"
                                            name="bank_account_name"
                                            placeholder="VD: NGUYEN VAN A"
                                            value="{{ $settings->bank_account_name }}"
                                        >
                                        <small class="form-text text-muted">Hệ thống tự động chuẩn hóa IN HOA không dấu khi lưu.</small>
                                    </div>
                                </div>

                                <div class="col-lg-2">
                                    <div class="form-group">
                                        <label for="vietqr_template">Mẫu khung QR</label>
                                        <select name="vietqr_template" id="vietqr_template" class="form-control">
                                            @foreach(['compact2' => 'Compact 2 (Mặc định)', 'compact' => 'Compact', 'qr_only' => 'Chỉ mã QR', 'print' => 'Bản in đầy đủ'] as $tplKey => $tplLabel)
                                                <option value="{{ $tplKey }}" {{ ($settings->vietqr_template ?: 'compact2') === $tplKey ? 'selected' : '' }}>
                                                    {{ $tplLabel }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <button type="submit" class="btn btn-success">
                                    <i class="bi bi-qr-code"></i> Lưu cài đặt VietQR
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0">Mẫu in hóa đơn bán hàng (K57 / K80 / A4)</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('settings.receipt.update') }}" method="POST">
                            @csrf
                            @method('patch')

                            <div class="form-row">
                                <div class="col-lg-3">
                                    <div class="form-group">
                                        <label for="receipt_paper_size">Khổ giấy in mặc định</label>
                                        <select name="receipt_paper_size" id="receipt_paper_size" class="form-control">
                                            @foreach(['k80' => 'Khổ nhiệt K80 (80mm — Mặc định)', 'k57' => 'Khổ nhiệt K57 (57mm)', 'a4' => 'Khổ giấy A4'] as $sizeKey => $sizeLabel)
                                                <option value="{{ $sizeKey }}" {{ ($settings->receipt_paper_size ?: 'k80') === $sizeKey ? 'selected' : '' }}>
                                                    {{ $sizeLabel }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="col-lg-9">
                                    <div class="form-group">
                                        <label for="receipt_thank_you_message">Lời cảm ơn cuối hóa đơn</label>
                                        <input
                                            type="text"
                                            class="form-control"
                                            id="receipt_thank_you_message"
                                            name="receipt_thank_you_message"
                                            maxlength="255"
                                            placeholder="Cảm ơn quý khách và hẹn gặp lại!"
                                            value="{{ $settings->receipt_thank_you_message ?? 'Cảm ơn quý khách và hẹn gặp lại!' }}"
                                        >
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
                                <button type="submit" class="btn btn-info text-white">
                                    <i class="bi bi-printer"></i> Lưu cài đặt mẫu in
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header bg-dark text-white">
                        <h5 class="mb-0">Vận hành POS &amp; Ca bán hàng</h5>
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
                                        @php($currentCosting = $settings->costing_method ?: 'weighted_average')
                                        <select name="costing_method" id="costing_method" class="form-control">
                                            <option value="weighted_average" {{ $currentCosting === 'weighted_average' ? 'selected' : '' }}>
                                                Giá vốn bình quân gia quyền (Tự động tính lại khi nhập hàng)
                                            </option>
                                            <option value="fixed" {{ $currentCosting === 'fixed' ? 'selected' : '' }}>
                                                Giá vốn cố định (Giữ nguyên giá vốn hiện tại)
                                            </option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <button type="submit" class="btn btn-dark">
                                    <i class="bi bi-clock"></i> Lưu cài đặt vận hành POS
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header bg-warning text-dark">
                        <h5 class="mb-0">Ánh xạ phương thức thanh toán vào Sổ quỹ</h5>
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
                                    'cash_account_cash_id' => ['Tiền mặt (Cash)', '-- Mặc định: Quỹ tiền mặt --'],
                                    'cash_account_bank_transfer_id' => ['Chuyển khoản (Bank Transfer)', '-- Mặc định: Tài khoản ngân hàng --'],
                                    'cash_account_card_id' => ['Quẹt thẻ (Card)', '-- Mặc định: Tài khoản ngân hàng --'],
                                    'cash_account_ewallet_id' => ['Ví điện tử (E-Wallet)', '-- Mặc định: Ví điện tử --'],
                                ] as $fieldName => [$fieldLabel, $placeholder])
                                    <div class="col-lg-3 col-md-6">
                                        <div class="form-group">
                                            <label for="{{ $fieldName }}" class="font-weight-bold">{{ $fieldLabel }}</label>
                                            <select name="{{ $fieldName }}" id="{{ $fieldName }}" class="form-control">
                                                <option value="">{{ $placeholder }}</option>
                                                @foreach($cashAccounts ?? [] as $acc)
                                                    <option value="{{ $acc->id }}" {{ (int) ($settings->{$fieldName} ?? 0) === (int) $acc->id ? 'selected' : '' }}>
                                                        {{ $acc->name }} ({{ $acc->type_label }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="form-group mb-0">
                                <button type="submit" class="btn btn-warning font-weight-bold">
                                    <i class="bi bi-wallet2"></i> Lưu ánh xạ Sổ quỹ
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header bg-danger text-white">
                        <h5 class="mb-0">Hạn mức công nợ khách hàng mặc định</h5>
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
                                            type="number"
                                            min="0"
                                            step="1"
                                            class="form-control"
                                            id="default_credit_limit_amount"
                                            name="default_credit_limit_amount"
                                            placeholder="VD: 5000000 (Để trống = không giới hạn)"
                                            value="{{ $settings->default_credit_limit_amount !== null ? (int) round($settings->default_credit_limit_amount) : '' }}"
                                        >
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="default_credit_limit_days" class="font-weight-bold">Hạn mức nợ theo số ngày quá hạn (ngày)</label>
                                        <input
                                            type="number"
                                            min="0"
                                            step="1"
                                            class="form-control"
                                            id="default_credit_limit_days"
                                            name="default_credit_limit_days"
                                            placeholder="VD: 30 (Để trống = không giới hạn)"
                                            value="{{ $settings->default_credit_limit_days }}"
                                        >
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="default_credit_limit_mode" class="font-weight-bold">Chế độ xử lý khi vượt hạn mức</label>
                                        @php($defaultCreditMode = $settings->default_credit_limit_mode ?: 'block')
                                        <select name="default_credit_limit_mode" id="default_credit_limit_mode" class="form-control">
                                            <option value="block" {{ $defaultCreditMode === 'block' ? 'selected' : '' }}>Chặn bán ghi nợ (Block)</option>
                                            <option value="warn" {{ $defaultCreditMode === 'warn' ? 'selected' : '' }}>Cảnh báo thu ngân trên POS (Warn)</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <button type="submit" class="btn btn-danger font-weight-bold">
                                    <i class="bi bi-shield-exclamation"></i> Lưu hạn mức công nợ mặc định
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Tích điểm &amp; Đổi điểm khách hàng thân thiết (Loyalty)</h5>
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
                                            type="number"
                                            min="1"
                                            step="1"
                                            class="form-control"
                                            id="loyalty_earn_amount"
                                            name="loyalty_earn_amount"
                                            value="{{ (int) round($settings->loyalty_earn_amount ?? 10000) }}"
                                            required
                                        >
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
                                            type="number"
                                            min="1"
                                            step="1"
                                            class="form-control"
                                            id="loyalty_point_value"
                                            name="loyalty_point_value"
                                            value="{{ (int) round($settings->loyalty_point_value ?? 1000) }}"
                                            required
                                        >
                                        <small class="form-text text-muted">
                                            Ví dụ: <code>1000</code> nghĩa là 1 điểm trừ được 1.000 ₫ trên hóa đơn (không phát sinh dòng tiền Sổ quỹ).
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <button type="submit" class="btn btn-primary font-weight-bold">
                                    <i class="bi bi-stars"></i> Lưu cài đặt tích điểm
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-12">
                @if (session()->has('settings_smtp_message'))
                    <div class="alert alert-warning alert-dismissible fade show" role="alert">
                        <div class="alert-body">
                            <span>{{ session('settings_smtp_message') }}</span>
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                <span aria-hidden="true">×</span>
                            </button>
                        </div>
                    </div>
                @endif
                <div class="card">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0">Cấu hình gửi Email (SMTP)</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('settings.smtp.update') }}" method="POST">
                            @csrf
                            @method('patch')
                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="mail_mailer">MAIL_MAILER <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="mail_mailer" value="{{ env('MAIL_MAILER') }}" required>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="mail_host">MAIL_HOST <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="mail_host" value="{{ env('MAIL_HOST') }}" required>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="mail_port">MAIL_PORT <span class="text-danger">*</span></label>
                                        <input type="number" class="form-control" name="mail_port" value="{{ env('MAIL_PORT') }}" required>
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="mail_username">MAIL_USERNAME</label>
                                        <input type="text" class="form-control" name="mail_username" value="{{ env('MAIL_USERNAME') }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="mail_password">MAIL_PASSWORD</label>
                                        <input type="password" class="form-control" name="mail_password" value="{{ env('MAIL_PASSWORD') }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group">
                                        <label for="mail_encryption">MAIL_ENCRYPTION</label>
                                        <input type="text" class="form-control" name="mail_encryption" value="{{ env('MAIL_ENCRYPTION') }}">
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="mail_from_address">MAIL_FROM_ADDRESS</label>
                                        <input type="email" class="form-control" name="mail_from_address" value="{{ env('MAIL_FROM_ADDRESS') }}">
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="mail_from_name">MAIL_FROM_NAME <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="mail_from_name" value="{{ env('MAIL_FROM_NAME') }}" required>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <button type="submit" class="btn btn-secondary"><i class="bi bi-check"></i> Lưu cấu hình Email</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
