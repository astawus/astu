@extends('layouts.app')

@section('title', $certificate->title)
@section('header', 'Certificate')
@section('subtitle', $certificate->verification_number.' · '.$certificate->student?->fullName())

@section('actions')
    <a href="{{ route('certificates.pdf', $certificate) }}" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Download PDF</a>
    <button class="btn btn-sm btn-outline-primary" data-print><i class="bi bi-printer me-1" aria-hidden="true"></i>Print certificate</button>
    <a href="{{ route('certificates.index') }}" class="btn btn-sm btn-outline-secondary">Back</a>
@endsection

@section('content')
@php($isPromotion = $certificate->type === 'promotion' && ! empty(data_get($certificate->meta, 'subjects')))
<div class="mx-auto iems-maxw-820">
    <div class="card">
        <div class="card-body p-5 text-center iems-cert-frame">
            <div class="mb-3">
                @if ($certificate->school?->logo_path)
                    <img class="iems-cert-logo" src="{{ asset('storage/'.$certificate->school->logo_path) }}" alt="School logo">
                @endif
                <h3 class="mt-2 mb-0 iems-text-navy">{{ $certificate->school?->name }}</h3>
                <div class="small text-muted">{{ collect([$certificate->school?->address, $certificate->school?->city])->filter()->implode(', ') }}</div>
            </div>
            <div class="text-uppercase small fw-bold mb-2 iems-cert-title">{{ $certificate->title }}</div>
            <p class="text-muted mb-1">This is to certify that</p>
            <h2 class="mb-2 iems-text-navy">{{ $certificate->student?->fullName() }}</h2>
            <p class="text-muted mb-1">Student number <strong>{{ $certificate->student?->student_number }}</strong></p>
            @if ($isPromotion)
                <p class="text-muted mb-1">
                    has been promoted from <strong>{{ data_get($certificate->meta, 'from_grade_name', '—') }}</strong>
                    to <strong>{{ data_get($certificate->meta, 'to_grade_name', '—') }}</strong>
                </p>
            @elseif ($certificate->student?->activeEnrollment?->gradeLevel)
                <p class="text-muted mb-1">Grade: <strong>{{ $certificate->student->activeEnrollment->gradeLevel->name }}</strong></p>
            @endif
            @if ($certificate->academicYear)
                <p class="text-muted mb-1">Academic year: <strong>{{ $certificate->academicYear->name }}</strong></p>
            @endif
            <p class="mt-3 mb-4">
                @if ($isPromotion)
                    has successfully completed the published academic requirements and is promoted to the next class
                @else
                    has satisfactorily fulfilled the requirements for the award of this certificate
                @endif
                @if (data_get($certificate->meta, 'remarks'))
                    <br><em class="text-muted">“{{ data_get($certificate->meta, 'remarks') }}”</em>
                @endif
            </p>
            @if ($isPromotion)
                @php($meta = $certificate->meta)
                <div class="row g-3 mb-4 text-center">
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="fw-bold fs-5 iems-text-navy">{{ $meta['average'] !== null ? number_format((float) $meta['average'], 2) : '—' }}</div><div class="small text-muted text-uppercase">Average (/100)</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="fw-bold fs-5 iems-text-navy">{{ $meta['overall_grade'] ?? '—' }}</div><div class="small text-muted text-uppercase">Overall grade</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="fw-bold fs-5 iems-text-navy">{{ isset($meta['rank']) && $meta['rank'] !== null ? $meta['rank'].' / '.$meta['rank_total'] : '—' }}</div><div class="small text-muted text-uppercase">Grade rank</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="fw-bold fs-5 iems-text-navy">{{ isset($meta['attendance_rate']) && $meta['attendance_rate'] !== null ? number_format((float) $meta['attendance_rate'], 1).'%' : '—' }}</div><div class="small text-muted text-uppercase">Attendance</div></div></div>
                </div>
                <div class="table-responsive text-start mb-4">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Subject</th>
                                <th scope="col" class="text-end">Obtained</th>
                                <th scope="col" class="text-end">Maximum</th>
                                <th scope="col" class="text-end">Percentage</th>
                                <th scope="col">Grade</th>
                                <th scope="col">Remark</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($meta['subjects'] as $subject)
                                <tr>
                                    <th scope="row" class="fw-semibold">{{ $subject['subject_name'] }}</th>
                                    <td class="text-end">{{ number_format((float) $subject['obtained'], 2) }}</td>
                                    <td class="text-end">{{ number_format((float) $subject['maximum'], 2) }}</td>
                                    <td class="text-end">{{ $subject['percentage'] !== null ? number_format((float) $subject['percentage'], 2).'%' : '—' }}</td>
                                    <td>{{ $subject['grade'] ?? '—' }}</td>
                                    <td>{{ $subject['remark'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="fw-semibold table-light">
                                <td>Total / average</td>
                                <td class="text-end">{{ number_format((float) $meta['total_obtained'], 2) }}</td>
                                <td class="text-end">{{ number_format((float) $meta['total_maximum'], 2) }}</td>
                                <td class="text-end">{{ $meta['average'] !== null ? number_format((float) $meta['average'], 2).'%' : '—' }}</td>
                                <td>{{ $meta['overall_grade'] ?? '—' }}</td>
                                <td>{{ $meta['overall_remark'] ?? '—' }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
            <div class="row g-4 mt-4 small text-start">
                <div class="col-6">
                    <div class="border-top pt-2 text-muted">Issued on {{ $certificate->issued_at?->format('d M Y') }}</div>
                </div>
                <div class="col-6">
                    <div class="border-top pt-2 text-muted text-end">Issued by {{ data_get($certificate->meta, 'issued_by_name', 'School administration') }}</div>
                </div>
            </div>
            <div class="mt-4 pt-3 border-top">
                <div class="small text-muted mb-1">Public verification number</div>
                <code class="fs-6">{{ $certificate->verification_number }}</code>
                <div class="small mt-2">
                    <a href="{{ route('public.verify', $certificate->verification_number) }}" target="_blank">Verify online</a>
                </div>
            </div>
        </div>
    </div>
    <p class="text-center text-muted small mt-3">Anyone can verify this certificate using the verification number at the public verification page.</p>
</div>
@endsection
