<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Report card · {{ $student->student_number }}</title>
    <style>
        @page { margin: 18px 22px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1f2d3d; font-size: 11px; margin: 0; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .header { border-bottom: 3px solid #0f2b46; padding-bottom: 10px; margin-bottom: 16px; }
        .header h1 { color: #0f2b46; font-size: 20px; margin: 0; }
        .header .muted { color: #475569; font-size: 10px; }
        .eyebrow { margin-top: 4px; font-size: 12px; color: #2563d9; font-weight: bold; }
        .text-right { text-align: right; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .meta td { padding: 4px 0; vertical-align: top; }
        .meta .label { color: #475569; width: 110px; }
        table.results { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.results th { background: #0f2b46; color: #fff; padding: 6px; text-align: left; font-size: 10px; }
        table.results td, table.results tbody th { border-bottom: 1px solid #e3e8f0; padding: 5px 6px; }
        table.results tbody th { background: transparent; color: #1f2d3d; font-weight: bold; text-align: left; }
        table.results td.num, table.results th.num { text-align: right; }
        table.results tfoot td { font-weight: bold; background: #f4f6fb; border-top: 2px solid #0f2b46; }
        .empty-cell { text-align: center; color: #475569; }
        .summary { width: 100%; border-collapse: collapse; margin-top: 12px; }
        .summary td { width: 20%; padding: 8px; border: 1px solid #e3e8f0; text-align: center; }
        .summary .value { font-size: 16px; font-weight: bold; color: #0f2b46; }
        .summary .label { color: #475569; font-size: 9px; text-transform: uppercase; }
        .signatures { margin-top: 40px; width: 100%; }
        .signatures td { width: 50%; padding-top: 30px; border-top: 1px solid #64748b; font-size: 9px; color: #475569; }
        .footer { margin-top: 18px; font-size: 9px; color: #475569; text-align: center; }
        .note { margin-top: 8px; font-size: 9px; color: #475569; }
        .header, .meta, .summary, .note, .signatures, .footer { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="header">
        <table width="100%">
            <tr>
                <td>
                    <h1>{{ $school?->name ?? 'School' }}</h1>
                    <div class="muted">
                        {{ collect([$school?->address, $school?->city, $school?->region])->filter()->implode(', ') }}
                        @if ($school?->telephone) · Tel: {{ $school->telephone }} @endif
                        @if ($school?->official_email) · {{ $school->official_email }} @endif
                    </div>
                    <div class="eyebrow">STUDENT REPORT CARD</div>
                </td>
                <td class="muted text-right">
                    <div><strong>{{ $year?->name ?? 'Academic year not set' }}</strong></div>
                    <div>{{ $term?->name ?? 'Full academic year' }}</div>
                    <div>Generated {{ $generatedAt->format('d M Y H:i') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta">
        <tr>
            <td class="label">Student</td><td><strong>{{ $student->fullName() }}</strong></td>
            <td class="label">Student number</td><td>{{ $student->student_number }}</td>
        </tr>
        <tr>
            <td class="label">Grade / section</td><td>{{ $student->activeEnrollment?->gradeLevel?->name ?? '—' }} {{ $student->activeEnrollment?->section?->name ?? '' }}</td>
            <td class="label">Gender / age</td><td>{{ ucfirst($student->gender) }} · {{ $student->age() ?? '—' }}</td>
        </tr>
    </table>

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
            @forelse ($summary['rows'] as $row)
                <tr>
                    <th scope="row">{{ $row['subject_name'] }}</th>
                    <td class="num">{{ number_format($row['obtained'], 2) }}</td>
                    <td class="num">{{ number_format($row['maximum'], 2) }}</td>
                    <td class="num">{{ $row['percentage'] !== null ? number_format($row['percentage'], 2).'%' : '—' }}</td>
                    <td>{{ $row['grade']['grade'] ?? '—' }}</td>
                    <td>{{ $row['grade']['remark'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-cell">No published results for this period.</td></tr>
            @endforelse
        </tbody>
        @if ($summary['rows'] !== [])
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="num">{{ number_format($summary['total_obtained'], 2) }}</td>
                    <td class="num">{{ number_format($summary['total_maximum'], 2) }}</td>
                    <td class="num">{{ $summary['average'] !== null ? number_format($summary['average'], 2).'%' : '—' }}</td>
                    <td>{{ $summary['grade']['grade'] ?? '—' }}</td>
                    <td>{{ $summary['grade']['remark'] ?? '—' }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <table class="summary">
        <tr>
            <td><div class="value">{{ $summary['average'] !== null ? number_format($summary['average'], 2) : '—' }}</div><div class="label">Average (/100)</div></td>
            <td><div class="value">{{ $summary['grade']['grade'] ?? '—' }}</div><div class="label">Overall grade</div></td>
            <td><div class="value">{{ $rank['rank'] !== null ? $rank['rank'].' / '.$rank['total'] : '—' }}</div><div class="label">Grade rank</div></td>
            <td><div class="value">{{ $attendanceRate !== null ? number_format($attendanceRate, 1).'%' : '—' }}</div><div class="label">Attendance</div></td>
            <td><div class="value">{{ count($summary['rows']) }}</div><div class="label">Subjects assessed</div></td>
        </tr>
    </table>

    <div class="note">
        Grades are derived from the school's configured grading scale. The average is calculated out of 100, and rank compares active students in the same grade with published results for the selected period (students with equal averages share a rank). Attendance is computed from recorded attendance registers for the academic year. Results include only examinations that have been approved and published.
    </div>

    <table class="signatures">
        <tr>
            <td>Class teacher signature</td>
            <td class="text-right">Principal / school stamp</td>
        </tr>
    </table>

    <div class="footer">
        {{ $school?->name }} · Official report card generated by IEMS · Verification of results is available from the school registrar.
    </div>
</body>
</html>
