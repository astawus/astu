@php($lessonProgress = $progress[$lesson->id] ?? null)
@php($lessonPackage = $lesson->package)
@php($packageAttempt = ($lessonPackage && isset($packageAttempts)) ? ($packageAttempts[$lessonPackage->id] ?? null) : null)
<div class="border rounded p-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <div class="fw-semibold">
                @if ($lessonProgress?->is_completed)
                    <i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i>
                @endif
                {{ $lesson->title }}
            </div>
            <div class="small text-muted">
                <span class="badge-soft gray">{{ ucfirst($lesson->lesson_type) }}</span>
                @if ($lesson->duration_minutes) · {{ $lesson->duration_minutes }} min @endif
                @if (! $lesson->is_published) <span class="badge-soft amber">Draft</span> @endif
                @if ($lessonProgress?->completed_at) · completed {{ $lessonProgress->completed_at->format('d M Y') }} @endif
            </div>
        </div>
        @if ($isStudent && ! $lessonProgress?->is_completed)
            <form method="POST" action="{{ route('lms.lessons.complete', $lesson) }}">
                @csrf
                <button class="btn btn-sm btn-outline-success"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Mark complete</button>
            </form>
        @endif
    </div>

    @if ($lesson->content)
        <div class="small mt-3 iems-pre-line">{{ $lesson->content }}</div>
    @endif

    @if ($lesson->video_url)
        <div class="mt-3">
            <a href="{{ $lesson->video_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="bi bi-play-circle me-1" aria-hidden="true"></i>Open video lesson</a>
            <div class="small text-muted mt-1">External video opens in a new tab. Availability depends on the source.</div>
        </div>
    @endif

    @if ($lesson->file_path)
        <div class="alert alert-light border small mt-3 mb-0">
            <i class="bi bi-paperclip me-1" aria-hidden="true"></i>A file is attached to this lesson. If the download is unavailable, ask your instructor to share the material through the e-library.
        </div>
    @endif

    @if ($lessonPackage)
        <div class="alert alert-light border small mt-3 mb-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="badge-soft blue">{{ $lessonPackage->typeLabel() }}</span>
                {{ $lessonPackage->original_name }}
                @if ($packageAttempt)
                    · {{ ucfirst(str_replace('_', ' ', (string) $packageAttempt->completion_status)) }}
                    @if ($packageAttempt->success_status && $packageAttempt->success_status !== 'unknown')
                        · {{ ucfirst($packageAttempt->success_status) }}
                    @endif
                    @if ($packageAttempt->score_raw !== null)
                        · score {{ rtrim(rtrim(number_format((float) $packageAttempt->score_raw, 2, '.', ''), '0'), '.') }}{{ $packageAttempt->score_max !== null ? ' / '.rtrim(rtrim(number_format((float) $packageAttempt->score_max, 2, '.', ''), '0'), '.') : '' }}
                    @endif
                @endif
            </div>
            <a href="{{ route('lms.packages.launch', $lessonPackage) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Launch package</a>
        </div>
    @endif
</div>
