<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Certificate;
use App\Models\PromotionRecord;
use App\Models\Student;
use App\Services\CertificateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CertificateController extends Controller
{
    public const TYPES = [
        'admission' => 'Admission Confirmation',
        'enrollment' => 'Certificate of Enrollment',
        'promotion' => 'Certificate of Promotion',
        'completion' => 'Certificate of Completion',
        'graduation' => 'Graduation Certificate',
        'merit' => 'Certificate of Merit',
        'participation' => 'Certificate of Participation',
        'character' => 'Character Certificate',
        'other' => 'Other',
    ];

    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();

        $query = Certificate::query()->with(['student', 'academicYear'])->latest('issued_at');

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('verification_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($student) => $student->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%"));
            });
        }

        if ($type = $request->string('type')->toString()) {
            $query->where('type', $type);
        }

        return view('certificates.index', [
            'certificates' => $query->paginate(20)->withQueryString(),
            'students' => Student::query()->where('status', 'active')->orderBy('first_name')->get(),
            'years' => AcademicYear::query()->orderByDesc('start_date')->get(),
            'types' => self::TYPES,
            'stats' => [
                'total' => Certificate::query()->count(),
                'this_year' => Certificate::query()->whereYear('issued_at', now()->year)->count(),
            ],
        ]);
    }

    public function store(Request $request, CertificateService $certificates): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $school = $this->currentSchool();

        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'title' => ['nullable', 'string', 'max:150'],
            'academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $student = Student::query()->findOrFail($data['student_id']);

        if ($data['type'] === CertificateService::TYPE_PROMOTION) {
            $year = isset($data['academic_year_id'])
                ? AcademicYear::query()->find($data['academic_year_id'])
                : null;

            $result = $certificates->issuePromotion(
                $student,
                $year,
                $request->user(),
                $data['remarks'] ?? null,
                $data['title'] ?? null,
            );

            return redirect()->route('certificates.show', $result['certificate'])
                ->with('success', $result['created']
                    ? "Promotion certificate issued. Verification number: {$result['certificate']->verification_number}."
                    : 'A promotion certificate already exists for this student and academic year.');
        }

        $selectedYear = isset($data['academic_year_id'])
            ? AcademicYear::query()->find($data['academic_year_id'])
            : null;

        $enrollment = $student->enrollments()
            ->with(['academicYear', 'gradeLevel', 'section'])
            ->when($selectedYear, fn ($query) => $query->where('academic_year_id', $selectedYear->id))
            ->where('status', 'active')
            ->first()
            ?? $student->enrollments()
                ->with(['academicYear', 'gradeLevel', 'section'])
                ->when($selectedYear, fn ($query) => $query->where('academic_year_id', $selectedYear->id))
                ->first();

        if (in_array($data['type'], ['admission', 'enrollment'], true) && $enrollment === null) {
            throw ValidationException::withMessages([
                'academic_year_id' => 'An enrolment record is required before issuing this certificate.',
            ]);
        }

        $academicYearId = $data['academic_year_id'] ?? $enrollment?->academic_year_id;

        $certificate = Certificate::query()->create([
            'school_id' => $schoolId,
            'student_id' => $student->id,
            'type' => $data['type'],
            'title' => ($data['title'] ?? null) ?: self::TYPES[$data['type']],
            'verification_number' => $certificates->uniqueVerificationNumber($school?->code ?? 'IEMS'),
            'academic_year_id' => $academicYearId,
            'issued_by' => $request->user()->id,
            'issued_at' => now(),
            'meta' => [
                'remarks' => $data['remarks'] ?? null,
                'student_name' => $student->fullName(),
                'student_number' => $student->student_number,
                'school_name' => $school?->name,
                'issued_by_name' => $request->user()->name,
                'academic_year_name' => $enrollment?->academicYear?->name ?? $selectedYear?->name,
                'grade_name' => $enrollment?->gradeLevel?->name,
                'section_name' => $enrollment?->section?->name,
                'enrolled_on' => $enrollment?->enrolled_on?->toDateString(),
                'admission_date' => $student->admission_date?->toDateString(),
                'admission_category' => $enrollment?->admission_category,
                'previous_school' => $enrollment?->previous_school,
            ],
        ]);

        $this->audit('certificate.issued', $certificate, "Certificate {$certificate->verification_number} issued to {$student->fullName()}");

        return redirect()->route('certificates.show', $certificate)
            ->with('success', "Certificate issued. Verification number: {$certificate->verification_number}.");
    }

    public function reissue(Request $request, Certificate $certificate, CertificateService $certificates): RedirectResponse
    {
        $this->ensureTenant($certificate);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $replacement = $certificates->reissue($certificate, $request->user(), $data['reason']);

        return redirect()->route('certificates.show', $replacement)
            ->with('success', "Certificate reissued. New verification number: {$replacement->verification_number}.");
    }

    public function storePromotion(Request $request, Student $student, CertificateService $certificates): RedirectResponse
    {
        $this->ensureTenant($student);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $year = isset($data['academic_year_id'])
            ? AcademicYear::query()->find($data['academic_year_id'])
            : null;

        $result = $certificates->issuePromotion(
            $student,
            $year,
            $request->user(),
            $data['remarks'] ?? null,
        );

        return redirect()->route('certificates.show', $result['certificate'])
            ->with('success', $result['created']
                ? "Promotion certificate generated for {$student->fullName()}."
                : 'A promotion certificate already exists for this student and academic year.');
    }

    public function storePromotionBatch(Request $request, CertificateService $certificates): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
        ]);

        $year = AcademicYear::query()->findOrFail($data['academic_year_id']);
        $records = PromotionRecord::query()
            ->where('academic_year_id', $year->id)
            ->where('decision', 'promote')
            ->with('student')
            ->get();

        $created = 0;
        $existing = 0;
        $skipped = 0;

        foreach ($records as $record) {
            if (! $record->student) {
                $skipped++;

                continue;
            }

            try {
                $result = $certificates->issuePromotion($record->student, $year, $request->user());

                if ($result['created']) {
                    $created++;
                } else {
                    $existing++;
                }
            } catch (ValidationException) {
                $skipped++;
            }
        }

        $this->audit('certificate.promotion_bulk', null, "Bulk promotion certificates for {$year->name}: {$created} created, {$existing} existing, {$skipped} skipped");

        return back()->with('success', "{$created} promotion certificate(s) generated. {$existing} already existed. {$skipped} skipped.");
    }

    public function show(Certificate $certificate): View
    {
        $this->ensureTenant($certificate);

        $certificate->load([
            'student.activeEnrollment.gradeLevel', 'student.activeEnrollment.section',
            'academicYear', 'school', 'issuedBy',
            'reissues.replacement', 'reissues.reissuedBy', 'originReissue.certificate',
        ]);

        return view('certificates.show', [
            'certificate' => $certificate,
            'qrSvg' => $certificate->verificationQrSvg(3),
        ]);
    }

    public function pdf(Certificate $certificate): Response
    {
        $this->ensureTenant($certificate);

        $certificate->load([
            'student.activeEnrollment.gradeLevel', 'student.activeEnrollment.section',
            'academicYear', 'school', 'issuedBy',
            'reissues.replacement', 'reissues.reissuedBy', 'originReissue.certificate',
        ]);

        $logoPath = $certificate->school?->logo_path
            && Storage::disk('public')->exists($certificate->school->logo_path)
            ? Storage::disk('public')->path($certificate->school->logo_path)
            : null;

        $pdf = Pdf::loadView('certificates.pdf.certificate', [
            'certificate' => $certificate,
            'qrSvg' => $certificate->verificationQrSvg(2),
            'logoPath' => $logoPath,
        ])->setPaper('a4');

        return $pdf->download('certificate-'.$certificate->verification_number.'.pdf');
    }
}
