<?php

use Illuminate\Support\Str;

if (!function_exists('settings')) {
    function settings() {
        $settings = cache()->remember('settings', 24*60, function () {
            return \Modules\Setting\Entities\Setting::firstOrFail();
        });

        return $settings;
    }
}

if (!function_exists('format_currency')) {
    function format_currency($value, $format = true) {
        if (!$format) {
            return $value;
        }

        $settings = settings();
        $position = $settings->default_currency_position;
        $symbol = $settings->currency->symbol;
        $decimal_separator = $settings->currency->decimal_separator;
        $thousand_separator = $settings->currency->thousand_separator;

        $formatted_value = number_format((float) $value, 0, $decimal_separator, $thousand_separator) . " " . $symbol;
        return $formatted_value;
    }
}

if (!function_exists('make_reference_id')) {
    function make_reference_id($prefix, $number) {
        $padded_text = $prefix . '-' . str_pad($number, 5, 0, STR_PAD_LEFT);

        return $padded_text;
    }
}

if (!function_exists('array_merge_numeric_values')) {
    function array_merge_numeric_values() {
        $arrays = func_get_args();
        $merged = array();
        foreach ($arrays as $array) {
            foreach ($array as $key => $value) {
                if (!is_numeric($value)) {
                    continue;
                }
                if (!isset($merged[$key])) {
                    $merged[$key] = $value;
                } else {
                    $merged[$key] += $value;
                }
            }
        }

        return $merged;
    }
}

if (!function_exists('normalize_vietqr_account_name')) {
    function normalize_vietqr_account_name(?string $name): string
    {
        if ($name === null || trim($name) === '') {
            return '';
        }

        $ascii = Str::upper(Str::ascii($name));
        $cleaned = preg_replace('/[^A-Z0-9 ]/', ' ', $ascii) ?? '';
        $collapsed = preg_replace('/\s+/', ' ', trim($cleaned)) ?? '';

        return $collapsed;
    }
}

if (!function_exists('sanitize_vietqr_add_info')) {
    function sanitize_vietqr_add_info(?string $addInfo): string
    {
        if ($addInfo === null || trim($addInfo) === '') {
            return '';
        }

        $ascii = Str::ascii($addInfo);
        $cleaned = preg_replace('/[^A-Za-z0-9 ]/', ' ', $ascii) ?? '';
        $collapsed = preg_replace('/\s+/', ' ', trim($cleaned)) ?? '';

        return trim(substr($collapsed, 0, 25));
    }
}

if (!function_exists('make_pos_payment_ref')) {
    function make_pos_payment_ref(?string $clientUuid): ?string
    {
        if ($clientUuid === null || trim($clientUuid) === '') {
            return null;
        }

        $alnum = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $clientUuid) ?? '');
        if ($alnum === '') {
            return null;
        }

        return 'ND' . substr($alnum, 0, 8);
    }
}

if (!function_exists('vietqr_image_url')) {
    function vietqr_image_url(int $amountVnd, string $addInfo, ?array $account = null): ?string
    {
        if ($account === null) {
            $s = settings();
            $enabled = (bool) ($s->vietqr_enabled ?? true);
            $bin = trim((string) ($s->bank_bin ?? ''));
            $accountNo = preg_replace('/[^A-Za-z0-9]/', '', (string) ($s->bank_account_no ?? '')) ?? '';
            $accountName = normalize_vietqr_account_name((string) ($s->bank_account_name ?? ''));
            $template = trim((string) ($s->vietqr_template ?: 'compact2')) ?: 'compact2';
        } else {
            $enabled = array_key_exists('enabled', $account)
                ? (bool) $account['enabled']
                : (array_key_exists('vietqr_enabled', $account) ? (bool) $account['vietqr_enabled'] : true);
            $bin = trim((string) ($account['bin'] ?? $account['bank_bin'] ?? ''));
            $accountNo = preg_replace('/[^A-Za-z0-9]/', '', (string) ($account['account_no'] ?? $account['bank_account_no'] ?? '')) ?? '';
            $accountName = normalize_vietqr_account_name((string) ($account['account_name'] ?? $account['bank_account_name'] ?? ''));
            $template = trim((string) ($account['template'] ?? $account['vietqr_template'] ?? 'compact2')) ?: 'compact2';
        }

        if (!$enabled || $bin === '' || $accountNo === '') {
            return null;
        }

        $safeAmount = max(0, $amountVnd);
        $safeAddInfo = sanitize_vietqr_add_info($addInfo);

        $queryParams = [
            'amount' => $safeAmount,
            'addInfo' => $safeAddInfo,
        ];

        if ($accountName !== '') {
            $queryParams['accountName'] = $accountName;
        }

        $queryString = http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);

        return sprintf(
            'https://img.vietqr.io/image/%s-%s-%s.png?%s',
            rawurlencode($bin),
            rawurlencode($accountNo),
            rawurlencode($template),
            $queryString
        );
    }
}

if (!function_exists('so_tien_bang_chu')) {
    function so_tien_bang_chu(int $vnd): string
    {
        return \App\Support\VietnameseMoneyReader::read($vnd);
    }
}

if (!function_exists('format_payment_method_vi')) {
    function format_payment_method_vi(?string $method): string
    {
        $raw = trim((string) $method);
        if ($raw === '') {
            return '—';
        }

        $map = [
            'cash' => 'Tiền mặt',
            'cod' => 'Thanh toán khi nhận hàng (COD)',
            'bank transfer' => 'Chuyển khoản',
            'bank_transfer' => 'Chuyển khoản',
            'credit card' => 'Thẻ tín dụng',
            'card' => 'Quẹt thẻ',
            'cheque' => 'Séc',
            'e-wallet' => 'Ví điện tử',
            'ewallet' => 'Ví điện tử',
            'points' => 'Điểm tích lũy',
            'debt' => 'Ghi nợ',
            'credit' => 'Ghi nợ',
            'other' => 'Khác',
        ];

        return $map[strtolower($raw)] ?? __($raw);
    }
}
