@extends('layouts.app')

@section('title', 'Learning package · '.($lesson?->title ?? $package->original_name))
@section('header', $lesson?->title ?? $package->original_name)
@section('subtitle', $package->typeLabel().' learning package · '.$course->title)

@section('actions')
    <a href="{{ route('lms.courses.learn', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to learning</a>
    <a href="{{ route('lms.courses.show', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Course overview</a>
@endsection

@section('content')
<div class="row g-4">
    <div class="col-lg-9">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><i class="bi bi-box me-1" aria-hidden="true"></i> {{ $package->original_name }}</span>
                <span class="badge-soft blue">{{ $package->typeLabel() }}</span>
            </div>
            <div class="card-body">
                <div class="alert alert-info small">
                    <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
                    This activity runs in an isolated, sandboxed frame. It cannot read your account or other IEMS pages.
                </div>
                <div class="lms-package-frame-wrap">
                    <iframe
                        src="{{ $runtimeUrl }}"
                        class="lms-package-frame"
                        sandbox="allow-scripts"
                        referrerpolicy="no-referrer"
                        title="{{ $package->typeLabel() }} activity: {{ $lesson?->title ?? $package->original_name }}"
                        data-package-player
                        data-package-type="{{ $package->package_type }}"
                        data-progress-url="{{ $progressUrl ?? '' }}"
                    ></iframe>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-3">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-activity me-1" aria-hidden="true"></i> Progress</div>
            <div class="card-body small" data-package-status-panel aria-live="polite">
                @if ($canRecord && $attempt)
                    <div class="mb-2">Status: <strong data-package-status>{{ str_replace('_', ' ', ucfirst((string) $attempt->completion_status)) }}</strong></div>
                    <div class="mb-2">Result: <span data-package-success>{{ $attempt->success_status && $attempt->success_status !== 'unknown' ? ucfirst($attempt->success_status) : 'Not yet recorded' }}</span></div>
                    <div class="mb-2">Score: <span data-package-score>{{ $attempt->score_raw !== null ? rtrim(rtrim(number_format((float) $attempt->score_raw, 2, '.', ''), '0'), '.').($attempt->score_max !== null ? ' / '.rtrim(rtrim(number_format((float) $attempt->score_max, 2, '.', ''), '0'), '.') : '') : 'Not yet recorded' }}</span></div>
                    <div class="text-muted">Launches: {{ $attempt->attempt_count }}</div>
                    <div class="text-muted" data-package-message role="status"></div>
                @else
                    <p class="mb-2">Preview mode. Progress is recorded only for enrolled students.</p>
                    <div class="text-muted" data-package-message role="status"></div>
                @endif
            </div>
        </div>
        <div class="card">
            <div class="card-header"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> Package details</div>
            <div class="card-body small">
                <div class="mb-2"><span class="text-muted">Type:</span> <strong>{{ $package->typeLabel() }}</strong></div>
                @if ($package->manifest_version)
                    <div class="mb-2"><span class="text-muted">Manifest:</span> {{ $package->manifest_version }}</div>
                @endif
                <div class="mb-2"><span class="text-muted">Original file:</span> {{ $package->original_name }}</div>
                @if ($lesson)
                    <div class="mb-2"><span class="text-muted">Lesson:</span> {{ $lesson->title }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/lms-package-player.js') }}"></script>
@endpush
