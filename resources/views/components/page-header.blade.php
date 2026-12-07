@props([
    'title' => '',
    'subtitle' => null,
    'description' => null,
    'icon' => null,
])

@php
    $resolvedSubtitle = $subtitle ?? $description;
@endphp

<div {{ $attributes->merge(['class' => 'nd-page-header']) }}>
    <div class="nd-page-header__heading">
        <h1 class="nd-page-header__title">
            @if($icon)
                <i class="{{ $icon }} nd-page-header__icon" aria-hidden="true"></i>
            @endif
            <span>{{ $title }}</span>
        </h1>
        @if($resolvedSubtitle)
            <p class="nd-page-header__subtitle">{{ $resolvedSubtitle }}</p>
        @endif
    </div>

    @if(isset($actions) && !$actions->isEmpty())
        <div class="nd-page-header__actions">
            {{ $actions }}
        </div>
    @elseif(!$slot->isEmpty())
        <div class="nd-page-header__actions">
            {{ $slot }}
        </div>
    @endif
</div>
