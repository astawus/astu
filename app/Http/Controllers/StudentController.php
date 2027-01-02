<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentReadmission;
use App\Models\StudentTransfer;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\AccountProvisioner;
use App\Services\StudentAdmissionService;
use App\Services\StudentImportService;
use App\Services\StudentRosterService;
use App\Services\UploadService;
use App\Services\XlsxWriterService;
use App\Support\Audit;
use App\Support\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();
        $year = $this->currentAcademicYear();

        $query = Student::query()
            ->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'guardians']);

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function (Builder $builder) use ($search) {
                $builder->where('student_number', 'like', "%{$search}%")
                    ->orWhere('registration_number', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%");
            });
        }

        if ($gradeId = $request->integer('grade_level_id')) {
            $query->whereHas('enrollments', fn ($q) => $q->where('grade_level_id', $gradeId)->where('status', 'active'));
        }

        if ($sectionId = $request->integer('section_id')) {
            $query->whereHas('enrollments', fn ($q) => $q->where('section_id', $sectionId)->where('status', 'active'));
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($gender = $request->string('gender')->toString()) {
            $query->where('gender', $gender);
        }

        return view('students.index', [
            'students' => $query->orderBy('last_name')->orderBy('first_name')->paginate(20)->withQueryString(),
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'sections' => Section::query()->with('gradeLevel')->orderBy('name')->get(),
            'stats' => [
                'active' => Student::query()->where('status', 'active')->count(),
                'male' => Student::query()->where('gender', 'male')->where('status', 'active')->count(),
                'female' => Student::query()->where('gender', 'female')->where('status', 'active')->count(),
                'new_this_year' => Student::query()->whereYear('admission_date', now()->year)->count(),
                'without_verified_guardian' => Student::query()->where('status', 'active')
                    ->whereDoesntHave('guardians', fn ($q) => $q->whereNotNull('phone_verified_at'))->count(),
            ],
            'currentYear' => $year,
        ]);
    }

    public function roster(Request $request, StudentRosterService $roster): View
    {
        $schoolId = $this->schoolId();
        $school = $this->currentSchool();

        $filters = $roster->resolveFilters($this->rosterFilterInput($request), $schoolId);
        $rows = $roster->paginatedRows($filters, $schoolId, 25);

        $classTeacherIds = Section::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->whereNotNull('class_teacher_id')
            ->pluck('class_teacher_id');

        return view('students.roster', [
            'school' => $school,
            'filters' => $filters,
            'filterSummary' => $roster->filterSummary($filters),
            'rows' => $rows,
            'years' => AcademicYear::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->orderByDesc('is_current')
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get(),
            'grades' => GradeLevel::withoutGlobalScopes()->where('school_id', $schoolId)->orderBy('level')->get(),
            'sections' => Section::withoutGlobalScopes()->where('school_id', $schoolId)->with('gradeLevel')->orderBy('name')->get(),
            'subjects' => Subject::withoutGlobalScopes()->where('school_id', $schoolId)->with('gradeLevel')->orderBy('name')->get(),
            'classTeachers' => Teacher::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->whereIn('id', $classTeacherIds)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(),
            'enrollmentStatuses' => StudentRosterService::ENROLLMENT_STATUSES,
            'studentStatuses' => StudentRosterService::STUDENT_STATUSES,
            'genders' => StudentRosterService::GENDERS,
        ]);
    }

    public function rosterExport(Request $request, StudentRosterService $roster, XlsxWriterService $xlsx): Response|StreamedResponse
    {
        $schoolId = $this->schoolId();
        $school = $this->currentSchool();

        $filters = $roster->resolveFilters($this->rosterFilterInput($request), $schoolId);
        $format = strtolower((string) $request->query('format', 'csv'));
        abort_unless(in_array($format, ['csv', 'xlsx', 'pdf'], true), 404);

        $rows = $roster->rows($filters, $schoolId);
        $filterSummary = $roster->filterSummary($filters);
        $baseName = 'student-roster-'.Str::slug($filters['academic_year']?->name ?? 'all-years');
        $headers = [
            'Student identification number',
            'Registration number',
            'Full name',
            'Gender',
            'Grade',
            'Section',
            'Guardian name',
            'Guardian telephone',
            'Academic status',
            'Enrollment status',
            'Academic year',
            'Roll number',
            'Photograph',
        ];

        $exportRows = $rows->map(fn (array $row): array => [
            $row['student_number'],
            $row['registration_number'],
            $row['full_name'],
            $row['gender_label'] ?? '',
            $row['grade'] ?? '',
            $row['section'] ?? '',
            $row['guardian_name'] ?? '',
            $row['guardian_telephone'] ?? '',
            $row['academic_status_label'] ?? '',
            $row['enrollment_status_label'],
            $row['academic_year'] ?? '',
            $row['roll_number'] ?? '',
            $row['has_photo'] ? 'Yes' : 'No',
        ])->all();

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($headers, $exportRows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, $headers);
                foreach ($exportRows as $row) {
                    fputcsv($out, $row);
                }
                fclose($out);
            }, $baseName.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        if ($format === 'xlsx') {
            $contents = $xlsx->build($headers, $exportRows, 'Student roster');

            return response($contents, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$baseName.'.xlsx"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }

        $photoFiles = [];
        foreach ($rows as $row) {
            if ($row['photo_path'] && Storage::disk('local')->exists($row['photo_path'])) {
                $photoFiles[$row['student_id']] = Storage::disk('local')->path($row['photo_path']);
            }
        }

        $logoPath = $school?->logo_path && Storage::disk('public')->exists($school->logo_path)
            ? Storage::disk('public')->path($school->logo_path)
            : null;

        $pdf = Pdf::loadView('students.pdf.roster', [
            'school' => $school,
            'filters' => $filters,
            'filterSummary' => $filterSummary,
            'rows' => $rows,
            'photoFiles' => $photoFiles,
            'logoPath' => $logoPath,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download($baseName.'.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rosterFilterInput(Request $request): array
    {
        return $request->only([
            'academic_year_id', 'grade_level_id', 'section_id', 'subject_id',
            'class_teacher_id', 'gender', 'enrollment_status', 'student_status', 'q',
        ]);
    }

    public function create(): View
    {
        $this->schoolId();

        return view('students.create', [
            'years' => AcademicYear::query()->orderByDesc('start_date')->get(),
            'currentYear' => $this->currentAcademicYear(),
            'grades' => GradeLevel::query()->with('sections')->orderBy('level')->get(),
            'duplicates' => session('duplicate_students', []),
        ]);
    }

    public function store(Request $request, StudentAdmissionService $service, UploadService $uploads): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $this->validateStudent($request, $schoolId, $uploads);

        $section = $data['section_id'] ? Section::query()->findOrFail($data['section_id']) : null;

        if ($section && (int) $section->grade_level_id !== (int) $data['grade_level_id']) {
            return back()->withInput()->withErrors(['section_id' => 'The selected section does not belong to the selected grade.']);
        }

        $duplicates = $service->findDuplicates($data, $schoolId);

        if ($duplicates->isNotEmpty() && ! $request->boolean('confirm_duplicate')) {
            return back()->withInput()->with('duplicate_students', $duplicates->map(fn (Student $student) => [
                'id' => $student->id,
                'name' => $student->fullName(),
                'number' => $student->student_number,
                'dob' => $student->date_of_birth?->format('d M Y'),
            ])->all())->with('warning', 'A student with the same name and date of birth already exists. Review the possible duplicate(s) below, then tick “Confirm duplicate admission” if this is a different student.');
        }

        $photoPath = $request->hasFile('photo')
            ? $uploads->store($request->file('photo'), 'student_photo', 'students/photos')['path']
            : null;

        if ($photoPath !== null) {
            $data['photo_path'] = $photoPath;
        }

        try {
            $student = $service->admit($data, $schoolId);
        } catch (\RuntimeException $e) {
            if ($photoPath !== null) {
                Storage::disk('local')->delete($photoPath);
            }

            return back()->withInput()->withErrors(['section_id' => $e->getMessage()]);
        }

        $this->storeGuardians($request, $student, $service);

        return redirect()->route('students.show', $student)
            ->with('success', "Student {$student->fullName()} admitted with ID {$student->student_number}.");
    }

    public function show(Student $student): View|RedirectResponse
    {
        $this->ensureTenant($student);

        if ($student->merged_into_student_id !== null) {
            $target = $student->resolvedMergeTarget();
            if ($target !== null) {
                return redirect()->route('students.show', $target)
                    ->with('info', "Student {$student->student_number} was merged into {$target->student_number}. Showing the surviving master record.");
            }
        }

        $student->load([
            'guardians', 'enrollments.academicYear', 'enrollments.gradeLevel', 'enrollments.section', 'user',
            'transfers.fromSchool', 'transfers.toSchool', 'transfers.creator',
            'readmissions.academicYear', 'readmissions.gradeLevel', 'readmissions.section',
        ]);

        $attendance = $student->attendanceRecords()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $attendanceTotal = (int) $attendance->sum();
        $attendancePresent = (int) ($attendance['present'] ?? 0) + (int) ($attendance['late'] ?? 0);

        $marks = ExamMark::query()
            ->where('student_id', $student->id)
            ->whereHas('exam', fn ($q) => $q->whereNotNull('published_at'))
            ->with(['exam.subject'])
            ->get();

        $invoices = $student->invoices()->latest()->get();

        return view('students.show', [
            'student' => $student,
            'attendance' => $attendance,
            'attendanceRate' => $attendanceTotal > 0 ? round(($attendancePresent / $attendanceTotal) * 100, 1) : null,
            'marks' => $marks,
            'invoices' => $invoices,
            'balance' => $invoices->sum('balance'),
            'courseEnrollments' => $student->courseEnrollments()->with('course')->get(),
            'years' => AcademicYear::query()->orderByDesc('start_date')->get(),
            'grades' => GradeLevel::query()->with('sections')->orderBy('level')->get(),
            'guardians' => $student->guardians,
            'otherSchools' => app(TenantContext::class)->isRestricted()
                ? collect()
                : School::query()->whereKeyNot($student->school_id)->orderBy('name')->get(),
            'mergeHistory' => $student->merges()->with(['sourceStudent', 'mergedBy'])->get(),
        ]);
    }

    public function edit(Student $student): View
    {
        $this->ensureTenant($student);

        return view('students.edit', [
            'student' => $student->load('guardians'),
        ]);
    }

    public function update(Request $request, Student $student, UploadService $uploads): RedirectResponse
    {
        $this->ensureTenant($student);
        $schoolId = $this->schoolId();
        $this->normalizeRegistrationNumberInput($request);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'national_id' => ['nullable', 'string', 'max:60'],
            'language' => ['nullable', 'string', 'max:40'],
            'region' => ['nullable', 'string', 'max:100'],
            'zone' => ['nullable', 'string', 'max:100'],
            'woreda' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'living_with' => ['nullable', 'string', 'max:100'],
            'household_size' => ['nullable', 'integer', 'min:1', 'max:40'],
            'residence_type' => ['nullable', 'string', 'max:60'],
            'support_needs' => ['nullable', 'string', 'max:1000'],
            'registration_number' => ['nullable', 'string', 'max:40', Rule::unique('students', 'registration_number')->where('school_id', $schoolId)->ignore($student->id)],
            'status' => ['required', Rule::in(['active', 'transferred', 'graduated', 'archived'])],
            'photo' => $uploads->rules('student_photo'),
        ]);

        $data['registration_number'] = filled($data['registration_number'] ?? null)
            ? trim((string) $data['registration_number'])
            : null;

        if ($request->hasFile('photo')) {
            $stored = $uploads->store($request->file('photo'), 'student_photo', 'students/photos');
            if ($student->photo_path) {
                Storage::disk('local')->delete($student->photo_path);
            }
            $data['photo_path'] = $stored['path'];
        }

        unset($data['photo'], $data['living_with'], $data['household_size'], $data['residence_type'], $data['support_needs']);

        $data['sociodemographic'] = array_filter([
            'living_with' => $request->input('living_with'),
            'household_size' => $request->input('household_size'),
            'residence_type' => $request->input('residence_type'),
        ], fn ($value) => $value !== null && $value !== '');

        $data['support_needs'] = $request->filled('support_needs') ? ['notes' => $request->input('support_needs')] : null;

        $old = $student->only(['first_name', 'middle_name', 'last_name', 'registration_number', 'status']);
        $student->update($data);

        $this->audit('student.updated', $student, "Student {$student->fullName()} updated", $old, $student->only(['first_name', 'middle_name', 'last_name', 'registration_number', 'status']));

        return redirect()->route('students.show', $student)->with('success', 'Student record updated.');
    }

    public function archive(Student $student): RedirectResponse
    {
        $this->ensureTenant($student);

        $student->update(['status' => 'archived']);
        if ($student->user) {
            $student->user->update(['status' => 'suspended']);
        }
        $student->delete();

        $this->audit('student.archived', $student, "Student {$student->fullName()} archived");

        return redirect()->route('students.index')->with('success', 'Student archived. Historical academic records are preserved.');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->schoolId();

        $query = Student::query()->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'guardians']);

        if ($request->filled('grade_level_id')) {
            $query->whereHas('enrollments', fn ($q) => $q->where('grade_level_id', $request->integer('grade_level_id'))->where('status', 'active'));
        }

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Student ID', 'Registration number', 'First name', 'Middle name', 'Last name', 'Gender', 'Date of birth', 'Grade', 'Section', 'Guardian', 'Guardian phone', 'Status']);

            $query->chunk(200, function ($students) use ($out) {
                foreach ($students as $student) {
                    $enrollment = $student->activeEnrollment;
                    $guardian = $student->primaryGuardian();
                    fputcsv($out, [
                        $student->student_number,
                        $student->displayRegistrationNumber(),
                        $student->first_name,
                        $student->middle_name,
                        $student->last_name,
                        $student->gender,
                        $student->date_of_birth?->format('Y-m-d'),
                        $enrollment?->gradeLevel?->name,
                        $enrollment?->section?->name,
                        $guardian?->full_name,
                        $guardian?->phone,
                        $student->status,
                    ]);
                }
            });

            fclose($out);
        }, 'students-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request, StudentImportService $importService, UploadService $uploads): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $request->validate([
            'file' => $uploads->rules('student_csv', true),
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
        ]);

        $contents = (string) $request->file('file')->get();
        $originalName = $request->file('file')->getClientOriginalName();

        try {
            $normalized = $importService->normalizeUploadContents($contents, $originalName);
            $contents = $normalized['contents'];
            $headers = $importService->parseHeaders($contents);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $mapping = $importService->suggestMapping($headers);
        $missing = $importService->missingRequiredFields($mapping);
        if ($missing !== []) {
            return back()->with('error', "The import file is missing the required column: {$missing[0]}.");
        }

        $result = $importService->import($contents, $mapping, $schoolId, (int) $request->integer('academic_year_id'));
        $format = $normalized['source_format'] === 'xlsx' ? 'Excel' : 'CSV';

        Audit::log('student.imported', null, "Imported {$result['imported']} student(s) from {$format}", [], [
            'imported' => $result['imported'],
            'failed' => count($result['errors']),
            'academic_year_id' => $request->integer('academic_year_id'),
            'original_name' => $originalName,
            'source_format' => $normalized['source_format'],
        ], $schoolId);

        $message = "{$result['imported']} student(s) imported.";
        if ($result['errors'] !== []) {
            $message .= ' '.count($result['errors']).' row(s) failed. First issue: '.$result['errors'][0];
        }

        return redirect()->route('students.index')->with($result['errors'] === [] ? 'success' : 'warning', $message);
    }

    public function photo(Student $student)
    {
        $this->ensureTenant($student);

        abort_unless($student->photo_path && Storage::disk('local')->exists($student->photo_path), 404);

        return response()->file(Storage::disk('local')->path($student->photo_path), [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function idCard(Student $student): View
    {
        $this->ensureTenant($student);
        $student->load(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'school']);

        return view('students.id-card', compact('student'));
    }

    public function idCardPdf(Student $student): Response
    {
        $this->ensureTenant($student);
        $student->load(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'school']);

        $logoPath = $student->school?->logo_path
            && Storage::disk('public')->exists($student->school->logo_path)
            ? Storage::disk('public')->path($student->school->logo_path)
            : null;

        $photoPath = $student->photo_path && Storage::disk('local')->exists($student->photo_path)
            ? Storage::disk('local')->path($student->photo_path)
            : null;

        $pdf = Pdf::loadView('students.pdf.id-card', [
            'student' => $student,
            'logoPath' => $logoPath,
            'photoPath' => $photoPath,
        ])->setPaper('a4');

        return $pdf->download('student-id-'.$student->student_number.'.pdf');
    }

    public function registrationForm(Student $student): View
    {
        $this->ensureTenant($student);
        $student->load([
            'school', 'guardians', 'activeEnrollment.gradeLevel', 'activeEnrollment.section',
            'enrollments.academicYear', 'enrollments.gradeLevel', 'enrollments.section',
        ]);

        return view('students.registration-form', compact('student'));
    }

    public function transfer(Request $request, Student $student): RedirectResponse
    {
        $this->ensureTenant($student);

        $data = $request->validate([
            'transfer_date' => ['required', 'date', 'before_or_equal:today'],
            'to_school_id' => [
                'nullable', 'integer',
                Rule::exists('schools', 'id')->where(fn ($query) => $query->where('id', '!=', $student->school_id)),
            ],
            'destination_school' => ['nullable', 'required_without:to_school_id', 'string', 'max:150'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $enrollment = $student->activeEnrollment;

        if ($student->status !== 'active' || $enrollment === null) {
            return back()->withInput()->withErrors([
                'transfer_date' => 'Only active students with an active enrolment can be transferred.',
            ]);
        }

        $transferDate = Carbon::parse($data['transfer_date'])->toDateString();

        if ($enrollment->enrolled_on && $transferDate < $enrollment->enrolled_on->toDateString()) {
            return back()->withInput()->withErrors([
                'transfer_date' => 'The transfer date cannot be before the active enrolment start date.',
            ]);
        }

        $toSchool = ! empty($data['to_school_id']) ? School::query()->findOrFail($data['to_school_id']) : null;

        try {
            DB::transaction(function () use ($student, $enrollment, $data, $transferDate, $toSchool) {
                $enrollment->update([
                    'status' => 'transferred',
                    'left_on' => $transferDate,
                ]);

                $student->update(['status' => 'transferred']);

                if ($student->user) {
                    $student->user->update(['status' => 'suspended']);
                }

                $transfer = StudentTransfer::create([
                    'student_id' => $student->id,
                    'from_school_id' => $student->school_id,
                    'to_school_id' => $toSchool?->id,
                    'destination_school' => $toSchool ? null : $data['destination_school'],
                    'from_enrollment_id' => $enrollment->id,
                    'transfer_date' => $transferDate,
                    'reason' => $data['reason'],
                    'created_by' => auth()->id(),
                ]);

                $this->audit(
                    'student.transferred',
                    $student,
                    "Student {$student->fullName()} transferred to {$transfer->destinationLabel()}",
                    ['status' => 'active', 'enrollment_status' => 'active'],
                    [
                        'status' => 'transferred',
                        'enrollment_status' => 'transferred',
                        'enrollment_id' => $enrollment->id,
                        'to_school_id' => $toSchool?->id,
                        'destination_school' => $transfer->destinationLabel(),
                        'transfer_date' => $transferDate,
                        'reason' => $data['reason'],
                    ],
                );
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors([
                'transfer_date' => 'The transfer could not be recorded. Please try again.',
            ]);
        }

        $destinationName = $toSchool?->name ?? $data['destination_school'];

        return redirect()->route('students.show', $student)
            ->with('success', "Student {$student->fullName()} transferred to {$destinationName}.");
    }

    public function linkGuardian(Request $request, Student $student, StudentAdmissionService $service): RedirectResponse
    {
        $this->ensureTenant($student);

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'relationship' => ['required', 'string', 'max:40'],
            'alt_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['nullable', 'boolean'],
            'is_emergency' => ['nullable', 'boolean'],
            'verified' => ['nullable', 'boolean'],
        ]);

        $service->linkGuardian($student, $data);

        return back()->with('success', 'Guardian linked to the student.');
    }

    public function unlinkGuardian(Student $student, Guardian $guardian): RedirectResponse
    {
        $this->ensureTenant($student);
        abort_unless($student->guardians()->where('guardian_id', $guardian->id)->exists(), 404);

        $student->guardians()->detach($guardian->id);
        $this->audit('guardian.unlinked', $student, "Guardian {$guardian->full_name} unlinked");

        return back()->with('success', 'Guardian unlinked.');
    }

    public function verifyGuardianPhone(Student $student, Guardian $guardian): RedirectResponse
    {
        $this->ensureTenant($student);
        abort_unless($student->guardians()->where('guardian_id', $guardian->id)->exists(), 404);

        $guardian->update(['phone_verified_at' => now()]);
        $this->audit('guardian.phone_verified', $guardian, "Guardian phone verified for {$guardian->full_name}");

        return back()->with('success', 'Guardian phone marked as verified. Absence alerts can now be delivered to this number.');
    }

    public function createGuardianAccount(Student $student, Guardian $guardian, AccountProvisioner $provisioner): RedirectResponse
    {
        $this->ensureTenant($student);
        abort_unless($student->guardians()->where('guardian_id', $guardian->id)->exists(), 404);

        if ($guardian->user_id) {
            return back()->with('error', 'This guardian already has a portal account.');
        }

        $result = $provisioner->create(
            $student->school_id,
            $guardian->full_name,
            'parent',
            preg_replace('/[^\d]/', '', $guardian->phone),
            $guardian->email,
            $guardian->phone,
        );

        $guardian->update(['user_id' => $result['user']->id]);
        $this->audit('guardian.account_created', $guardian, "Parent portal account created for {$guardian->full_name}");

        return back()->with('success', "Parent account created. Username: {$result['user']->username}. Temporary password: {$result['password']} — share securely.");
    }

    public function createStudentAccount(Student $student, AccountProvisioner $provisioner): RedirectResponse
    {
        $this->ensureTenant($student);

        if ($student->user_id) {
            return back()->with('error', 'This student already has a portal account.');
        }

        $result = $provisioner->create(
            $student->school_id,
            $student->fullName(),
            'student',
            strtolower($student->student_number),
            null,
        );

        $student->update(['user_id' => $result['user']->id]);
        $this->audit('student.account_created', $student, "Student portal account created for {$student->fullName()}");

        return back()->with('success', "Student account created. Username: {$result['user']->username}. Temporary password: {$result['password']} — share securely.");
    }

    public function storeEnrollment(Request $request, Student $student, StudentAdmissionService $service): RedirectResponse
    {
        $this->ensureTenant($student);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'grade_level_id' => ['required', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'enrolled_on' => ['required', 'date'],
            'admission_category' => ['nullable', 'string', 'max:40'],
            'transfer_note' => ['nullable', 'string', 'max:500'],
            're_admission_reason' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($data['section_id'])) {
            $section = Section::query()->findOrFail($data['section_id']);
            if ((int) $section->grade_level_id !== (int) $data['grade_level_id']) {
                return back()->withErrors(['section_id' => 'The selected section does not belong to the selected grade.']);
            }
        }

        $previousStatus = $student->status;
        $isReadmission = in_array($previousStatus, ['transferred', 'archived'], true);

        try {
            DB::transaction(function () use ($student, $data, $service, $isReadmission, $previousStatus) {
                StudentEnrollment::query()
                    ->where('student_id', $student->id)
                    ->where('status', 'active')
                    ->update(['status' => 'transferred', 'left_on' => $data['enrolled_on']]);

                $enrollment = $service->enroll($student, $data);

                if ($isReadmission) {
                    StudentReadmission::create([
                        'school_id' => $student->school_id,
                        'student_id' => $student->id,
                        'academic_year_id' => $enrollment->academic_year_id,
                        'grade_level_id' => $enrollment->grade_level_id,
                        'section_id' => $enrollment->section_id,
                        'previous_status' => $previousStatus,
                        'readmitted_on' => $enrollment->enrolled_on,
                        'reason' => $data['re_admission_reason'] ?? $data['transfer_note'] ?? null,
                        'created_by' => auth()->id(),
                    ]);

                    $student->update(['status' => 'active']);

                    if ($student->user && $student->user->status === 'suspended') {
                        $student->user->update(['status' => 'active']);
                    }
                }
            });
        } catch (\RuntimeException $e) {
            return back()->withErrors(['section_id' => $e->getMessage()]);
        }

        if ($isReadmission) {
            $this->audit(
                'student.readmitted',
                $student,
                "Student {$student->fullName()} re-admitted",
                ['status' => $previousStatus],
                [
                    'status' => 'active',
                    'academic_year_id' => $data['academic_year_id'],
                    'grade_level_id' => $data['grade_level_id'],
                    'section_id' => $data['section_id'] ?? null,
                    'readmitted_on' => $data['enrolled_on'],
                    'reason' => $data['re_admission_reason'] ?? $data['transfer_note'] ?? null,
                ],
            );

            return back()->with('success', 'Re-admission recorded and student status restored to active.');
        }

        $this->audit('student.enrolled', $student, "New enrollment recorded for {$student->fullName()}");

        return back()->with('success', 'Enrollment recorded and previous placement closed.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function normalizeRegistrationNumberInput(Request $request): void
    {
        $value = $request->input('registration_number');

        if (is_string($value)) {
            $trimmed = trim($value);
            $request->merge(['registration_number' => $trimmed !== '' ? $trimmed : null]);
        }
    }

    protected function validateStudent(Request $request, int $schoolId, UploadService $uploads): array
    {
        $this->normalizeRegistrationNumberInput($request);

        return $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'registration_number' => ['nullable', 'string', 'max:40', Rule::unique('students', 'registration_number')->where('school_id', $schoolId)],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'national_id' => ['nullable', 'string', 'max:60'],
            'language' => ['nullable', 'string', 'max:40'],
            'region' => ['nullable', 'string', 'max:100'],
            'zone' => ['nullable', 'string', 'max:100'],
            'woreda' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'living_with' => ['nullable', 'string', 'max:100'],
            'household_size' => ['nullable', 'integer', 'min:1', 'max:40'],
            'residence_type' => ['nullable', 'string', 'max:60'],
            'support_needs' => ['nullable', 'string', 'max:1000'],
            'photo' => $uploads->rules('student_photo'),
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'grade_level_id' => ['required', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'roll_number' => ['nullable', 'string', 'max:20'],
            'admission_date' => ['nullable', 'date'],
            'admission_category' => ['nullable', 'string', 'max:40'],
            'previous_school' => ['nullable', 'string', 'max:150'],
            'previous_grade' => ['nullable', 'string', 'max:30'],
            'guardian_name' => ['required', 'string', 'max:150'],
            'guardian_phone' => ['required', 'string', 'max:30'],
            'guardian_relationship' => ['required', 'string', 'max:40'],
            'guardian_email' => ['nullable', 'email', 'max:150'],
            'guardian_address' => ['nullable', 'string', 'max:255'],
            'guardian_verified' => ['nullable', 'boolean'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'father_phone' => ['nullable', 'string', 'max:30'],
            'mother_name' => ['nullable', 'string', 'max:150'],
            'mother_phone' => ['nullable', 'string', 'max:30'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ]);
    }

    protected function storeGuardians(Request $request, Student $student, StudentAdmissionService $service): void
    {
        $service->linkGuardian($student, [
            'full_name' => $request->input('guardian_name'),
            'phone' => $request->input('guardian_phone'),
            'relationship' => $request->input('guardian_relationship'),
            'email' => $request->input('guardian_email'),
            'address' => $request->input('guardian_address'),
            'verified' => $request->boolean('guardian_verified'),
            'is_primary' => true,
        ]);

        foreach ([
            ['relationship' => 'father', 'name' => 'father_name', 'phone' => 'father_phone'],
            ['relationship' => 'mother', 'name' => 'mother_name', 'phone' => 'mother_phone'],
        ] as $relation) {
            if ($request->filled($relation['name']) && $request->filled($relation['phone'])) {
                $service->linkGuardian($student, [
                    'full_name' => $request->input($relation['name']),
                    'phone' => $request->input($relation['phone']),
                    'relationship' => $relation['relationship'],
                    'verified' => false,
                ]);
            }
        }
    }

    protected function currentAcademicYear(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_current', true)->first()
            ?? AcademicYear::query()->orderByDesc('start_date')->first();
    }
}
