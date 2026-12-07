@props([
    'icon' => 'bi bi-inbox',
    'title' => 'Chưa có dữ liệu',
    'description' => null,
    'actionLabel' => null,
    'actionUrl' => null,
    'ctaLabel' => null,
    'ctaUrl' => null,
    'actionIcon' => 'bi bi-plus-lg',
])

@php
    $resolvedActionLabel = $actionLabel ?? $ctaLabel;
    $resolvedActionUrl = $actionUrl ?? $ctaUrl;
@endphp

<div {{ $attributes->merge(['class' => 'nd-empty-state']) }}>
    @if($icon)
        <div class="nd-empty-state__icon-wrap">
            <i class="{{ $icon }} nd-empty-state__icon" aria-hidden="true"></i>
        </div>
    @endif

    <h3 class="nd-empty-state__title">{{ $title }}</h3>

    @if($description)
        <p class="nd-empty-state__description">{{ $description }}</p>
    @endif

    @if($resolvedActionLabel && $resolvedActionUrl)
        <div class="nd-empty-state__actions">
            <a href="{{ $resolvedActionUrl }}" class="btn btn-primary">
                @if($actionIcon)
                    <i class="{{ $actionIcon }} mr-1" aria-hidden="true"></i>
                @endif
                <span>{{ $resolvedActionLabel }}</span>
            </a>
        </div>
    @elseif(!$slot->isEmpty())
        <div class="nd-empty-state__actions">
            {{ $slot }}
        </div>
    @endif
</div>
