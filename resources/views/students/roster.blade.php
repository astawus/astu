@extends('layouts.app')

@section('title', 'Student master roster')
@section('header', 'Student master roster')
@section('subtitle', 'Authoritative school roster by academic year, grade, section, subject, class teacher and status.')

@section('actions')
    @php
        $exportQuery = array_filter([
            'academic_year_id' => $filters['academic_year_id'],
            'grade_level_id' => $filters['grade_level_id'],
            'section_id' => $filters['section_id'],
            'subject_id' => $filters['subject_id'],
            'class_teacher_id' => $filters['class_teacher_id'],
            'gender' => $filters['gender'],
            'enrollment_status' => $filters['enrollment_status'],
            'student_status' => $filters['student_status'],
            'q' => $filters['q'],
        ], fn ($value) => filled($value));
    @endphp
    <button type="button" class="btn btn-sm btn-primary" data-print><i class="bi bi-printer me-1" aria-hidden="true"></i>Print roster</button>
    @can('students.export')
        <a href="{{ route('students.roster.export', array_merge($exportQuery, ['format' => 'csv'])) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>Export CSV</a>
        <a href="{{ route('students.roster.export', array_merge($exportQuery, ['format' => 'xlsx'])) }}" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Export Excel</a>
        <a href="{{ route('students.roster.export', array_merge($exportQuery, ['format' => 'pdf'])) }}" class="btn btn-sm btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Export PDF</a>
    @endcan
    <a href="{{ route('students.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Students</a>
@endsection

@section('content')
<div class="card mb-4 no-print">
    <div class="card-body">
        <form method="GET" action="{{ route('students.roster') }}" class="row g-2 align-items-end">
            <div class="col-sm-6 col-lg-3">
                <label class="form-label" for="rosterAcademicYear">Academic year</label>
                <select name="academic_year_id" id="rosterAcademicYear" class="form-select form-select-sm" aria-label="Academic year">
                    @foreach ($years as $year)
                        <option value="{{ $year->id }}" @selected((int) $filters['academic_year_id'] === (int) $year->id)>{{ $year->name }}{{ $year->is_current ? ' (current)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label" for="rosterGrade">Grade</label>
                <select name="grade_level_id" id="rosterGrade" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected((int) $filters['grade_level_id'] === (int) $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label" for="rosterSection">Section</label>
                <select name="section_id" id="rosterSection" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected((int) $filters['section_id'] === (int) $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label" for="rosterSubject">Subject</label>
                <select name="subject_id" id="rosterSubject" class="form-select form-select-sm" aria-label="Subject">
                    <option value="">All subjects</option>
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->id }}" @selected((int) $filters['subject_id'] === (int) $subject->id)>{{ $subject->name }}{{ $subject->gradeLevel ? ' - '.$subject->gradeLevel->name : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label class="form-label" for="rosterClassTeacher">Class teacher</label>
                <select name="class_teacher_id" id="rosterClassTeacher" class="form-select form-select-sm" aria-label="Class teacher">
                    <option value="">All class teachers</option>
                    @foreach ($classTeachers as $teacher)
                        <option value="{{ $teacher->id }}" @selected((int) $filters['class_teacher_id'] === (int) $teacher->id)>{{ $teacher->titledName() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="rosterGender">Student gender</label>
                <select name="gender" id="rosterGender" class="form-select form-select-sm" aria-label="Student gender">
                    <option value="">Any gender</option>
                    @foreach ($genders as $gender)
                        <option value="{{ $gender }}" @selected($filters['gender'] === $gender)>{{ ucfirst($gender) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="rosterEnrollmentStatus">Enrollment status</label>
                <select name="enrollment_status" id="rosterEnrollmentStatus" class="form-select form-select-sm" aria-label="Enrollment status">
                    <option value="">Any enrollment status</option>
                    @foreach ($enrollmentStatuses as $status)
                        <option value="{{ $status }}" @selected($filters['enrollment_status'] === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="rosterStudentStatus">Student status</label>
                <select name="student_status" id="rosterStudentStatus" class="form-select form-select-sm" aria-label="Student status">
                    <option value="">Any student status</option>
                    @foreach ($studentStatuses as $status)
                        <option value="{{ $status }}" @selected($filters['student_status'] === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-8 col-lg-4">
                <label class="form-label" for="rosterSearch">Search</label>
                <input type="search" name="q" id="rosterSearch" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="Name, student ID, registration no., guardian phone" aria-label="Search roster">
            </div>
            <div class="col-sm-4 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                <a href="{{ route('students.roster') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
        @if ($filterSummary !== [])
            <div class="d-flex flex-wrap gap-2 mt-3" aria-label="Active roster filters">
                @foreach ($filterSummary as $label => $value)
                    <span class="badge-soft blue">{{ $label }}: {{ $value }}</span>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-list-columns-reverse me-1" aria-hidden="true"></i> {{ $school?->name }} student master register</span>
        <span class="badge-soft blue">{{ $rows->total() }} student(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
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
                    <th scope="col" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>
                            @if ($row['photo_url'])
                                <img src="{{ $row['photo_url'] }}" alt="Photograph of {{ $row['full_name'] }}" class="rounded-circle iems-roster-photo" width="40" height="40">
                            @else
                                <span class="avatar-circle" aria-hidden="true">{{ strtoupper(substr($row['first_name'] ?? $row['full_name'], 0, 1)) }}</span>
                            @endif
                        </td>
                        <td><code>{{ $row['student_number'] }}</code></td>
                        <td>{{ $row['registration_number'] }}</td>
                        <td>
                            @if (! $row['is_trashed'])
                                <a href="{{ route('students.show', $row['student_id']) }}" class="fw-semibold text-decoration-none">{{ $row['full_name'] }}</a>
                            @else
                                <span class="fw-semibold">{{ $row['full_name'] }}</span>
                            @endif
                            @if ($row['roll_number'])
                                <div class="small text-muted">Roll {{ $row['roll_number'] }}</div>
                            @endif
                        </td>
                        <td>{{ $row['gender_label'] ?? '-' }}</td>
                        <td>{{ $row['grade'] ?? '-' }}</td>
                        <td>{{ $row['section'] ?? '-' }}</td>
                        <td>{{ $row['guardian_telephone'] ?? '-' }}</td>
                        <td>
                            <span class="badge-soft {{ $row['academic_status'] === 'active' ? 'green' : 'gray' }}">{{ $row['academic_status_label'] }}</span>
                            <div class="small text-muted mt-1">Enrollment: {{ $row['enrollment_status_label'] }}</div>
                        </td>
                        <td class="text-end no-print">
                            @if (! $row['is_trashed'])
                                <a href="{{ route('students.show', $row['student_id']) }}" class="btn btn-sm btn-outline-primary">View</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10"><x-empty-state icon="people">No students match the selected roster filters for this academic year.</x-empty-state></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($rows->hasPages())
        <div class="card-body py-2">{{ $rows->links() }}</div>
    @endif
</div>
@endsection
