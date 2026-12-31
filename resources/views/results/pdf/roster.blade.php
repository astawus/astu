<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Transcript preparation roster &middot; {{ $school?->name ?? 'School' }}</title>
    <style>
        @page { margin: 16px 18px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1f2d3d; font-size: 8px; margin: 0; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .header { border-bottom: 3px solid #0f2b46; padding-bottom: 8px; margin-bottom: 10px; }
        .header h1 { color: #0f2b46; font-size: 17px; margin: 0; }
        .header .muted { color: #475569; font-size: 8px; }
        .eyebrow { margin-top: 3px; font-size: 10px; color: #2563d9; font-weight: bold; }
        .text-right { text-align: right; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .meta td { padding: 2px 0; vertical-align: top; color: #475569; }
        .meta strong { color: #1f2d3d; }
        table.results { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.results th { background: #0f2b46; color: #fff; padding: 4px 3px; text-align: left; font-size: 7px; }
        table.results td { border-bottom: 1px solid #e3e8f0; padding: 4px 3px; vertical-align: top; }
        table.results td.num, table.results th.num { text-align: right; }
        .empty-cell { text-align: center; color: #475569; padding: 14px !important; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { width: 25%; padding: 6px; border: 1px solid #e3e8f0; text-align: center; }
        .summary .value { font-size: 13px; font-weight: bold; color: #0f2b46; }
        .summary .label { color: #475569; font-size: 7px; text-transform: uppercase; }
        .badge { display: inline-block; padding: 2px 5px; border-radius: 8px; font-size: 7px; font-weight: bold; }
        .badge-ready { background: #dcfce7; color: #166534; }
        .badge-pending { background: #fee2e2; color: #991b1b; }
        .note { margin-top: 8px; font-size: 7px; color: #475569; }
        .footer { margin-top: 14px; font-size: 7px; color: #475569; text-align: center; }
        .header, .meta, .summary, .note, .footer { page-break-inside: avoid; }
    </style>
</head>
<body>
    @php
        $totalStudents = count($rows);
        $readyStudents = collect($rows)->where('transcript_ready', true)->count();
        $incompleteStudents = $totalStudents - $readyStudents;
        $averages = collect($rows)->pluck('average')->filter(fn ($value) => $value !== null);
        $averageOverall = $averages->isNotEmpty() ? round((float) $averages->avg(), 2) : null;
    @endphp

    <div class="header">
        <table width="100%">
            <tr>
                <td>
                    <h1>{{ $school?->name ?? 'School' }}</h1>
                    <div class="muted">
                        {{ collect([$school?->address, $school?->city, $school?->region])->filter()->implode(', ') }}
                        @if ($school?->telephone) &middot; Tel: {{ $school->telephone }} @endif
                        @if ($school?->official_email) &middot; {{ $school->official_email }} @endif
                    </div>
                    <div class="eyebrow">TRANSCRIPT PREPARATION &ndash; STUDENT ROSTER</div>
                </td>
                <td class="muted text-right">
                    <div><strong>{{ $year?->name ?? 'All academic years' }}</strong></div>
                    <div>{{ $term?->name ?? 'Full academic year' }}</div>
                    <div>Generated {{ $generatedAt->format('d M Y H:i') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta">
        <tr>
            <td>
                <strong>Filters:</strong>
                {{ collect($filters)->map(fn ($value, $key) => $key.': '.$value)->implode(' &middot; ') ?: 'None' }}
            </td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td><div class="value">{{ $totalStudents }}</div><div class="label">Students on roster</div></td>
            <td><div class="value">{{ $readyStudents }}</div><div class="label">Transcript ready</div></td>
            <td><div class="value">{{ $incompleteStudents }}</div><div class="label">No published results</div></td>
            <td><div class="value">{{ $averageOverall !== null ? number_format($averageOverall, 2).'%' : '&ndash;' }}</div><div class="label">Average of rosters</div></td>
        </tr>
    </table>

    <table class="results">
        <thead>
            <tr>
                <th scope="col">Student number</th>
                <th scope="col">Student name</th>
                <th scope="col">Gender</th>
                <th scope="col">Grade</th>
                <th scope="col">Section</th>
                <th scope="col">Roll no.</th>
                <th scope="col">Academic year</th>
                <th scope="col">Term</th>
                <th scope="col" class="num">Assessments</th>
                <th scope="col" class="num">Subjects</th>
                <th scope="col" class="num">Obtained</th>
                <th scope="col" class="num">Maximum</th>
                <th scope="col" class="num">Average (/100)</th>
                <th scope="col" class="num">Rank</th>
                <th scope="col">Grade</th>
                <th scope="col" class="num">Attendance</th>
                <th scope="col">Transcript readiness</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['student_number'] }}</td>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['gender'] ?? '&ndash;' }}</td>
                    <td>{{ $row['grade'] ?? '&ndash;' }}</td>
                    <td>{{ $row['section'] ?? '&ndash;' }}</td>
                    <td>{{ $row['roll_number'] ?? '&ndash;' }}</td>
                    <td>{{ $row['academic_year'] ?? '&ndash;' }}</td>
                    <td>{{ $row['academic_term'] }}</td>
                    <td class="num">{{ $row['assessments'] }}</td>
                    <td class="num">{{ $row['subjects'] }}</td>
                    <td class="num">{{ number_format((float) $row['obtained'], 2) }}</td>
                    <td class="num">{{ number_format((float) $row['maximum'], 2) }}</td>
                    <td class="num">{{ $row['average'] !== null ? number_format((float) $row['average'], 2) : '&ndash;' }}</td>
                    <td class="num">{{ $row['rank'] !== null ? $row['rank'].' / '.$row['rank_total'] : '&ndash;' }}</td>
                    <td>{{ $row['grade_label'] ?? '&ndash;' }}</td>
                    <td class="num">{{ $row['attendance_rate'] !== null ? number_format((float) $row['attendance_rate'], 1).'%' : '&ndash;' }}</td>
                    <td>
                        <span class="badge {{ $row['transcript_ready'] ? 'badge-ready' : 'badge-pending' }}">{{ $row['transcript_status'] }}</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="18" class="empty-cell">No active students match the selected filters.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="note">
        Roster figures include only approved and published examinations for the selected academic year and term. Averages are calculated out of 100 and ranks compare students on this roster by average (students with equal averages share a rank). Attendance is calculated from recorded attendance registers for the selected academic year. &ldquo;Ready&rdquo; indicates at least one published result with a computed average; other students have no published results in the selected scope.
    </div>

    <div class="footer">
        {{ $school?->name }} &middot; Transcript preparation roster generated by IEMS from recorded school data.
    </div>
</body>
</html>
