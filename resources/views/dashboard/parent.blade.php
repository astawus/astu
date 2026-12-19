@extends('layouts.app')

@section('title', 'Parent dashboard')
@section('header', 'Hello, '.$guardian->full_name)
@section('subtitle', 'Monitoring '.count($children).' linked '.Str::plural('child', count($children)).'.')

@section('actions')
    <a href="{{ route('portal.parent.index') }}" class="btn btn-sm btn-primary"><i class="bi bi-people me-1" aria-hidden="true"></i>Children overview</a>
    <a href="{{ route('messages.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-envelope me-1" aria-hidden="true"></i>Messages @if ($unread > 0)<span class="badge bg-danger ms-1">{{ $unread }}</span>@endif</a>
@endsection

@section('content')
@forelse ($children as $child)
    @php($student = $child['student'])
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bi bi-person-badge me-1" aria-hidden="true"></i> {{ $student->fullName() }}</span>
            <span class="badge-soft blue">{{ $student->activeEnrollment?->gradeLevel?->name ?? 'No grade' }} {{ $student->activeEnrollment?->section?->name }}</span>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <div class="stat-label">Attendance</div>
                        <div class="stat-value">{{ $child['rate'] !== null ? $child['rate'].'%' : '—' }}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <div class="stat-label">Outstanding fees</div>
                        <div class="stat-value {{ $child['balance'] > 0 ? 'text-danger' : 'text-success' }}">{{ number_format($child['balance'], 2) }}</div>
                        <small class="text-muted">ETB</small>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100 d-flex flex-column justify-content-center gap-1">
                        <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-primary">Overview</a>
                        <a href="{{ route('portal.parent.results', $student) }}" class="btn btn-sm btn-outline-secondary">Results</a>
                        <a href="{{ route('portal.parent.attendance', $student) }}" class="btn btn-sm btn-outline-secondary">Attendance</a>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Recent result</th><th scope="col">Exam</th><th scope="col" class="text-end">Marks</th></tr></thead>
                    <tbody>
                        @forelse ($child['results'] as $mark)
                            <tr>
                                <td>{{ $mark->exam?->subject?->name }}</td>
                                <td>{{ $mark->exam?->title }}</td>
                                <td class="text-end">
                                    @if ($mark->is_absent)
                                        <span class="badge-soft red">Absent</span>
                                    @else
                                        {{ (float) $mark->marks_obtained }} / {{ (float) $mark->exam?->max_marks }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted small">No published results yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@empty
    <div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-people" aria-hidden="true"></i>No children are linked to your guardian account yet. Contact the school registrar.</div></div></div>
@endforelse
@endsection
