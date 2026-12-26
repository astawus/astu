@extends('layouts.app')

@section('title', 'Educational monitoring and evaluation')
@section('header', 'Educational monitoring & evaluation')
@section('subtitle', $evaluation['school']->name.' - computed monitoring indicators across school, academic year, term, grade, section and subject. No values are estimated.')

@section('actions')
    <a href="{{ route('analytics.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-activity me-1" aria-hidden="true"></i>Analytics</a>
    <a href="{{ route('indicators.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Indicators</a>
    @if ($canManageDefinitions)
        <a href="{{ route('indicators.definitions.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-sliders me-1" aria-hidden="true"></i>Indicator definitions</a>
    @endif
    @if ($canPlatform)
        <a href="{{ route('platform.reports.monitoring') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-buildings me-1" aria-hidden="true"></i>Multi-school M&amp;E</a>
    @endif
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label" for="monitoringYear">Academic year</label>
                <select id="monitoringYear" name="academic_year_id" class="form-select form-select-sm" aria-label="Academic year">
                    <option value="all" @selected((string) ($evaluation['selected']['academic_year_id'] ?? 'all') === 'all')>All academic years</option>
                    @foreach ($evaluation['options']['years'] as $yearItem)
                        <option value="{{ $yearItem->id }}" @selected((string) ($evaluation['selected']['academic_year_id'] ?? '') === (string) $yearItem->id)>{{ $yearItem->name }}{{ $yearItem->is_current ? ' (current)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="monitoringTerm">Academic term</label>
                <select id="monitoringTerm" name="academic_term_id" class="form-select form-select-sm" aria-label="Academic term">
                    <option value="">All terms in period</option>
                    @foreach ($evaluation['options']['terms'] as $termItem)
                        <option value="{{ $termItem->id }}" @selected((string) ($evaluation['selected']['academic_term_id'] ?? '') === (string) $termItem->id)>{{ $termItem->academicYear?->name }} - {{ $termItem->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="monitoringGrade">Grade</label>
                <select id="monitoringGrade" name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($evaluation['options']['grades'] as $grade)
                        <option value="{{ $grade->id }}" @selected((string) ($evaluation['selected']['grade_level_id'] ?? '') === (string) $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="monitoringSection">Section</label>
                <select id="monitoringSection" name="section_id" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($evaluation['options']['sections'] as $section)
                        <option value="{{ $section->id }}" @selected((string) ($evaluation['selected']['section_id'] ?? '') === (string) $section->id)>{{ $section->gradeLevel?->name }} - {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="monitoringSubject">Subject</label>
                <select id="monitoringSubject" name="subject_id" class="form-select form-select-sm" aria-label="Subject">
                    <option value="">All subjects</option>
                    @foreach ($evaluation['options']['subjects'] as $subject)
                        <option value="{{ $subject->id }}" @selected((string) ($evaluation['selected']['subject_id'] ?? '') === (string) $subject->id)>{{ $subject->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-grow-1">Apply filter</button>
                <a href="{{ route('analytics.monitoring') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
        <div class="form-text mt-2">Selecting an academic term restricts the period to that term's academic year and dates. Promotion and graduation are academic-year outcomes and are shown as no data when a specific term is selected. Enrollment status indicators (retention and dropout attrition proxy) are scoped to the academic year, grade and section and are not narrowed by term. Enrollment records are not subject-specific, so the subject filter does not narrow enrollment indicators. No separate dropout reason is recorded, so the dropout indicator is a transferred-or-withdrawn attrition proxy.</div>
    </div>
</div>

@if (($evaluation['options']['years'] ?? collect())->isEmpty())
    <div class="alert alert-warning" role="status">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        No academic years are configured for this school yet. Monitoring indicators will remain without data until academic structure and records are added.
    </div>
@endif

@include('analytics.partials.monitoring-evaluation', ['evaluation' => $evaluation])

<div class="alert alert-light border small" role="note">
    <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
    Configured indicator definitions and thresholds are school-level monitoring settings saved by authorised staff. They are not official policy standards. This dashboard supports review and intervention and does not independently determine admission, promotion, retention, punishment or graduation.
</div>
@endsection
