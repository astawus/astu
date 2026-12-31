@extends('layouts.app')

@section('title', 'Promotion review')
@section('header', 'Promotion review')
@section('subtitle', 'Promotion is proposed from published results (minimum average '.$minAverage.'%, attendance '.$minAttendance.'%). Each decision is recorded and optional enrollment changes are applied explicitly.')

@section('actions')
    @can('certificates.issue')
        @if ($summary['promoted'] > 0)
            <form method="POST" action="{{ route('certificates.promotion.bulk') }}" data-confirm="Generate promotion certificates for all promoted students in {{ $year->name }}?">
                @csrf
                <input type="hidden" name="academic_year_id" value="{{ $year->id }}">
                <button class="btn btn-sm btn-outline-primary"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Promotion certificates</button>
            </form>
        @endif
    @endcan
    @can('promotion.approve')
        <form method="POST" action="{{ route('promotion.approve-all') }}" data-confirm="Record proposed decisions for all eligible students without applying enrollment changes?">
            @csrf
            <input type="hidden" name="academic_year_id" value="{{ $year->id }}">
            <button class="btn btn-sm btn-outline-primary"><i class="bi bi-lightning-charge me-1" aria-hidden="true"></i>Record all proposals</button>
        </form>
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Academic year under review</label>
                <select name="academic_year_id" class="form-select form-select-sm" data-auto-submit aria-label="Academic year under review">
                    @foreach ($years as $item)
                        <option value="{{ $item->id }}" @selected($year->id == $item->id)>{{ $item->name }}{{ $item->is_current ? ' (current)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-5 small text-muted">
                @if ($nextYear)
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Next academic year available for applying promotions: <strong>{{ $nextYear->name }}</strong>.
                @else
                    <i class="bi bi-exclamation-triangle me-1 text-warning" aria-hidden="true"></i>No later academic year exists. Create the next academic year before applying promotion enrollments (decisions can still be recorded).
                @endif
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['total'] }}</div><div class="stat-label">Students reviewed</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-arrow-up-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['promote'] }}</div><div class="stat-label">Proposed promote</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-arrow-repeat" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['repeat'] }}</div><div class="stat-label">Proposed repeat</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-mortarboard" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['graduate'] }}</div><div class="stat-label">Proposed graduate</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon gray"><i class="bi bi-hourglass" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['pending'] }}</div><div class="stat-label">Insufficient data</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-square" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['decided'] }}</div><div class="stat-label">Decisions recorded</div></div></div></div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-mortarboard me-1" aria-hidden="true"></i> Promotion candidates — {{ $year->name }}</span>
        <span class="badge-soft blue">{{ $rows->count() }} student(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th scope="col">Student</th><th scope="col">Current class</th><th scope="col" class="text-end">Average</th><th scope="col" class="text-end">Attendance</th><th scope="col">Proposed</th><th scope="col">Decision</th><th scope="col" class="text-end">Action</th></tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php($student = $row['student'])
                    @php($record = $row['record'])
                    @php($proposalColor = ['promote' => 'green', 'repeat' => 'amber', 'graduate' => 'blue', 'pending' => 'gray'][$row['proposed']] ?? 'gray')
                    <tr>
                        <td>
                            <a href="{{ route('students.show', $student) }}" class="fw-semibold text-decoration-none">{{ $student->fullName() }}</a>
                            <div class="small text-muted">{{ $student->student_number }}</div>
                        </td>
                        <td class="small">{{ $row['enrollment']->gradeLevel?->name }} {{ $row['enrollment']->section?->name }}</td>
                        <td class="text-end">{{ $row['average'] !== null ? number_format($row['average'], 2).'%' : '—' }}</td>
                        <td class="text-end">{{ $row['attendance'] !== null ? number_format($row['attendance'], 1).'%' : '—' }}</td>
                        <td><span class="badge-soft {{ $proposalColor }}">{{ ucfirst($row['proposed']) }}</span></td>
                        <td>
                            @if ($record)
                                @php($decisionColor = ['promote' => 'green', 'repeat' => 'amber', 'graduate' => 'blue'][$record->decision] ?? 'gray')
                                <span class="badge-soft {{ $decisionColor }}">{{ ucfirst($record->decision) }}</span>
                                <div class="small text-muted">{{ $record->decided_at?->format('d M Y') }}</div>
                                @if ($record->remarks)
                                    <div class="small text-muted">{{ \Illuminate\Support\Str::limit($record->remarks, 60) }}</div>
                                @endif
                            @else
                                <span class="badge-soft gray">Not yet decided</span>
                            @endif
                        </td>
                        <td class="text-end">
                            @php($promotionCertificate = $promotionCertificates->get($student->id))
                            @if ($promotionCertificate)
                                @can('certificates.view')
                                    <a href="{{ route('certificates.show', $promotionCertificate) }}" class="btn btn-sm btn-outline-secondary">Certificate</a>
                                @endcan
                            @elseif ($record && $record->decision === 'promote')
                                @can('certificates.issue')
                                    <form method="POST" action="{{ route('certificates.promotion.store', $student) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="academic_year_id" value="{{ $year->id }}">
                                        <button class="btn btn-sm btn-outline-secondary">Certificate</button>
                                    </form>
                                @endcan
                            @endif
                            @can('promotion.approve')
                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#decide-{{ $student->id }}">Decide</button>
                                <div class="modal fade text-start" id="decide-{{ $student->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <form method="POST" action="{{ route('promotion.decide', $student) }}" class="modal-content">
                                            @csrf
                                            <input type="hidden" name="academic_year_id" value="{{ $year->id }}">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Promotion decision · {{ $student->fullName() }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p class="small text-muted">Average {{ $row['average'] !== null ? number_format($row['average'], 2).'%' : '—' }} · Attendance {{ $row['attendance'] !== null ? number_format($row['attendance'], 1).'%' : '—' }} · Proposed: <strong>{{ ucfirst($row['proposed']) }}</strong></p>
                                                <div class="mb-3">
                                                    <label class="form-label">Decision *</label>
                                                    <select name="decision" class="form-select" required aria-label="Decision">
                                                        @foreach (['promote' => 'Promote to next grade', 'repeat' => 'Repeat the same grade', 'graduate' => 'Graduate (complete schooling)'] as $value => $label)
                                                            <option value="{{ $value }}" @selected($row['proposed'] === $value)>{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Remarks</label>
                                                    <textarea name="remarks" rows="2" class="form-control" maxlength="500" aria-label="Remarks"></textarea>
                                                </div>
                                                <hr>
                                                <div class="form-check mb-2">
                                                    <input class="form-check-input" type="checkbox" name="apply" value="1" id="apply-{{ $student->id }}">
                                                    <label class="form-check-label small" for="apply-{{ $student->id }}">Also apply the enrollment change (closes current enrollment and creates the next one / marks graduated)</label>
                                                </div>
                                                @if ($nextYear)
                                                    <div class="row g-2">
                                                        <div class="col-md-6">
                                                            <label class="form-label small">Target academic year (if applying)</label>
                                                            <select name="target_academic_year_id" class="form-select form-select-sm" aria-label="Target academic year (if applying)">
                                                                <option value="">Select year…</option>
                                                                @foreach ($years->where('id', '!=', $year->id) as $candidate)
                                                                    <option value="{{ $candidate->id }}" @selected($nextYear && $candidate->id === $nextYear->id)>{{ $candidate->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label small">Target section (optional)</label>
                                                            <select name="section_id" class="form-select form-select-sm" aria-label="Target section (optional)">
                                                                <option value="">Unassigned</option>
                                                                @foreach ($grades as $grade)
                                                                    @foreach ($grade->sections ?? [] as $section)
                                                                        <option value="{{ $section->id }}">{{ $grade->name }} {{ $section->name }}</option>
                                                                    @endforeach
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button class="btn btn-sm btn-primary">Record decision</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @else
                                <span class="small text-muted">View only</span>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty-state icon="mortarboard">No active enrollments for this academic year.</x-empty-state></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
