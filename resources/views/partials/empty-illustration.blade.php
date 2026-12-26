@php($variant = $variant ?? 'generic')
<svg class="empty-illustration-svg" viewBox="0 0 140 90" role="presentation" focusable="false" aria-hidden="true">
    <circle class="empty-illustration-bg" cx="70" cy="45" r="38" />
    @switch($variant)
        @case('students')
            <circle class="empty-illustration-accent" cx="56" cy="32" r="9" />
            <path class="empty-illustration-line" d="M40 66c0-10 7-17 16-17s16 7 16 17" />
            <circle class="empty-illustration-accent" cx="86" cy="36" r="8" />
            <path class="empty-illustration-line" d="M72 66c0-9 6-15 14-15s14 6 14 15" />
            <path class="empty-illustration-line" d="M46 20l10-6 10 6-10 6z" />
            @break
        @case('calendar')
            <rect class="empty-illustration-accent" x="36" y="24" width="68" height="48" rx="8" />
            <path class="empty-illustration-line" d="M36 38h68M52 18v12M88 18v12" />
            <path class="empty-illustration-line" d="M58 54l8 8 16-16" />
            @break
        @case('finance')
            <rect class="empty-illustration-accent" x="34" y="22" width="72" height="48" rx="8" />
            <path class="empty-illustration-line" d="M34 36h72M48 54h18M76 54h12" />
            <circle class="empty-illustration-line" cx="94" cy="62" r="10" />
            <path class="empty-illustration-line" d="M94 57v10M91 60h6M91 64h6" />
            @break
        @case('exams')
            <rect class="empty-illustration-accent" x="40" y="18" width="60" height="58" rx="8" />
            <path class="empty-illustration-line" d="M54 18v-6h32v6M52 36h36M52 48h28M52 60h20" />
            <path class="empty-illustration-line" d="M92 64l6 6 12-12" />
            @break
        @case('courses')
            <path class="empty-illustration-accent" d="M32 26c12-4 24-4 38 2v44c-14-6-26-6-38-2z" />
            <path class="empty-illustration-accent" d="M108 26c-12-4-24-4-38 2v44c14-6 26-6 38-2z" />
            <path class="empty-illustration-line" d="M70 28v44M44 38c6-1 12-1 18 1M44 48c6-1 12-1 18 1M78 39c6-2 12-2 18-1M78 49c6-2 12-2 18-1" />
            @break
        @case('messages')
            <path class="empty-illustration-accent" d="M28 28h58a8 8 0 0 1 8 8v20a8 8 0 0 1-8 8H52l-14 10V64h-10a8 8 0 0 1-8-8V36a8 8 0 0 1 8-8z" />
            <path class="empty-illustration-line" d="M40 42h34M40 52h22" />
            <path class="empty-illustration-accent" d="M86 40h26a6 6 0 0 1 6 6v14a6 6 0 0 1-6 6h-4v8l-10-8H86a6 6 0 0 1-6-6V46a6 6 0 0 1 6-6z" />
            @break
        @case('platform')
            <rect class="empty-illustration-accent" x="38" y="28" width="64" height="42" rx="6" />
            <path class="empty-illustration-line" d="M38 42h64M52 28V18h36v10M56 54h8M76 54h8M56 62h8M76 62h8" />
            @break
        @case('security')
            <path class="empty-illustration-accent" d="M70 16l28 10v20c0 16-11 26-28 32-17-6-28-16-28-32V26z" />
            <path class="empty-illustration-line" d="M58 46l8 8 16-16" />
            @break
        @case('library')
            <rect class="empty-illustration-accent" x="34" y="26" width="72" height="14" rx="4" />
            <rect class="empty-illustration-accent" x="40" y="44" width="60" height="14" rx="4" />
            <rect class="empty-illustration-accent" x="46" y="62" width="48" height="12" rx="4" />
            <path class="empty-illustration-line" d="M48 33h44M54 51h32M60 68h20" />
            @break
        @default
            <rect class="empty-illustration-accent" x="34" y="28" width="72" height="42" rx="8" />
            <path class="empty-illustration-line" d="M34 46h20l6 9h20l6-9h20" />
            <path class="empty-illustration-line" d="M48 22h44" />
    @endswitch
</svg>
