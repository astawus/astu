@props([
    'icon' => 'inbox',
    'title' => null,
    'message' => null,
    'variant' => null,
    'compact' => false,
])

@php
    $illustrationVariant = $variant ?? match (true) {
        in_array($icon, ['people', 'person-plus', 'person-badge', 'person-video3', 'person-workspace', 'person-check'], true) => 'students',
        in_array($icon, ['calendar-x', 'calendar-check', 'calendar-week', 'calendar3', 'calendar-event'], true) => 'calendar',
        in_array($icon, ['receipt', 'credit-card', 'cash-coin', 'wallet2', 'tags', 'list-check', 'shield-slash', 'arrow-counterclockwise', 'journal-text'], true) => 'finance',
        in_array($icon, ['journal-x', 'clipboard-x', 'clipboard-data', 'award', 'patch-check', 'pencil-square', 'clock-history', 'table'], true) => 'exams',
        in_array($icon, ['collection', 'collection-play', 'book', 'journal', 'journal-bookmark', 'journal-plus', 'journal-check', 'bookmark'], true) => 'courses',
        in_array($icon, ['chat', 'chat-dots', 'chat-left-text', 'megaphone', 'envelope', 'inbox', 'bell-slash'], true) => 'messages',
        in_array($icon, ['buildings', 'globe2'], true) => 'platform',
        in_array($icon, ['shield-check', 'shield-lock', 'sliders'], true) => 'security',
        default => 'generic',
    };
@endphp

<div {{ $attributes->class([
    'empty-state',
    'empty-state-compact' => $compact,
]) }}>
    <div class="empty-state-illustration" aria-hidden="true">
        @include('partials.empty-illustration', ['variant' => $illustrationVariant])
    </div>
    @if ($title)
        <div class="empty-state-title">{{ $title }}</div>
    @endif
    <div class="empty-state-message">
        @if ($message)
            {{ $message }}
        @else
            {{ $slot }}
        @endif
    </div>
    @isset($action)
        <div class="empty-state-action">{{ $action }}</div>
    @endisset
</div>
