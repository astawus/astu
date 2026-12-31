@extends('layouts.app')

@section('title', 'Custom reports')
@section('header', 'Custom report builder')
@section('subtitle', 'Saved school-scoped report definitions for students, attendance, finance, results, library circulation, staff attendance and staff leave with dry-run previews, filtered CSV/XLSX/PDF/HTML exports, local CSV/XLSX/PDF/HTML snapshots and opt-in scheduled delivery.')

@section('actions')
    <a href="{{ route('reports.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Reports</a>
@endsection

@section('content')
@if (! $canManage)
    <div class="alert alert-info" role="status">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        You can view and preview saved custom reports. Building, scheduling, snapshotting and deleting them requires the <code>reports.custom</code> permission.
    </div>
@endif

<div class="row g-4">
    <div class="col-xl-7">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-funnel me-1" aria-hidden="true"></i> Saved report definitions</span>
                <span class="badge-soft blue">{{ $definitions->count() }} saved</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Report</th>
                            <th scope="col">Filters</th>
                            <th scope="col">Schedule</th>
                            <th scope="col">Last snapshot</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($definitions as $definition)
                            <tr>
                                <td class="small">
                                    <div class="fw-semibold">{{ $definition->name }}</div>
                                    <span class="badge-soft gray">{{ $definition->typeLabel() }}</span>
                                    @if ($definition->updater)
                                        <div class="text-muted mt-1">Updated by {{ $definition->updater->name }}</div>
                                    @endif
                                </td>
                                <td class="small">
                                    @php($lines = $filterLines->get($definition->id, []))
                                    @if ($lines === [])
                                        <span class="text-muted">No filters</span>
                                    @else
                                        <ul class="list-unstyled mb-0">
                                            @foreach ($lines as $line)
                                                <li>{{ $line }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                                <td class="small">
                                    {{ $definition->scheduleLabel() }}
                                    <div class="text-muted mt-1">{{ $definition->deliveryLabel() }}</div>
                                    @if ($definition->last_delivery_at)
                                        <div class="mt-1">
                                            <span class="badge-soft {{ in_array($definition->last_delivery_status, ['sent', 'queued', 'uploaded', 'accepted'], true) ? 'green' : ($definition->last_delivery_status === 'partial' ? 'amber' : 'red') }}">{{ $definition->deliveryStatusLabel() }}</span>
                                        </div>
                                        <div class="text-muted">{{ $definition->last_delivery_at->format('d M Y H:i') }}</div>
                                        @if ($definition->last_delivery_error)
                                            <div class="text-danger">{{ \Illuminate\Support\Str::limit((string) $definition->last_delivery_error, 100) }}</div>
                                        @endif
                                    @endif
                                </td>
                                <td class="small">
                                    @if ($definition->last_status === 'generated')
                                        <span class="badge-soft green">Generated</span>
                                        <div class="text-muted mt-1">{{ $definition->snapshotFormatLabel() }} · {{ $definition->last_run_at?->format('d M Y H:i') }} · {{ $definition->last_row_count ?? 0 }} row(s)</div>
                                    @elseif ($definition->last_status === 'failed')
                                        <span class="badge-soft red">Failed</span>
                                        <div class="text-danger mt-1">{{ $definition->last_run_at?->format('d M Y H:i') }}</div>
                                        <div class="text-muted">{{ \Illuminate\Support\Str::limit((string) $definition->last_error, 90) }}</div>
                                    @else
                                        <span class="text-muted">Never generated</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="d-flex flex-wrap justify-content-end gap-1">
                                        <a href="{{ route('reports.custom.preview', $definition) }}" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-eye me-1" aria-hidden="true"></i>Preview
                                        </a>
                                        @can('reports.export')
                                            <div class="btn-group">
                                                <a href="{{ route('reports.custom.export', $definition) }}" class="btn btn-sm btn-outline-secondary">
                                                    <i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>CSV
                                                </a>
                                                <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                                                    <span class="visually-hidden">More export formats for {{ $definition->name }}</span>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li><a class="dropdown-item" href="{{ route('reports.custom.export', ['definition' => $definition, 'format' => 'xlsx']) }}">Excel (XLSX)</a></li>
                                                    <li><a class="dropdown-item" href="{{ route('reports.custom.export', ['definition' => $definition, 'format' => 'pdf']) }}">PDF</a></li>
                                                    <li><a class="dropdown-item" href="{{ route('reports.custom.export', ['definition' => $definition, 'format' => 'html']) }}">HTML</a></li>
                                                </ul>
                                            </div>
                                            @if ($snapshots->get($definition->id))
                                                <a href="{{ route('reports.custom.snapshot.download', $definition) }}" class="btn btn-sm btn-outline-secondary">
                                                    <i class="bi bi-download me-1" aria-hidden="true"></i>Snapshot
                                                </a>
                                            @endif
                                        @endcan
                                        @if ($canManage)
                                            <a href="{{ route('reports.custom.index', ['edit' => $definition->id]) }}#report-builder" class="btn btn-sm btn-outline-secondary">
                                                <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit
                                            </a>
                                            <form method="POST" action="{{ route('reports.custom.snapshot', $definition) }}" data-confirm="Generate a new local {{ $definition->snapshotFormatLabel() }} snapshot for this report now?">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-secondary" type="submit">
                                                    <i class="bi bi-camera me-1" aria-hidden="true"></i>Snapshot now
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('reports.custom.destroy', $definition) }}" data-confirm="Delete this custom report and its local snapshot?">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger" type="submit">
                                                    <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-empty-state icon="sliders">No custom reports saved for this school yet.</x-empty-state>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-body small text-muted">
                <div class="fw-semibold text-body mb-1"><i class="bi bi-shield-check me-1" aria-hidden="true"></i>How custom reports behave</div>
                <ul class="mb-0">
                    <li>Definitions are scoped to your school and only query records belonging to the active school. Available sources cover students, attendance, finance (invoices), results, library circulation loans, staff attendance and staff leave.</li>
                    <li>Previews are read-only dry runs. Filtered CSV exports stream live matching records, while XLSX, PDF and standalone HTML exports include all matching records with the same filters.</li>
                    <li>Snapshots are local files in the definition's selected format (CSV by default; Excel XLSX, PDF and standalone HTML are also available). When scheduled delivery is configured, the daily command emails the snapshot (only after the mail transport accepts it) and/or uploads it plus a <code>.sha256</code> checksum to the configured off-site disk. Manual snapshots stay local only; delivery failures are recorded honestly.</li>
                    <li>Configuring delivery requires the <code>reports.export</code> permission. Changing a report type, filter or snapshot format clears any previous snapshot and delivery status so stale files are not offered for download.</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        @if ($canManage)
            <div class="card" id="report-builder">
                <div class="card-header">
                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>
                    {{ $editing ? 'Edit custom report' : 'Create custom report' }}
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ $editing ? route('reports.custom.update', $editing) : route('reports.custom.store') }}" class="row g-3">
                        @csrf
                        @if ($editing)
                            @method('PUT')
                        @endif

                        <div class="col-12">
                            <label class="form-label" for="report-name">Report name *</label>
                            <input id="report-name" name="name" type="text" class="form-control form-control-sm @error('name') is-invalid @enderror" value="{{ old('name', $editing?->name) }}" maxlength="120" required>
                        </div>

                        <div class="col-sm-4">
                            <label class="form-label" for="report-type">Report type *</label>
                            <select id="report-type" name="type" class="form-select form-select-sm @error('type') is-invalid @enderror" required>
                                @foreach ($types as $value => $label)
                                    <option value="{{ $value }}" @selected(old('type', $editing?->type ?? 'students') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-sm-4">
                            <label class="form-label" for="report-schedule">Snapshot schedule *</label>
                            <select id="report-schedule" name="schedule" class="form-select form-select-sm @error('schedule') is-invalid @enderror" required>
                                @foreach ($schedules as $value => $label)
                                    <option value="{{ $value }}" @selected(old('schedule', $editing?->schedule ?? 'none') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-sm-4">
                            <label class="form-label" for="report-snapshot-format">Snapshot format *</label>
                            <select id="report-snapshot-format" name="snapshot_format" class="form-select form-select-sm @error('snapshot_format') is-invalid @enderror" required>
                                @foreach ($snapshotFormats as $value => $label)
                                    <option value="{{ $value }}" @selected(old('snapshot_format', $editing?->snapshot_format ?? 'csv') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-text">Scheduled snapshots run daily at 02:45 via <code>reports:run-scheduled</code>. They are stored locally in the selected format and delivered only when delivery options below are configured.</div>
                        </div>

                        <div class="col-12">
                            <div class="border rounded p-3">
                                <div class="fw-semibold mb-2">Scheduled delivery</div>
                                <div class="form-text mb-3">Optional and off by default. Delivery runs only when <code>reports:run-scheduled</code> generates a scheduled snapshot; manual snapshots stay local. Emailed and uploaded snapshots contain report data, so handle them according to your school data-protection policy.</div>
                                @if ($canExport)
                                    <div class="mb-3">
                                        <label class="form-label" for="report-delivery-email">Email snapshot to</label>
                                        <input id="report-delivery-email" name="delivery_email" type="email" class="form-control form-control-sm @error('delivery_email') is-invalid @enderror" value="{{ old('delivery_email', $editing?->delivery_email) }}" maxlength="190" placeholder="reports@example.com">
                                        <div class="form-text">Leave blank to skip email delivery. The email log records sent, queued, unconfigured or failed honestly.</div>
                                    </div>
                                    <div class="form-check mb-1">
                                        <input type="checkbox" class="form-check-input" name="deliver_offsite" value="1" id="report-deliver-offsite" @checked((bool) old('deliver_offsite', $editing?->delivery_offsite ?? false))>
                                        <label class="form-check-label small" for="report-deliver-offsite">Upload scheduled snapshots to the configured off-site disk</label>
                                    </div>
                                    <div class="form-text">
                                        @if ($offsiteConfigured)
                                            Off-site disk: <code>{{ $offsiteDisk }}</code>. The snapshot file and its <code>.sha256</code> checksum are uploaded during the scheduled run.
                                        @else
                                            No off-site report disk is configured (set <code>REPORT_OFFSITE_DISK</code> in <code>.env</code>). Uploads fail honestly until it is configured.
                                        @endif
                                    </div>
                                @else
                                    <p class="text-muted mb-0">Configuring report delivery requires the <code>reports.export</code> permission.</p>
                                @endif
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="border rounded p-3">
                                <div class="fw-semibold mb-2">Filters</div>
                                <div class="form-text mb-3">Only filters that apply to the selected report type are saved and applied. Leave a filter blank to include all matching values. Date range filters cover attendance and borrowed dates (library) inclusively, and overlap staff leave records whose start and end dates intersect the range.</div>

                                <div class="row g-2 mb-3">
                                    <div class="col-12"><div class="small text-muted fw-semibold text-uppercase">Shared scope</div></div>
                                    <div class="col-12">
                                        <label class="form-label" for="filter-academic-year">Academic year</label>
                                        <select id="filter-academic-year" name="filters[academic_year_id]" class="form-select form-select-sm" aria-label="Academic year">
                                            <option value="">Any academic year</option>
                                            @foreach ($options['years'] as $year)
                                                <option value="{{ $year->id }}" @selected((string) old('filters.academic_year_id', $editing?->filters['academic_year_id'] ?? '') === (string) $year->id)>{{ $year->name }}{{ $year->is_current ? ' (current)' : '' }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-grade">Grade level</label>
                                        <select id="filter-grade" name="filters[grade_level_id]" class="form-select form-select-sm" aria-label="Grade level">
                                            <option value="">Any grade</option>
                                            @foreach ($options['grades'] as $grade)
                                                <option value="{{ $grade->id }}" @selected((string) old('filters.grade_level_id', $editing?->filters['grade_level_id'] ?? '') === (string) $grade->id)>{{ $grade->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-section">Section</label>
                                        <select id="filter-section" name="filters[section_id]" class="form-select form-select-sm" aria-label="Section">
                                            <option value="">Any section</option>
                                            @foreach ($options['sections'] as $section)
                                                <option value="{{ $section->id }}" @selected((string) old('filters.section_id', $editing?->filters['section_id'] ?? '') === (string) $section->id)>{{ trim(($section->gradeLevel?->name ?? '').' '.$section->name) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-12"><div class="small text-muted fw-semibold text-uppercase">Date range (attendance, library circulation, staff attendance and staff leave reports)</div></div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-date-from">Date from</label>
                                        <input id="filter-date-from" name="filters[date_from]" type="date" class="form-control form-control-sm" value="{{ old('filters.date_from', $editing?->filters['date_from'] ?? '') }}">
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-date-to">Date to</label>
                                        <input id="filter-date-to" name="filters[date_to]" type="date" class="form-control form-control-sm" value="{{ old('filters.date_to', $editing?->filters['date_to'] ?? '') }}">
                                    </div>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-12"><div class="small text-muted fw-semibold text-uppercase">Students report</div></div>
                                    <div class="col-12">
                                        <label class="form-label" for="filter-student-status">Enrolment status</label>
                                        <select id="filter-student-status" name="filters[student_status]" class="form-select form-select-sm" aria-label="Enrolment status">
                                            @foreach (['active' => 'Active', 'completed' => 'Completed', 'transferred' => 'Transferred', 'withdrawn' => 'Withdrawn', 'all' => 'All statuses'] as $value => $label)
                                                <option value="{{ $value }}" @selected(old('filters.student_status', $editing?->filters['student_status'] ?? 'active') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-12"><div class="small text-muted fw-semibold text-uppercase">Attendance report</div></div>
                                    <div class="col-sm-4">
                                        <label class="form-label" for="filter-attendance-status">Attendance status</label>
                                        <select id="filter-attendance-status" name="filters[attendance_status]" class="form-select form-select-sm" aria-label="Attendance status">
                                            <option value="">Any status</option>
                                            @foreach (['present', 'absent', 'late', 'excused'] as $status)
                                                <option value="{{ $status }}" @selected(old('filters.attendance_status', $editing?->filters['attendance_status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-12"><div class="small text-muted fw-semibold text-uppercase">Finance report</div></div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-category">Invoice category</label>
                                        <select id="filter-category" name="filters[category]" class="form-select form-select-sm" aria-label="Invoice category">
                                            <option value="">Any category</option>
                                            @foreach (['school_fees' => 'School fees', 'lms' => 'LMS', 'library_fine' => 'Library fine', 'other' => 'Other'] as $value => $label)
                                                <option value="{{ $value }}" @selected(old('filters.category', $editing?->filters['category'] ?? '') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-invoice-status">Invoice status</label>
                                        <select id="filter-invoice-status" name="filters[invoice_status]" class="form-select form-select-sm" aria-label="Invoice status">
                                            <option value="">Any status</option>
                                            @foreach (['unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid'] as $value => $label)
                                                <option value="{{ $value }}" @selected(old('filters.invoice_status', $editing?->filters['invoice_status'] ?? '') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-12"><div class="small text-muted fw-semibold text-uppercase">Results report</div></div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-subject">Subject</label>
                                        <select id="filter-subject" name="filters[subject_id]" class="form-select form-select-sm" aria-label="Subject">
                                            <option value="">Any subject</option>
                                            @foreach ($options['subjects'] as $subject)
                                                <option value="{{ $subject->id }}" @selected((string) old('filters.subject_id', $editing?->filters['subject_id'] ?? '') === (string) $subject->id)>{{ $subject->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-published">Publication</label>
                                        <select id="filter-published" name="filters[published]" class="form-select form-select-sm" aria-label="Publication state">
                                            <option value="">Any publication state</option>
                                            <option value="published" @selected(old('filters.published', $editing?->filters['published'] ?? '') === 'published')>Published only</option>
                                            <option value="unpublished" @selected(old('filters.published', $editing?->filters['published'] ?? '') === 'unpublished')>Unpublished only</option>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="filter-exam">Examination</label>
                                        <select id="filter-exam" name="filters[exam_id]" class="form-select form-select-sm" aria-label="Examination">
                                            <option value="">Any examination</option>
                                            @foreach ($options['exams'] as $exam)
                                                <option value="{{ $exam->id }}" @selected((string) old('filters.exam_id', $editing?->filters['exam_id'] ?? '') === (string) $exam->id)>{{ $exam->title }} · {{ $exam->subject?->name ?? 'Subject' }} · {{ $exam->section?->gradeLevel?->name ?? '' }} {{ $exam->section?->name ?? '' }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-12"><div class="small text-muted fw-semibold text-uppercase">Library circulation report</div></div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-library-title">Library title</label>
                                        <select id="filter-library-title" name="filters[library_title_id]" class="form-select form-select-sm" aria-label="Library title">
                                            <option value="">Any title</option>
                                            @foreach ($options['libraryTitles'] as $title)
                                                <option value="{{ $title->id }}" @selected((string) old('filters.library_title_id', $editing?->filters['library_title_id'] ?? '') === (string) $title->id)>{{ $title->title }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-loan-status">Loan status</label>
                                        <select id="filter-loan-status" name="filters[loan_status]" class="form-select form-select-sm" aria-label="Loan status">
                                            <option value="">Any status</option>
                                            @foreach ($loanStatuses as $value => $label)
                                                <option value="{{ $value }}" @selected(old('filters.loan_status', $editing?->filters['loan_status'] ?? '') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="row g-2">
                                    <div class="col-12"><div class="small text-muted fw-semibold text-uppercase">Staff reports (attendance and leave)</div></div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-staff">Staff member</label>
                                        <select id="filter-staff" name="filters[staff_id]" class="form-select form-select-sm" aria-label="Staff member">
                                            <option value="">Any staff member</option>
                                            @foreach ($options['staff'] as $staff)
                                                <option value="{{ $staff->id }}" @selected((string) old('filters.staff_id', $editing?->filters['staff_id'] ?? '') === (string) $staff->id)>{{ trim(($staff->employee_no ? $staff->employee_no.' · ' : '').$staff->fullName()) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-staff-attendance-status">Staff attendance status</label>
                                        <select id="filter-staff-attendance-status" name="filters[staff_attendance_status]" class="form-select form-select-sm" aria-label="Staff attendance status">
                                            <option value="">Any status</option>
                                            @foreach ($staffAttendanceStatuses as $value => $label)
                                                <option value="{{ $value }}" @selected(old('filters.staff_attendance_status', $editing?->filters['staff_attendance_status'] ?? '') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-leave-type">Leave type</label>
                                        <select id="filter-leave-type" name="filters[leave_type]" class="form-select form-select-sm" aria-label="Leave type">
                                            <option value="">Any leave type</option>
                                            @foreach ($leaveTypes as $value => $label)
                                                <option value="{{ $value }}" @selected(old('filters.leave_type', $editing?->filters['leave_type'] ?? '') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="filter-leave-status">Leave status</label>
                                        <select id="filter-leave-status" name="filters[leave_status]" class="form-select form-select-sm" aria-label="Leave status">
                                            <option value="">Any status</option>
                                            @foreach ($leaveStatuses as $value => $label)
                                                <option value="{{ $value }}" @selected(old('filters.leave_status', $editing?->filters['leave_status'] ?? '') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-text">The Staff member filter applies to both staff attendance and staff leave reports. The Date range applies to attendance, library circulation, staff attendance and staff leave reports.</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-check2 me-1" aria-hidden="true"></i>{{ $editing ? 'Update report' : 'Save report' }}
                            </button>
                            @if ($editing)
                                <a href="{{ route('reports.custom.index') }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
