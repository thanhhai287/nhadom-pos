@props([
    'amount' => null,
    'value' => null,
    'colored' => false,
    'signed' => false,
])

@php
    $numeric = (float) ($amount ?? $value ?? 0);
    $formatted = format_currency($numeric);

    if ($signed && $numeric > 0) {
        $formatted = '+' . $formatted;
    }

    $classes = ['nd-money'];
    if ($colored) {
        if ($numeric > 0) {
            $classes[] = 'nd-money--positive';
        } elseif ($numeric < 0) {
            $classes[] = 'nd-money--negative';
        } else {
            $classes[] = 'nd-money--zero';
        }
    }
@endphp

<span {{ $attributes->merge(['class' => implode(' ', $classes)]) }}>{{ $formatted }}</span>
