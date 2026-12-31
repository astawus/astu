<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $certificate->title }} · {{ $certificate->verification_number }}</title>
    <style>
        @page { margin: 24px 30px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1f2d3d; font-size: 11px; margin: 0; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .header { text-align: center; border-bottom: 3px solid #0f2b46; padding-bottom: 12px; margin-bottom: 18px; }
        .header h1 { color: #0f2b46; font-size: 20px; margin: 0 0 4px; }
        .header .muted { color: #475569; font-size: 9px; }
        .certificate-title { color: #2563d9; font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 16px; text-align: center; }
        .statement { text-align: center; margin: 0 0 8px; color: #475569; }
        .student-name { text-align: center; color: #0f2b46; font-size: 24px; margin: 0 0 4px; }
        .student-meta { width: 100%; border-collapse: collapse; margin: 10px 0 18px; }
        .student-meta td { padding: 3px 0; text-align: center; color: #475569; }
        .student-meta strong { color: #1f2d3d; }
        .promotion-line { text-align: center; font-size: 12px; margin: 0 0 16px; }
        .promotion-line strong { color: #0f2b46; }
        table.results { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.results th { background: #0f2b46; color: #ffffff; padding: 6px; text-align: left; font-size: 9px; }
        table.results td, table.results tbody th { border-bottom: 1px solid #e3e8f0; padding: 5px 6px; }
        table.results tbody th { background: transparent; color: #1f2d3d; font-weight: bold; text-align: left; }
        table.results td.num, table.results th.num { text-align: right; }
        table.results tfoot td { font-weight: bold; background: #f4f6fb; border-top: 2px solid #0f2b46; }
        .summary { width: 100%; border-collapse: collapse; margin: 12px 0 16px; }
        .summary td { width: 25%; padding: 8px; border: 1px solid #e3e8f0; text-align: center; }
        .summary .value { font-size: 15px; font-weight: bold; color: #0f2b46; }
        .summary .label { color: #475569; font-size: 8px; text-transform: uppercase; }
        .remarks { text-align: center; color: #475569; font-style: italic; margin: 0 0 14px; }
        .note { margin: 10px 0 0; font-size: 8px; color: #475569; text-align: center; }
        .signatures { margin-top: 42px; width: 100%; border-collapse: collapse; }
        .signatures td { width: 50%; padding-top: 26px; border-top: 1px solid #64748b; font-size: 9px; color: #475569; }
        .text-right { text-align: right; }
        .verification { margin-top: 24px; padding-top: 10px; border-top: 1px solid #e3e8f0; text-align: center; color: #475569; font-size: 9px; }
        .footer { margin-top: 14px; font-size: 8px; color: #475569; text-align: center; }
        .header, .student-meta, .promotion-line, .summary, .remarks, .signatures, .verification, .footer { page-break-inside: avoid; }
    </style>
</head>
<body>
    @php($meta = is_array($certificate->meta) ? $certificate->meta : [])
    @php($isPromotion = $certificate->type === 'promotion' && ! empty($meta['subjects']))
    @php($school = $certificate->school)

    <div class="header">
        <h1>{{ $school?->name ?? 'School' }}</h1>
        <div class="muted">
            {{ collect([$school?->address, $school?->city, $school?->region])->filter()->implode(', ') }}
            @if ($school?->telephone) &middot; Tel: {{ $school->telephone }} @endif
            @if ($school?->official_email) &middot; {{ $school->official_email }} @endif
        </div>
    </div>

    <div class="certificate-title">{{ $certificate->title }}</div>

    <p class="statement">This is to certify that</p>
    <h2 class="student-name">{{ $certificate->student?->fullName() }}</h2>

    <table class="student-meta">
        <tr>
            <td>Student number: <strong>{{ $certificate->student?->student_number ?? '—' }}</strong></td>
        </tr>
        @if ($certificate->academicYear)
            <tr>
                <td>Academic year: <strong>{{ $certificate->academicYear->name }}</strong></td>
            </tr>
        @endif
    </table>

    @if ($isPromotion)
        <p class="promotion-line">
            has been promoted from <strong>{{ $meta['from_grade_name'] ?? '—' }}</strong>
            to <strong>{{ $meta['to_grade_name'] ?? '—' }}</strong>
            and is eligible to continue in the next class.
        </p>

        <table class="results">
            <thead>
                <tr>
                    <th scope="col">Subject</th>
                    <th scope="col" class="num">Obtained</th>
                    <th scope="col" class="num">Maximum</th>
                    <th scope="col" class="num">Percentage</th>
                    <th scope="col">Grade</th>
                    <th scope="col">Remark</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($meta['subjects'] as $subject)
                    <tr>
                        <th scope="row">{{ $subject['subject_name'] }}</th>
                        <td class="num">{{ number_format((float) $subject['obtained'], 2) }}</td>
                        <td class="num">{{ number_format((float) $subject['maximum'], 2) }}</td>
                        <td class="num">{{ $subject['percentage'] !== null ? number_format((float) $subject['percentage'], 2).'%' : '—' }}</td>
                        <td>{{ $subject['grade'] ?? '—' }}</td>
                        <td>{{ $subject['remark'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Total / average</td>
                    <td class="num">{{ number_format((float) ($meta['total_obtained'] ?? 0), 2) }}</td>
                    <td class="num">{{ number_format((float) ($meta['total_maximum'] ?? 0), 2) }}</td>
                    <td class="num">{{ ($meta['average'] ?? null) !== null ? number_format((float) $meta['average'], 2).'%' : '—' }}</td>
                    <td>{{ $meta['overall_grade'] ?? '—' }}</td>
                    <td>{{ $meta['overall_remark'] ?? '—' }}</td>
                </tr>
            </tfoot>
        </table>

        <table class="summary">
            <tr>
                <td><div class="value">{{ ($meta['average'] ?? null) !== null ? number_format((float) $meta['average'], 2) : '—' }}</div><div class="label">Average (/100)</div></td>
                <td><div class="value">{{ $meta['overall_grade'] ?? '—' }}</div><div class="label">Overall grade</div></td>
                <td><div class="value">{{ ($meta['rank'] ?? null) !== null ? $meta['rank'].' / '.$meta['rank_total'] : '—' }}</div><div class="label">Grade rank</div></td>
                <td><div class="value">{{ ($meta['attendance_rate'] ?? null) !== null ? number_format((float) $meta['attendance_rate'], 1).'%' : '—' }}</div><div class="label">Attendance</div></td>
            </tr>
        </table>

        <p class="note">The average is calculated out of 100 from approved and published examinations. Grades are derived from the school's configured grading scale. Rank compares active students in the same grade with published results for the academic year.</p>
    @else
        <p class="promotion-line">has satisfactorily fulfilled the requirements for the award of this certificate.</p>
    @endif

    @if (data_get($certificate, 'meta.remarks'))
        <p class="remarks">“{{ data_get($certificate, 'meta.remarks') }}”</p>
    @endif

    <table class="signatures">
        <tr>
            <td>Issued on {{ $certificate->issued_at?->format('d M Y') }}</td>
            <td class="text-right">Issued by {{ data_get($meta, 'issued_by_name', 'School administration') }}</td>
        </tr>
        <tr>
            <td>Registrar signature</td>
            <td class="text-right">Principal / school stamp</td>
        </tr>
    </table>

    <div class="verification">
        Public verification number: <strong>{{ $certificate->verification_number }}</strong>
        &middot; Verify online at {{ route('public.verify', $certificate->verification_number) }}
    </div>

    <div class="footer">{{ $school?->name }} · Official certificate generated by IEMS from recorded school data.</div>
</body>
</html>
