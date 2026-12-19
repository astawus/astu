@extends('layouts.app')

@section('title', 'Item analysis')
@section('header', 'Item analysis')
@section('subtitle', $exam->subject?->name.' · '.$exam->section?->gradeLevel?->name.' '.$exam->section?->name.' · '.$exam->title)

@section('actions')
    <a href="{{ route('exams.show', $exam) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to exam</a>
    @can('exams.marks')
        <a href="{{ route('exams.responses', $exam) }}" class="btn btn-sm btn-primary"><i class="bi bi-ui-checks me-1" aria-hidden="true"></i>Record responses</a>
    @endcan
@endsection

@section('content')
@if ($analysis['note'])
    <div class="alert alert-info small"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ $analysis['note'] }}</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-2"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ $analysis['exam']['count'] }}</div><div class="stat-label">Marked students</div></div></div></div>
    <div class="col-6 col-xl-2"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-calculator" aria-hidden="true"></i></div><div><div class="stat-value">{{ $analysis['exam']['mean'] ?? '—' }}</div><div class="stat-label">Mean</div></div></div></div>
    <div class="col-6 col-xl-2"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-align-middle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $analysis['exam']['median'] ?? '—' }}</div><div class="stat-label">Median</div></div></div></div>
    <div class="col-6 col-xl-2"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-distribute-vertical" aria-hidden="true"></i></div><div><div class="stat-value">{{ $analysis['exam']['standard_deviation'] ?? '—' }}</div><div class="stat-label">Std deviation</div></div></div></div>
    <div class="col-6 col-xl-2"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-arrow-down-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $analysis['exam']['minimum'] ?? '—' }}</div><div class="stat-label">Minimum</div></div></div></div>
    <div class="col-6 col-xl-2"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-arrow-up-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $analysis['exam']['maximum'] ?? '—' }}</div><div class="stat-label">Maximum</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i> Item statistics</span>
        <span class="small text-muted">Difficulty (p) · Discrimination (D, upper 27% vs lower 27%) · Point-biserial (r)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th scope="col">Item</th><th scope="col">Type</th><th scope="col" class="text-end">Marks</th><th scope="col" class="text-end">Responses</th><th scope="col" class="text-end">Mean score</th><th scope="col" class="text-end">Difficulty (p)</th><th scope="col" class="text-end">Discrimination (D)</th><th scope="col" class="text-end">Point-biserial</th><th scope="col">Flags</th></tr>
            </thead>
            <tbody>
                @forelse ($analysis['items'] as $item)
                    @php($question = $item['question'])
                    <tr class="{{ $item['flags'] !== [] ? 'table-warning' : '' }}">
                        <td>
                            <div class="fw-semibold small">Q{{ $question->question_no }}</div>
                            <div class="small text-muted iems-maxw-280">{{ \Illuminate\Support\Str::limit($question->question_text, 90) }}</div>
                            @if ($question->topic)
                                <span class="badge-soft gray mt-1">{{ $question->topic }}</span>
                            @endif
                        </td>
                        <td class="small">{{ ucfirst(str_replace('_', ' ', $question->question_type)) }}</td>
                        <td class="text-end">{{ (float) $question->marks }}</td>
                        <td class="text-end">{{ $item['responses'] }} <small class="text-muted">({{ $item['unanswered'] }} blank)</small></td>
                        <td class="text-end">{{ $item['mean_score'] ?? '—' }}</td>
                        <td class="text-end">
                            @if ($item['difficulty'] !== null)
                                <span class="badge-soft {{ $item['difficulty'] >= 0.3 && $item['difficulty'] <= 0.8 ? 'green' : ($item['difficulty'] > 0.8 ? 'blue' : 'red') }}">{{ number_format($item['difficulty'], 3) }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-end">
                            @if ($item['discrimination'] !== null)
                                <span class="badge-soft {{ $item['discrimination'] >= 0.3 ? 'green' : ($item['discrimination'] >= 0.15 ? 'amber' : 'red') }}">{{ number_format($item['discrimination'], 3) }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-end">{{ $item['point_biserial'] !== null ? number_format($item['point_biserial'], 3) : '—' }}</td>
                        <td>
                            @forelse ($item['flags'] as $flag)
                                <span class="badge-soft amber d-inline-block mb-1">{{ $flag }}</span>
                            @empty
                                <span class="small text-muted">—</span>
                            @endforelse
                        </td>
                    </tr>
                    @if (! empty($item['distractors']))
                        <tr>
                            <td colspan="9" class="bg-light">
                                <div class="small fw-semibold text-muted mb-2">Distractor analysis — Q{{ $question->question_no }}</div>
                                <div class="row g-2">
                                    @foreach ($item['distractors'] as $distractor)
                                        <div class="col-md-3">
                                            <div class="border rounded p-2 small h-100 {{ $distractor['is_correct'] ? 'border-success bg-white' : 'bg-white' }}">
                                                <div class="d-flex justify-content-between">
                                                    <strong>{{ $distractor['label'] }}. {{ \Illuminate\Support\Str::limit($distractor['text'], 40) }}</strong>
                                                    @if ($distractor['is_correct'])<i class="bi bi-check-circle text-success" aria-hidden="true"></i>@endif
                                                </div>
                                                <div class="text-muted">{{ $distractor['chosen'] }} chosen · {{ $distractor['percentage'] ?? 0 }}%</div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="9"><div class="empty-state"><i class="bi bi-collection" aria-hidden="true"></i>No questions in this examination. Add questions and record student responses to compute item statistics.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-body small text-muted">
        <strong>How to read these statistics:</strong> Difficulty (p) is the average proportion of item marks earned — values near 1 are easy, near 0 are hard. Discrimination (D) compares the average score of the top 27% of students with the bottom 27%; values ≥ 0.30 are good, negative values suggest a mis-keyed or confusing item. Point-biserial (r) is the correlation between item score and total exam score. Statistics are descriptive and require at least 4 marked students for discrimination and point-biserial estimates.
    </div>
</div>
@endsection
