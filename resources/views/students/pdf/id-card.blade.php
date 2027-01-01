<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Student ID card — {{ $student->student_number }}</title>
    <style>
        @page { margin: 28px 34px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1f2d3d; font-size: 11px; margin: 0; }
        tr { page-break-inside: avoid; }
        .header { border-bottom: 3px solid #0f2b46; padding-bottom: 10px; margin-bottom: 20px; }
        .header table { width: 100%; border-collapse: collapse; }
        .header h1 { color: #0f2b46; font-size: 18px; margin: 0 0 3px; }
        .muted { color: #475569; font-size: 9px; }
        .logo { width: 52px; height: 52px; object-fit: contain; }
        .logo-cell { width: 62px; text-align: left; }
        .logo-cell-spacer { width: 62px; }
        .eyebrow { font-size: 12px; font-weight: bold; color: #2563d9; }
        .card { border: 2px solid #0f2b46; border-radius: 10px; overflow: hidden; margin: 0 auto; max-width: 520px; }
        .card-head { background: #0f2b46; color: #ffffff; padding: 12px 16px; }
        .card-head table { width: 100%; border-collapse: collapse; }
        .card-head h2 { font-size: 14px; margin: 0 0 2px; }
        .card-sub { font-size: 8px; color: #e2e8f0; }
        .card-body { padding: 16px; }
        .card-body table { width: 100%; border-collapse: collapse; }
        .card-body td { vertical-align: top; }
        .photo-cell { width: 108px; }
        .info-cell { padding-left: 14px; }
        .photo { width: 92px; height: 112px; object-fit: cover; border: 1px solid #cbd5e1; border-radius: 4px; }
        .photo-placeholder { width: 92px; height: 112px; border: 1px dashed #94a3b8; border-radius: 4px; text-align: center; color: #64748b; padding-top: 44px; }
        .name { font-size: 17px; font-weight: bold; color: #0f2b46; margin: 0 0 10px; }
        .details { width: 100%; border-collapse: collapse; }
        .details td { padding: 4px 0; border-bottom: 1px solid #e3e8f0; }
        .details .label { color: #475569; width: 42%; }
        .details .value { text-align: right; font-weight: bold; }
        .card-foot { background: #f4f6fb; border-top: 1px solid #cbd5e1; padding: 8px 16px; color: #475569; font-size: 9px; }
        .card-foot table { width: 100%; border-collapse: collapse; }
        .signatures { margin-top: 26px; width: 100%; border-collapse: collapse; }
        .signatures td { width: 50%; padding-top: 24px; border-top: 1px solid #64748b; font-size: 9px; color: #475569; }
        .text-right { text-align: right; }
        .note { text-align: center; color: #475569; font-size: 9px; margin-top: 18px; }
        .footer { margin-top: 10px; font-size: 8px; color: #475569; text-align: center; }
        .header, .card, .signatures, .note, .footer { page-break-inside: avoid; }
    </style>
</head>
<body>
    @php
        $school = $student->school;
        $enrollment = $student->activeEnrollment;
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
                    </div>
                </td>
                <td class="text-right">
                    <div class="eyebrow">STUDENT IDENTIFICATION CARD</div>
                    <div class="muted">Printed {{ now()->format('d M Y') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="card">
        <div class="card-head">
            <table>
                <tr>
                    <td>
                        <h2>{{ $school?->name ?? 'School' }}</h2>
                        <div class="card-sub">Official student identification</div>
                    </td>
                    <td class="text-right card-sub">IEMS</td>
                </tr>
            </table>
        </div>
        <div class="card-body">
            <table>
                <tr>
                    <td class="photo-cell">
                        @if ($photoPath)
                            <img class="photo" src="{{ $photoPath }}" alt="Student photograph">
                        @else
                            <div class="photo-placeholder">No photograph</div>
                        @endif
                    </td>
                    <td class="info-cell">
                        <div class="name">{{ $student->fullName() }}</div>
                        <table class="details">
                            <tr><td class="label">Student ID</td><td class="value">{{ $student->student_number }}</td></tr>
                            <tr><td class="label">Grade / section</td><td class="value">{{ $enrollment?->gradeLevel?->name ?? '—' }}{{ $enrollment?->section?->name ? ' '.$enrollment->section->name : '' }}</td></tr>
                            <tr><td class="label">Academic year</td><td class="value">{{ $enrollment?->academicYear?->name ?? '—' }}</td></tr>
                            <tr><td class="label">Gender</td><td class="value">{{ ucfirst($student->gender) }}</td></tr>
                            <tr><td class="label">Date of birth</td><td class="value">{{ $student->date_of_birth?->format('d M Y') ?? '—' }}</td></tr>
                            <tr><td class="label">Status</td><td class="value">{{ ucfirst($student->status) }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>
        </div>
        <div class="card-foot">
            <table>
                <tr>
                    <td>{{ $school?->telephone ? 'Tel: '.$school->telephone : '' }}</td>
                    <td class="text-right">Issued {{ now()->format('d M Y') }}</td>
                </tr>
            </table>
        </div>
    </div>

    <table class="signatures">
        <tr>
            <td>Holder signature</td>
            <td class="text-right">Registrar / authorised officer</td>
        </tr>
    </table>

    <div class="note">This card remains school property. Report loss or damage to the registrar for replacement.</div>
    <div class="footer">{{ $school?->name }} &middot; Student ID card generated by IEMS from recorded school data.</div>
</body>
</html>
