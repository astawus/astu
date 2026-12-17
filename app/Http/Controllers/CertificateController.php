<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Certificate;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CertificateController extends Controller
{
    public const TYPES = ['completion' => 'Certificate of Completion', 'graduation' => 'Graduation Certificate', 'merit' => 'Certificate of Merit', 'participation' => 'Certificate of Participation', 'character' => 'Character Certificate', 'other' => 'Other'];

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

    public function store(Request $request): RedirectResponse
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

        $certificate = Certificate::query()->create([
            'school_id' => $schoolId,
            'student_id' => $student->id,
            'type' => $data['type'],
            'title' => ($data['title'] ?? null) ?: self::TYPES[$data['type']],
            'verification_number' => $this->uniqueVerificationNumber($school?->code ?? 'IEMS'),
            'academic_year_id' => $data['academic_year_id'] ?? null,
            'issued_by' => $request->user()->id,
            'issued_at' => now(),
            'meta' => [
                'remarks' => $data['remarks'] ?? null,
                'student_name' => $student->fullName(),
                'student_number' => $student->student_number,
                'school_name' => $school?->name,
                'issued_by_name' => $request->user()->name,
            ],
        ]);

        $this->audit('certificate.issued', $certificate, "Certificate {$certificate->verification_number} issued to {$student->fullName()}");

        return redirect()->route('certificates.show', $certificate)
            ->with('success', "Certificate issued. Verification number: {$certificate->verification_number}.");
    }

    public function show(Certificate $certificate): View
    {
        $this->ensureTenant($certificate);

        $certificate->load(['student.activeEnrollment.gradeLevel', 'academicYear', 'school']);

        return view('certificates.show', compact('certificate'));
    }

    protected function uniqueVerificationNumber(string $schoolCode): string
    {
        do {
            $number = 'CERT-'.strtoupper($schoolCode).'-'.now()->format('y').'-'.strtoupper(Str::random(6));
        } while (Certificate::withoutGlobalScopes()->where('verification_number', $number)->exists());

        return $number;
    }
}
