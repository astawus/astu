@extends('layouts.app')

@section('title', $certificate->title)
@section('header', 'Certificate')
@section('subtitle', $certificate->verification_number.' — '.$certificate->student?->fullName())

@section('actions')
    <a href="{{ route('certificates.pdf', $certificate) }}" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Download PDF</a>
    <button class="btn btn-sm btn-outline-primary" data-print><i class="bi bi-printer me-1" aria-hidden="true"></i>Print certificate</button>
    <a href="{{ route('certificates.index') }}" class="btn btn-sm btn-outline-secondary">Back</a>
@endsection

@section('content')
@php
    $meta = is_array($certificate->meta) ? $certificate->meta : [];
    $isPromotion = $certificate->type === 'promotion' && ! empty($meta['subjects']);
    $gradeName = data_get($meta, 'grade_name') ?? $certificate->student?->activeEnrollment?->gradeLevel?->name;
    $sectionName = data_get($meta, 'section_name') ?? $certificate->student?->activeEnrollment?->section?->name;
    $yearName = data_get($meta, 'academic_year_name') ?? $certificate->academicYear?->name;
    $origin = $certificate->originReissue;
    $latestReissue = $certificate->reissues->first();
@endphp
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@if ($origin)
    <div class="alert alert-info small">
        <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>
        Replacement certificate reissued from <code>{{ $origin->certificate?->verification_number }}</code>
        on {{ $origin->reissued_at?->format('d M Y') }}. Reason: {{ $origin->reason }}.
    </div>
@endif
@if ($latestReissue)
    <div class="alert alert-warning small">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        This certificate has been reissued{{ $latestReissue->reissued_at ? ' on '.$latestReissue->reissued_at->format('d M Y') : '' }}.
        @if ($latestReissue->replacement)
            Replacement verification number:
            <a href="{{ route('certificates.show', $latestReissue->replacement) }}"><code>{{ $latestReissue->replacement->verification_number }}</code></a>.
        @endif
    </div>
