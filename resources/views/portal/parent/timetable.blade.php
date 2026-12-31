@extends('layouts.app')

@section('title', 'Timetable · '.$student->fullName())
@section('header', $student->fullName().' — timetable')
@section('subtitle', ($year?->name ?? 'No academic year').' · '.($section?->gradeLevel?->name ?? $student->activeEnrollment?->gradeLevel?->name ?? 'No grade').' '.($section?->name ?? $student->activeEnrollment?->section?->name ?? '').' · weekly class periods')

@section('actions')
    @if ($section && $year && $sessions->isNotEmpty())
        <a href="{{ route('portal.parent.timetable.pdf', $student) }}" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Download PDF</a>
    @endif
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.results', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Results</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

@if (! $section)
    <div class="card">
        <div class="card-body">
            <x-empty-state icon="calendar-week">The child has no active class enrolment, so no timetable can be shown. Contact the school registrar.</x-empty-state>
        </div>
    </div>
@elseif ($sessions->isEmpty())
    <div class="card">
        <div class="card-body">
            <x-empty-state icon="calendar-x">No timetable periods have been published for {{ $section->gradeLevel?->name }} {{ $section->name }} in {{ $year?->name ?? 'this academic year' }}.</x-empty-state>
        </div>
    </div>
@else
    <div class="alert alert-info small"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>This weekly timetable mirrors the school timetable for {{ $section->gradeLevel?->name }} {{ $section->name }}{{ $year ? ' in '.$year->name : '' }}. Period times follow the school's timetable configuration.</div>

    <div class="row g-4">
        @foreach ($days as $dayNumber => $dayName)
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-calendar-day me-1" aria-hidden="true"></i> {{ $dayName }}</span>
                        <span class="badge-soft blue">{{ ($sessionsByDay[$dayNumber] ?? collect())->count() }} period(s)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th scope="col">Time</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col">Teacher</th>
                                    <th scope="col">Room</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($sessionsByDay[$dayNumber] ?? [] as $session)
                                    <tr>
                                        <td class="small text-nowrap">{{ substr((string) $session->start_time, 0, 5) }}–{{ substr((string) $session->end_time, 0, 5) }}</td>
                                        <td class="small fw-semibold">{{ $session->subject?->name ?? 'Unassigned subject' }}</td>
                                        <td class="small">{{ $session->teacher?->titledName() ?? '—' }}</td>
                                        <td class="small">{{ $session->classroom?->name ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="small text-muted">No periods scheduled.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
