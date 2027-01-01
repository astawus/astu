<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Student master register &middot; {{ $school?->name ?? 'School' }}</title>
    <style>
        @page { margin: 16px 18px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1f2d3d; font-size: 8px; margin: 0; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .header { border-bottom: 3px solid #0f2b46; padding-bottom: 8px; margin-bottom: 10px; }
        .header table { width: 100%; border-collapse: collapse; }
        .header h1 { color: #0f2b46; font-size: 17px; margin: 0; }
        .header .muted { color: #475569; font-size: 8px; }
        .eyebrow { margin-top: 3px; font-size: 10px; color: #2563d9; font-weight: bold; }
        .logo { width: 46px; height: 46px; object-fit: contain; }
        .logo-cell { width: 56px; text-align: left; }
        .logo-cell-spacer { width: 56px; }
        .text-right { text-align: right; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .meta td { padding: 2px 0; vertical-align: top; color: #475569; }
        .meta strong { color: #1f2d3d; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { width: 25%; padding: 6px; border: 1px solid #e3e8f0; text-align: center; }
        .summary .value { font-size: 13px; font-weight: bold; color: #0f2b46; }
        .summary .label { color: #475569; font-size: 7px; text-transform: uppercase; }
        table.roster { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.roster th { background: #0f2b46; color: #ffffff; padding: 4px 3px; text-align: left; font-size: 7px; }
        table.roster td { border-bottom: 1px solid #e3e8f0; padding: 4px 3px; vertical-align: middle; }
        table.roster th.row-head { background: #f4f6fb; color: #1f2d3d; font-weight: bold; }
        .photo { width: 26px; height: 32px; object-fit: cover; border: 1px solid #cbd5e1; }
        .photo-placeholder { width: 26px; height: 32px; border: 1px dashed #94a3b8; text-align: center; color: #475569; font-size: 6px; padding-top: 10px; }
        .empty-cell { text-align: center; color: #475569; padding: 14px !important; }
        .badge { display: inline-block; padding: 2px 5px; border-radius: 8px; font-size: 7px; font-weight: bold; }
        .badge-active { background: #dcfce7; color: #166534; }
        .badge-inactive { background: #f1f5f9; color: #334155; }
        .note { margin-top: 8px; font-size: 7px; color: #475569; }
        .footer { margin-top: 14px; font-size: 7px; color: #475569; text-align: center; }
        .header, .meta, .summary, .note, .footer { page-break-inside: avoid; }
    </style>
</head>
<body>
    @php
        $totalStudents = count($rows);
        $withPhoto = collect($rows)->where('has_photo', true)->count();
        $activeEnrollments = collect($rows)->where('enrollment_status', 'active')->count();
        $activeStudents = collect($rows)->where('academic_status', 'active')->count();
    @endphp

    <div class="header">
        <table>
            <tr>
                <td class="logo-cell">
                    @if ($logoPath)
                        <img class="logo" src="{{ $logoPath }}" alt="School logo">
                    @endif
                </td>
                <td>
                    <h1>{{ $school?->name ?? 'School' }}</h1>
                    <div class="muted">
                        {{ collect([$school?->address, $school?->city, $school?->region])->filter()->implode(', ') }}
                        @if ($school?->telephone) &middot; Tel: {{ $school->telephone }} @endif
                        @if ($school?->official_email) &middot; {{ $school->official_email }} @endif
                    </div>
                    <div class="eyebrow">STUDENT MASTER REGISTER &ndash; AUTHORITATIVE ROSTER</div>
                </td>
                <td class="muted text-right">
                    <div><strong>{{ $filters['academic_year']?->name ?? 'All academic years' }}</strong></div>
                    <div>Generated {{ $generatedAt->format('d M Y H:i') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta">
        <tr>
            <td>
                <strong>Filters:</strong>
                {{ collect($filterSummary)->map(fn ($value, $key) => $key.': '.$value)->implode(' | ') ?: 'None' }}
            </td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td><div class="value">{{ $totalStudents }}</div><div class="label">Students on roster</div></td>
            <td><div class="value">{{ $activeEnrollments }}</div><div class="label">Active enrollments</div></td>
            <td><div class="value">{{ $activeStudents }}</div><div class="label">Active students</div></td>
            <td><div class="value">{{ $withPhoto }}</div><div class="label">With photograph</div></td>
        </tr>
    </table>

    <table class="roster">
        <thead>
            <tr>
                <th scope="col">Photograph</th>
                <th scope="col">Student ID</th>
                <th scope="col">Registration no.</th>
                <th scope="col">Full name</th>
                <th scope="col">Gender</th>
                <th scope="col">Grade</th>
                <th scope="col">Section</th>
                <th scope="col">Guardian telephone</th>
                <th scope="col">Academic status</th>
                <th scope="col">Enrollment status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>
                        @if ($photoFiles[$row['student_id']] ?? null)
                            <img class="photo" src="{{ $photoFiles[$row['student_id']] }}" alt="Photograph of {{ $row['full_name'] }}">
                        @else
                            <div class="photo-placeholder">No photo</div>
                        @endif
                    </td>
                    <td>{{ $row['student_number'] }}</td>
                    <td>{{ $row['registration_number'] }}</td>
                    <th scope="row" class="row-head">{{ $row['full_name'] }}</th>
                    <td>{{ $row['gender_label'] ?? '-' }}</td>
                    <td>{{ $row['grade'] ?? '-' }}</td>
                    <td>{{ $row['section'] ?? '-' }}</td>
                    <td>{{ $row['guardian_telephone'] ?? '-' }}</td>
                    <td>
                        <span class="badge {{ $row['academic_status'] === 'active' ? 'badge-active' : 'badge-inactive' }}">{{ $row['academic_status_label'] ?? '-' }}</span>
                    </td>
                    <td>{{ $row['enrollment_status_label'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-cell">No students match the selected roster filters.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="note">
        This roster is generated from the authoritative school student register and historical enrollment records. Grade, section and enrollment status are taken from the selected academic year&rsquo;s enrollment; academic status reflects the student master record. Registration numbers fall back to the student identification number when a separate registration number has not been recorded.
    </div>

    <div class="footer">
        {{ $school?->name }} &middot; Student master register generated by IEMS from recorded school data.
    </div>
</body>
</html>