@endif
<div class="mx-auto iems-maxw-820">
    <div class="card">
        <div class="card-body p-5 text-center iems-cert-frame">
            <div class="mb-3">
                @if ($certificate->school?->logo_path)
                    <img class="iems-cert-logo" src="{{ asset('storage/'.$certificate->school->logo_path) }}" alt="School logo">
                @endif
                <h3 class="mt-2 mb-0 iems-text-navy">{{ $certificate->school?->name }}</h3>
                <div class="small text-muted">{{ collect([$certificate->school?->address, $certificate->school?->city, $certificate->school?->region])->filter()->implode(', ') }}</div>
            </div>
            <div class="text-uppercase small fw-bold mb-2 iems-cert-title">{{ $certificate->title }}</div>
            <p class="text-muted mb-1">This is to certify that</p>
            <h2 class="mb-2 iems-text-navy">{{ $certificate->student?->fullName() }}</h2>
            <p class="text-muted mb-1">Student number <strong>{{ $certificate->student?->student_number }}</strong></p>
            @if ($isPromotion)
                <p class="text-muted mb-1">
                    has been promoted from <strong>{{ $meta['from_grade_name'] ?? '—' }}</strong>
                    to <strong>{{ $meta['to_grade_name'] ?? '—' }}</strong>
                </p>
            @elseif ($certificate->type === 'admission')
                <p class="text-muted mb-1">
                    has been admitted to <strong>{{ $gradeName ?: 'this school' }}</strong>
                    @if ($sectionName) (Section {{ $sectionName }}) @endif
                </p>
            @elseif ($certificate->type === 'enrollment')
                <p class="text-muted mb-1">
                    is enrolled in <strong>{{ $gradeName ?: 'this school' }}</strong>
                    @if ($sectionName) (Section {{ $sectionName }}) @endif
                </p>
            @elseif ($gradeName)
                <p class="text-muted mb-1">Grade: <strong>{{ $gradeName }}</strong></p>
            @endif
            @if ($yearName)
                <p class="text-muted mb-1">Academic year: <strong>{{ $yearName }}</strong></p>
            @endif
            @if (in_array($certificate->type, ['admission', 'enrollment'], true))
                <div class="row g-2 small text-start my-3">
                    @if (data_get($meta, 'admission_date'))
                        <div class="col-md-4"><span class="text-muted">Admission date:</span> <strong>{{ \Illuminate\Support\Carbon::parse($meta['admission_date'])->format('d M Y') }}</strong></div>
                    @endif
                    @if (data_get($meta, 'admission_category'))
                        <div class="col-md-4"><span class="text-muted">Admission category:</span> <strong>{{ ucfirst(str_replace('_', ' ', $meta['admission_category'])) }}</strong></div>
                    @endif
                    @if (data_get($meta, 'enrolled_on'))
                        <div class="col-md-4"><span class="text-muted">Enrolled on:</span> <strong>{{ \Illuminate\Support\Carbon::parse($meta['enrolled_on'])->format('d M Y') }}</strong></div>
                    @endif
                    @if (data_get($meta, 'previous_school'))
                        <div class="col-md-4"><span class="text-muted">Previous school:</span> <strong>{{ $meta['previous_school'] }}</strong></div>
                    @endif
                </div>
            @endif
            <p class="mt-3 mb-4">
                @if ($isPromotion)
                    has successfully completed the published academic requirements and is promoted to the next class
                @elseif ($certificate->type === 'admission')
                    has been admitted to {{ $certificate->school?->name ?? 'the school' }} and registered as a student
                @elseif ($certificate->type === 'enrollment')
                    is currently registered as an enrolled student for the stated academic year
                @else
                    has satisfactorily fulfilled the requirements for the award of this certificate
                @endif
                @if (data_get($meta, 'remarks'))
                    <br><em class="text-muted">“{{ data_get($meta, 'remarks') }}”</em>
                @endif
            </p>
            @if ($isPromotion)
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
                    <div class="border-top pt-2 text-muted text-end">Issued by {{ data_get($meta, 'issued_by_name', 'School administration') }}</div>
                </div>
            </div>
            <div class="row g-4 mt-4 small text-start">
                <div class="col-6">
                    <div class="border-top pt-2 text-muted">Registrar signature</div>
                </div>
                <div class="col-6">
                    <div class="border-top pt-2 text-muted text-end">Principal / school stamp</div>
                </div>
            </div>
            <div class="mt-4 pt-3 border-top">
                <div class="row g-3 align-items-center text-start">
                    <div class="col-auto">
                        <div class="iems-cert-qr">{!! $qrSvg !!}</div>
                    </div>
                    <div class="col">
                        <div class="small text-muted mb-1">Public verification number</div>
                        <code class="fs-6">{{ $certificate->verification_number }}</code>
                        <div class="small mt-2">
                            <a href="{{ route('public.verify', $certificate->verification_number) }}" target="_blank">Verify online</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if ($certificate->reissues->isNotEmpty() || $origin)
        <div class="card mt-4">
            <div class="card-header"><i class="bi bi-clock-history me-1" aria-hidden="true"></i> Reissue record</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Original</th>
                            <th scope="col">Replacement</th>
                            <th scope="col">Reason</th>
                            <th scope="col">Recorded by</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($origin ? collect([$origin]) : $certificate->reissues as $reissue)
                            <tr>
                                <td>{{ $reissue->reissued_at?->format('d M Y') ?? '—' }}</td>
                                <td><code>{{ $reissue->certificate?->verification_number ?? '—' }}</code></td>
                                <td><code>{{ $reissue->replacement?->verification_number ?? '—' }}</code></td>
                                <td>{{ $reissue->reason }}</td>
                                <td>{{ $reissue->reissuedBy?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @can('certificates.issue')
        @if ($certificate->reissues->isEmpty())
            <div class="card mt-4">
                <div class="card-header"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i> Reissue certificate</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('certificates.reissue', $certificate) }}" class="row g-3" data-confirm="Issue a replacement certificate with a new verification number?">
                        @csrf
                        <div class="col-12">
                            <label class="form-label" for="reissue-reason">Reason for reissuance *</label>
                            <textarea id="reissue-reason" name="reason" rows="2" class="form-control form-control-sm" required minlength="5" maxlength="500" placeholder="e.g. Original certificate lost or damaged">{{ old('reason') }}</textarea>
                            <div class="form-text">A replacement certificate is issued with a new verification number. The original record and full reissuance history are retained.</div>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-sm btn-warning"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Reissue certificate</button>
                        </div>
                    </form>
                </div>
            </div>
        @elseif ($latestReissue?->replacement)
            <div class="alert alert-light border small mt-4 mb-0">
                This certificate already has a replacement. To reissue again, open the
                <a href="{{ route('certificates.show', $latestReissue->replacement) }}">replacement certificate</a>.
            </div>
        @endif
    @endcan
</div>
@endsection
