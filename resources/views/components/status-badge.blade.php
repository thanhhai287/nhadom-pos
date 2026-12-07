@props([
    'status' => '',
    'label' => null,
    'variant' => null,
])

@php
    $rawStatus = trim((string) $status);
    $key = strtolower($rawStatus);

    $catalog = [
        // Payment statuses
        'paid' => ['label' => 'Đã thanh toán', 'variant' => 'success'],
        'partial' => ['label' => 'Thanh toán một phần', 'variant' => 'warning'],
        'unpaid' => ['label' => 'Chưa thanh toán', 'variant' => 'danger'],

        // Order / Document statuses
        'completed' => ['label' => 'Hoàn thành', 'variant' => 'success'],
        'pending' => ['label' => 'Chờ xử lý', 'variant' => 'info'],
        'ordered' => ['label' => 'Đã đặt hàng', 'variant' => 'primary'],
        'shipped' => ['label' => 'Đang giao', 'variant' => 'primary'],
        'sent' => ['label' => 'Đã gửi', 'variant' => 'info'],
        'cancelled' => ['label' => 'Đã hủy', 'variant' => 'danger'],
        'canceled' => ['label' => 'Đã hủy', 'variant' => 'danger'],

        // Inventory / Shift / E-Invoice / Entity statuses
        'draft' => ['label' => 'Nháp', 'variant' => 'secondary'],
        'balanced' => ['label' => 'Đã cân bằng', 'variant' => 'success'],
        'open' => ['label' => 'Đang mở', 'variant' => 'info'],
        'closed' => ['label' => 'Đã đóng', 'variant' => 'secondary'],
        'issued' => ['label' => 'Đã phát hành', 'variant' => 'success'],
        'replaced' => ['label' => 'Đã thay thế', 'variant' => 'warning'],
        'failed' => ['label' => 'Lỗi', 'variant' => 'danger'],
        'error' => ['label' => 'Lỗi', 'variant' => 'danger'],
        'active' => ['label' => 'Đang hoạt động', 'variant' => 'success'],
        'inactive' => ['label' => 'Ngừng hoạt động', 'variant' => 'secondary'],
        'deactivated' => ['label' => 'Ngừng hoạt động', 'variant' => 'secondary'],
    ];

    $matched = $catalog[$key] ?? null;
    $resolvedLabel = $label ?? ($matched['label'] ?? ($rawStatus !== '' ? __($rawStatus) : '—'));
    $resolvedVariant = $variant ?? ($matched['variant'] ?? 'secondary');
@endphp

<span {{ $attributes->merge(['class' => "nd-status-badge nd-status-badge--{$resolvedVariant} badge badge-{$resolvedVariant}"]) }}>{{ $resolvedLabel }}</span>
