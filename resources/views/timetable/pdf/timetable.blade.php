<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Weekly timetable - {{ $section?->gradeLevel?->name }} {{ $section?->name }}</title>
    <style>
        @page { margin: 22px 26px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1f2d3d; font-size: 9px; margin: 0; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .header { border-bottom: 3px solid #0f2b46; padding-bottom: 10px; margin-bottom: 14px; }
        .header h1 { color: #0f2b46; font-size: 19px; margin: 0 0 3px; }
        .muted { color: #475569; font-size: 8px; }
        .eyebrow { color: #2563d9; font-size: 11px; font-weight: bold; letter-spacing: 1px; margin-top: 5px; text-transform: uppercase; }
        .text-right { text-align: right; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta th { width: 100px; padding: 3px 0; color: #475569; font-weight: normal; text-align: left; }
        .meta td { padding: 3px 12px 3px 0; color: #1f2d3d; font-weight: bold; }
        table.timetable { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.timetable th, table.timetable td { border: 1px solid #cbd5e1; padding: 5px; vertical-align: top; }
        table.timetable thead th { background: #0f2b46; color: #ffffff; font-size: 8px; letter-spacing: 0.5px; text-align: center; text-transform: uppercase; }
        table.timetable tbody th { width: 62px; background: #f4f6fb; color: #1f2d3d; font-size: 8px; font-weight: bold; text-align: center; vertical-align: middle; }
        table.timetable td { height: 48px; }
        .subject { color: #0f2b46; font-size: 8.5px; font-weight: bold; margin-bottom: 2px; }
        .teacher { color: #475569; font-size: 7.5px; }
        .room { color: #475569; font-size: 7.5px; margin-top: 1px; }
        .empty { color: #475569; font-size: 10px; }
        .empty-cell { padding: 18px; color: #475569; text-align: center; }
        .summary { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .summary td { padding: 4px 0; color: #475569; font-size: 8px; }
        .footer { border-top: 1px solid #e3e8f0; margin-top: 14px; padding-top: 8px; color: #475569; font-size: 8px; text-align: center; }
        .header, .meta, .summary, .footer { page-break-inside: avoid; }
    </style>
</head>
<body>
    @php($isParentCopy = isset($student))
    @php($sectionLabel = trim(($section?->gradeLevel?->name ?? '').' '.($section?->name ?? '')))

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
                    <div class="eyebrow">{{ $isParentCopy ? 'Parent / student copy - weekly timetable' : 'Weekly class timetable' }}</div>
                </td>
                <td class="muted text-right">
                    <div><strong>{{ $year?->name ?? 'Academic year not set' }}</strong></div>
                    <div>Generated {{ $generatedAt->format('d M Y H:i') }}</div>
                    @if ($isParentCopy)
                        <div>{{ $student->fullName() }} &middot; {{ $student->student_number }}</div>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <table class="meta">
        <tr>
            <th scope="row">Class / section</th>
            <td>{{ $sectionLabel !== '' ? $sectionLabel : '—' }}</td>
            <th scope="row">Academic year</th>
            <td>{{ $year?->name ?? '—' }}</td>
            <th scope="row">Weekly periods</th>
            <td>{{ $sessionCount }}</td>
        </tr>
        @if ($isParentCopy)
            <tr>
                <th scope="row">Student</th>
                <td>{{ $student->fullName() }}</td>
                <th scope="row">Student number</th>
                <td>{{ $student->student_number ?? '—' }}</td>
                <th scope="row">Class / section</th>
                <td>{{ $sectionLabel !== '' ? $sectionLabel : '—' }}</td>
            </tr>
        @endif
    </table>

    <table class="timetable">
        <thead>
            <tr>
                <th scope="col">Time</th>
                @foreach ($days as $dayNumber => $dayName)
                    <th scope="col">{{ $dayName }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($slots as $slot)
                <tr>
                    <th scope="row">{{ $slot['start'] }}<br>{{ $slot['end'] }}</th>
                    @foreach ($days as $dayNumber => $dayName)
                        @php($period = $slot['days'][$dayNumber] ?? null)
                        <td>
                            @if ($period)
                                <div class="subject">{{ $period->subject?->name ?? 'Unassigned subject' }}</div>
                                <div class="teacher">{{ $period->teacher?->titledName() ?? 'No teacher' }}</div>
                                @if ($period->classroom)
                                    <div class="room">{{ $period->classroom->name }}</div>
                                @endif
                            @else
                                <span class="empty">&mdash;</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="empty-cell">No timetable periods have been scheduled for this section and academic year.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="summary">
        <tr>
            <td>
                Teacher names use the school honorific: Mr. for male teachers, Miss for unmarried female teachers, and Mrs. for married female teachers.
                @if ($isParentCopy)
                    This copy mirrors the published school timetable for {{ $student->fullName() }}.
                @endif
            </td>
        </tr>
    </table>

    <div class="footer">{{ $school?->name ?? 'School' }} &middot; Weekly timetable generated by IEMS from recorded school data.</div>
</body>
</html>
