<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Attendance report &middot; {{ $school->name }}</title>
    <style>
        @page { margin: 18px 22px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1f2d3d; font-size: 10px; margin: 0; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .header { border-bottom: 3px solid #0f2b46; padding-bottom: 10px; margin-bottom: 14px; }
        .header h1 { color: #0f2b46; font-size: 18px; margin: 0; }
        .header .muted { color: #475569; font-size: 9px; }
        .eyebrow { margin-top: 4px; font-size: 11px; color: #1d4ed8; font-weight: bold; }
        .text-right { text-align: right; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta td { padding: 3px 0; vertical-align: top; }
        .meta .label { color: #475569; width: 90px; }
        h2 { font-size: 12px; color: #0f2b46; margin: 16px 0 6px; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.data th { background: #0f2b46; color: #ffffff; padding: 5px; text-align: left; font-size: 9px; }
        table.data td, table.data tbody th { border-bottom: 1px solid #e3e8f0; padding: 4px 5px; }
        table.data td.num, table.data th.num { text-align: right; }
        .empty-cell { text-align: center; color: #475569; }
        .note { margin-top: 12px; font-size: 9px; color: #475569; }
        .footer { margin-top: 16px; font-size: 8px; color: #475569; text-align: center; }
        .header, .meta, .note, .footer, table.data { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="header">
        <table width="100%">
            <tr>
                <td>
                    <h1>{{ $school->name }}</h1>
                    <div class="muted">{{ collect([$school->address, $school->city, $school->region])->filter()->implode(', ') }}</div>
                    <div class="eyebrow">ATTENDANCE &amp; ABSENTEEISM REPORT</div>
                </td>
                <td class="muted text-right">
                    <div><strong>{{ $period['period_label'] }}</strong></div>
                    <div>{{ \Illuminate\Support\Carbon::parse($period['from'])->format('d M Y') }} &ndash; {{ \Illuminate\Support\Carbon::parse($period['to'])->format('d M Y') }}</div>
                    <div>Generated {{ $generatedAt->format('d M Y H:i') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta">
        <tr>
            <td class="label">Present</td><td><strong>{{ $summary['present'] }}</strong></td>
            <td class="label">Late</td><td><strong>{{ $summary['late'] }}</strong></td>
            <td class="label">Absent</td><td><strong>{{ $summary['absent'] }}</strong></td>
        </tr>
        <tr>
            <td class="label">Excused</td><td><strong>{{ $summary['excused'] }}</strong></td>
            <td class="label">Total records</td><td><strong>{{ $summary['total'] }}</strong></td>
            <td class="label">Attendance rate</td><td><strong>{{ $summary['rate'] !== null ? $summary['rate'].'%' : '—' }}</strong></td>
        </tr>
        <tr>
            <td class="label">Absence rate</td><td><strong>{{ $summary['absence_rate'] !== null ? $summary['absence_rate'].'%' : '—' }}</strong></td>
            <td class="label">Filters</td><td colspan="3">{{ collect($filters)->except(['period', 'from', 'to'])->filter(fn ($value) => filled($value))->map(fn ($value, $key) => $key.': '.$value)->implode(', ') ?: 'None' }}</td>
        </tr>
    </table>

    <h2>Students requiring follow-up</h2>
    <table class="data">
        <thead>
            <tr>
                <th scope="col">Student</th>
                <th scope="col" class="num">Attendance rate</th>
                <th scope="col" class="num">Absence rate</th>
                <th scope="col" class="num">Longest absence streak</th>
                <th scope="col">Reasons</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($followups as $row)
                <tr>
                    <th scope="row">{{ $row['student']->fullName() }} ({{ $row['student']->student_number }})</th>
                    <td class="num">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                    <td class="num">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                    <td class="num">{{ $row['consecutive_absences'] }}</td>
                    <td>{{ implode('; ', $row['followup_reasons']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-cell">No students meet the configured follow-up thresholds for this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Per-student attendance</h2>
    <table class="data">
        <thead>
            <tr>
                <th scope="col">Student</th>
                <th scope="col" class="num">Present</th>
                <th scope="col" class="num">Late</th>
                <th scope="col" class="num">Absent</th>
                <th scope="col" class="num">Excused</th>
                <th scope="col" class="num">Attendance rate</th>
                <th scope="col" class="num">Absence rate</th>
                <th scope="col">Follow-up</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($byStudent as $row)
                <tr>
                    <th scope="row">{{ $row['student']->fullName() }} ({{ $row['student']->student_number }})</th>
                    <td class="num">{{ $row['present'] }}</td>
                    <td class="num">{{ $row['late'] }}</td>
                    <td class="num">{{ $row['absent'] }}</td>
                    <td class="num">{{ $row['excused'] }}</td>
                    <td class="num">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                    <td class="num">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                    <td>{{ $row['requires_followup'] ? implode('; ', $row['followup_reasons']) : 'No' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-cell">No attendance records in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Absenteeism by subject</h2>
    <table class="data">
        <thead>
            <tr>
                <th scope="col">Subject</th>
                <th scope="col" class="num">Records</th>
                <th scope="col" class="num">Absent</th>
                <th scope="col" class="num">Attendance rate</th>
                <th scope="col" class="num">Absence rate</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($bySubject as $row)
                <tr>
                    <th scope="row">{{ $row['subject'] }}</th>
                    <td class="num">{{ $row['total'] }}</td>
                    <td class="num">{{ $row['absent'] }}</td>
                    <td class="num">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                    <td class="num">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-cell">No subject attendance records in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Absenteeism by section and grade</h2>
    <table class="data">
        <thead>
            <tr>
                <th scope="col">Grade</th>
                <th scope="col">Section</th>
                <th scope="col" class="num">Records</th>
                <th scope="col" class="num">Absent</th>
                <th scope="col" class="num">Attendance rate</th>
                <th scope="col" class="num">Absence rate</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($bySection as $row)
                <tr>
                    <th scope="row">{{ $row['grade'] }}</th>
                    <td>{{ $row['section'] }}</td>
                    <td class="num">{{ $row['total'] }}</td>
                    <td class="num">{{ $row['absent'] }}</td>
                    <td class="num">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                    <td class="num">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-cell">No section attendance records in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th scope="col">Grade</th>
                <th scope="col" class="num">Records</th>
                <th scope="col" class="num">Present</th>
                <th scope="col" class="num">Late</th>
                <th scope="col" class="num">Absent</th>
                <th scope="col" class="num">Excused</th>
                <th scope="col" class="num">Attendance rate</th>
                <th scope="col" class="num">Absence rate</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($byGrade as $row)
                <tr>
                    <th scope="row">{{ $row['grade'] }}</th>
                    <td class="num">{{ $row['total'] }}</td>
                    <td class="num">{{ $row['present'] }}</td>
                    <td class="num">{{ $row['late'] }}</td>
                    <td class="num">{{ $row['absent'] }}</td>
                    <td class="num">{{ $row['excused'] }}</td>
                    <td class="num">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                    <td class="num">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-cell">No grade attendance records in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="note">
        Attendance rate is calculated as (present + late) divided by total records. Absence rate is absent divided by total records.
        Follow-up thresholds: attendance below {{ rtrim(rtrim(number_format((float) $thresholds['min_rate'], 1, '.', ''), '0'), '.') }}%, absence above {{ rtrim(rtrim(number_format((float) $thresholds['absence_rate'], 1, '.', ''), '0'), '.') }}%, or {{ (int) $thresholds['consecutive_absences'] }} consecutive absence day(s).
        Late arrivals remain separate from present counts. Data reflects recorded registers only.
    </div>

    <div class="footer">
        {{ $school->name }} &middot; Attendance report generated by IEMS &middot; {{ $generatedAt->format('d M Y H:i') }}
    </div>
</body>
</html>
