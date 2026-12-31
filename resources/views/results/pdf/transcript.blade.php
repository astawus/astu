<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Transcript · {{ $student->student_number }}</title>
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
        h2.year { font-size: 13px; color: #0f2b46; margin: 18px 0 6px; border-bottom: 1px solid #e3e8f0; padding-bottom: 4px; }
        table.results { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.results th { background: #0f2b46; color: #fff; padding: 5px 6px; text-align: left; font-size: 9px; }
        table.results td, table.results tbody th { border-bottom: 1px solid #e3e8f0; padding: 4px 6px; }
        table.results tbody th { background: transparent; color: #1f2d3d; font-weight: bold; text-align: left; }
        table.results td.num, table.results th.num { text-align: right; }
        table.results tfoot td { font-weight: bold; background: #f4f6fb; }
        .footer { margin-top: 30px; font-size: 9px; color: #475569; text-align: center; }
        .empty { color: #475569; font-size: 11px; }
        .signatures { margin-top: 40px; width: 100%; }
        .signatures td { width: 50%; padding-top: 30px; border-top: 1px solid #64748b; font-size: 9px; color: #475569; }
        .rank-line { margin: 0 0 10px; font-size: 9px; color: #475569; }
        .overall { width: 100%; border-collapse: collapse; margin-top: 18px; }
        .overall td { width: 25%; padding: 7px; border: 1px solid #e3e8f0; text-align: center; }
        .overall .value { font-size: 14px; font-weight: bold; color: #0f2b46; }
        .overall .label { color: #475569; font-size: 8px; text-transform: uppercase; }
        .header, .meta, h2.year, .overall, .signatures, .footer { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="header">
        <table width="100%">
            <tr>
                <td>
                    <h1>{{ $school?->name ?? 'School' }}</h1>
                    <div class="muted">{{ collect([$school?->address, $school?->city, $school?->region])->filter()->implode(', ') }}@if ($school?->telephone) · Tel: {{ $school->telephone }} @endif</div>
                    <div class="eyebrow">ACADEMIC TRANSCRIPT</div>
                </td>
                <td class="muted text-right">Generated {{ $generatedAt->format('d M Y H:i') }}</td>
            </tr>
        </table>
    </div>

    <table class="meta">
        <tr><td class="label">Student</td><td><strong>{{ $student->fullName() }}</strong></td><td class="label">Student number</td><td>{{ $student->student_number }}</td></tr>
        <tr><td class="label">Date of birth</td><td>{{ $student->date_of_birth?->format('d M Y') ?? '—' }}</td><td class="label">Gender</td><td>{{ ucfirst($student->gender) }}</td></tr>
        <tr><td class="label">Admitted</td><td>{{ $student->admission_date?->format('d M Y') ?? '—' }}</td><td class="label">Current status</td><td>{{ ucfirst($student->status) }}</td></tr>
    </table>

    @forelse ($annual as $row)
        @php($year = $row['year'])
        @php($summary = $row['summary'])
        @php($enrollment = $student->enrollments->firstWhere('academic_year_id', $year->id))
        <h2 class="year">{{ $year->name }}{{ $enrollment?->gradeLevel ? ' — '.$enrollment->gradeLevel->name : '' }}{{ $enrollment?->section ? ' '.$enrollment->section->name : '' }}</h2>
        <table class="results">
            <thead><tr><th scope="col">Subject</th><th scope="col" class="num">Obtained</th><th scope="col" class="num">Maximum</th><th scope="col" class="num">Percentage</th><th scope="col">Grade</th><th scope="col">Remark</th></tr></thead>
            <tbody>
                @foreach ($summary['rows'] as $subjectRow)
                    <tr>
                        <th scope="row">{{ $subjectRow['subject_name'] }}</th>
                        <td class="num">{{ number_format($subjectRow['obtained'], 2) }}</td>
                        <td class="num">{{ number_format($subjectRow['maximum'], 2) }}</td>
                        <td class="num">{{ $subjectRow['percentage'] !== null ? number_format($subjectRow['percentage'], 2).'%' : '—' }}</td>
                        <td>{{ $subjectRow['grade']['grade'] ?? '—' }}</td>
                        <td>{{ $subjectRow['grade']['remark'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Annual total / average</td>
                    <td class="num">{{ number_format($summary['total_obtained'], 2) }}</td>
                    <td class="num">{{ number_format($summary['total_maximum'], 2) }}</td>
                    <td class="num">{{ $summary['average'] !== null ? number_format($summary['average'], 2).'%' : '—' }}</td>
                    <td>{{ $summary['grade']['grade'] ?? '—' }}</td>
                    <td>{{ $summary['grade']['remark'] ?? '—' }}</td>
                </tr>
            </tfoot>
        </table>
        <p class="rank-line">
            Annual average out of 100: {{ $summary['average'] !== null ? number_format($summary['average'], 2) : '—' }}
            &middot; Rank: {{ $row['rank']['rank'] !== null ? $row['rank']['rank'].' of '.$row['rank']['total'] : '—' }}
        </p>
    @empty
        <p class="empty">No published results are recorded for this student.</p>
    @endforelse

    @if ($annual->isNotEmpty())
        <table class="overall">
            <tr>
                <td><div class="value">{{ number_format($overall['total_obtained'], 2) }}</div><div class="label">Cumulative obtained</div></td>
                <td><div class="value">{{ number_format($overall['total_maximum'], 2) }}</div><div class="label">Cumulative maximum</div></td>
                <td><div class="value">{{ $overall['average'] !== null ? number_format($overall['average'], 2) : '—' }}</div><div class="label">Cumulative average (/100)</div></td>
                <td><div class="value">{{ $overall['rank'] !== null ? $overall['rank'].' of '.$overall['rank_total'] : '—' }}</div><div class="label">Cumulative rank</div></td>
            </tr>
        </table>
        <p class="rank-line">
            Cumulative averages and ranks include all published courses recorded for this student. Students with equal averages share a rank.
        </p>
    @endif

    <table class="signatures">
        <tr><td>Registrar signature</td><td class="text-right">Principal / school stamp</td></tr>
    </table>

    <div class="footer">{{ $school?->name }} · Transcript generated by IEMS from approved and published results. This document is not valid without the school stamp.</div>
</body>
</html>
