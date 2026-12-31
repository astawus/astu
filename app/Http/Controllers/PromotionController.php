<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Certificate;
use App\Models\GradeLevel;
use App\Models\PromotionRecord;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Services\CertificateService;
use App\Services\ResultService;
use App\Services\StudentAdmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PromotionController extends Controller
{
    public function index(Request $request, ResultService $results): View
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $year = $request->integer('academic_year_id')
            ? $years->firstWhere('id', $request->integer('academic_year_id'))
            : ($years->firstWhere('is_current', true) ?? $years->first());

        abort_unless($year, 404, 'Create an academic year first.');

        $minAverage = (float) $school->setting('promotion_min_average', 50);
        $minAttendance = (float) $school->setting('promotion_min_attendance', 75);

        $enrollments = StudentEnrollment::query()
            ->where('academic_year_id', $year->id)
            ->where('status', 'active')
            ->with(['student', 'gradeLevel', 'section'])
            ->get()
            ->filter(fn ($enrollment) => $enrollment->student && $enrollment->student->status === 'active');

        $records = PromotionRecord::query()
            ->where('academic_year_id', $year->id)
            ->get()
            ->keyBy('student_id');

        $studentIds = $enrollments->pluck('student_id');
        $averages = $results->averagesForStudents($studentIds, $year->id);
        $attendanceRates = $results->attendanceRatesForStudents($studentIds, $year);
        $promotionCertificates = Certificate::query()
            ->where('type', CertificateService::TYPE_PROMOTION)
            ->where('academic_year_id', $year->id)
            ->whereIn('student_id', $studentIds)
            ->get()
            ->keyBy('student_id');

        $rows = $enrollments->map(function (StudentEnrollment $enrollment) use ($averages, $attendanceRates, $minAverage, $minAttendance, $records) {
            $student = $enrollment->student;
            $average = $averages[(int) $student->id] ?? null;
            $attendance = $attendanceRates[(int) $student->id] ?? null;

            $decidable = $average !== null && $attendance !== null;
            $eligible = $decidable && $average >= $minAverage && $attendance >= $minAttendance;
            $isFinalGrade = (int) $enrollment->gradeLevel?->level >= 12;

            $proposed = match (true) {
                ! $decidable => 'pending',
                $eligible && $isFinalGrade => 'graduate',
                $eligible => 'promote',
                default => 'repeat',
            };

            return [
                'student' => $student,
                'enrollment' => $enrollment,
                'average' => $average,
                'attendance' => $attendance,
                'proposed' => $proposed,
                'record' => $records->get($student->id),
            ];
        })->sortBy(fn ($row) => $row['enrollment']->gradeLevel?->level)->values();

        $nextYear = $years->first(fn (AcademicYear $y) => $y->start_date > $year->start_date && ! $y->is_archived);

        return view('promotion.index', [
            'school' => $school,
            'years' => $years,
            'year' => $year,
            'rows' => $rows,
            'minAverage' => $minAverage,
            'minAttendance' => $minAttendance,
            'nextYear' => $nextYear,
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'promotionCertificates' => $promotionCertificates,
            'summary' => [
                'total' => $rows->count(),
                'decided' => $rows->filter(fn ($row) => $row['record'] !== null)->count(),
                'promote' => $rows->where('proposed', 'promote')->count(),
                'repeat' => $rows->where('proposed', 'repeat')->count(),
                'graduate' => $rows->where('proposed', 'graduate')->count(),
                'pending' => $rows->where('proposed', 'pending')->count(),
                'promoted' => $records->where('decision', 'promote')->count(),
            ],
        ]);
    }

    public function decide(Request $request, Student $student, ResultService $results, StudentAdmissionService $admissions): RedirectResponse
    {
        $this->ensureTenant($student);
        $school = $this->currentSchool();
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'decision' => ['required', Rule::in(['promote', 'repeat', 'graduate'])],
            'remarks' => ['nullable', 'string', 'max:500'],
            'target_academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'apply' => ['nullable', 'boolean'],
        ]);

        $year = AcademicYear::query()->findOrFail($data['academic_year_id']);
        $enrollment = StudentEnrollment::query()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $year->id)
            ->where('status', 'active')
            ->with('gradeLevel')
            ->first();

        if (! $enrollment) {
            return back()->with('error', 'This student has no active enrollment in the selected academic year.');
        }

        $average = $results->averageFor($student, $year->id);
        $attendance = $results->attendanceRate($student, $year);

        if ($average === null) {
            return back()->with('error', 'The student has no published results for this year yet. Publish exam results before deciding promotion.');
        }

        $nextGrade = $data['decision'] === 'promote'
            ? GradeLevel::query()->where('school_id', $schoolId)->where('level', $enrollment->gradeLevel->level + 1)->first()
            : $enrollment->gradeLevel;

        if ($data['decision'] === 'promote' && ! $nextGrade) {
            return back()->with('error', 'No higher grade level exists. Use “graduate” for final-grade students.');
        }

        $apply = ! empty($data['apply']);

        if ($apply && $data['decision'] !== 'graduate' && empty($data['target_academic_year_id'])) {
            return back()->with('error', 'Select a target academic year to apply the enrollment change.');
        }

        if ($apply && $data['decision'] !== 'graduate' && (int) $data['target_academic_year_id'] === (int) $year->id) {
            return back()->with('error', 'The target academic year must differ from the reviewed year.');
        }

        if ($apply && ! empty($data['section_id']) && $data['decision'] !== 'graduate') {
            $targetSection = Section::query()->find($data['section_id']);
            if (! $targetSection || (int) $targetSection->grade_level_id !== (int) $nextGrade->id) {
                return back()->with('error', 'The selected section does not belong to the target grade.');
            }
        }

        $criteria = [
            'min_average' => (float) $school->setting('promotion_min_average', 50),
            'min_attendance' => (float) $school->setting('promotion_min_attendance', 75),
        ];

        DB::transaction(function () use ($data, $student, $year, $enrollment, $average, $attendance, $criteria, $nextGrade, $apply, $admissions, $request) {
            PromotionRecord::query()->updateOrCreate(
                ['student_id' => $student->id, 'academic_year_id' => $year->id],
                [
                    'school_id' => $enrollment->school_id,
                    'from_grade_level_id' => $enrollment->grade_level_id,
                    'to_grade_level_id' => $data['decision'] === 'graduate' ? null : $nextGrade?->id,
                    'decision' => $data['decision'],
                    'average' => $average,
                    'attendance_rate' => $attendance,
                    'criteria_snapshot' => $criteria,
                    'decided_by' => $request->user()->id,
                    'decided_at' => now(),
                    'remarks' => $data['remarks'] ?? null,
                ],
            );

            if (! $apply) {
                return;
            }

            if ($data['decision'] === 'graduate') {
                $student->update(['status' => 'graduated']);
                $enrollment->update(['status' => 'completed', 'left_on' => now()->toDateString(), 'transfer_note' => 'Graduated']);

                return;
            }

            $targetYear = AcademicYear::query()->findOrFail($data['target_academic_year_id']);
            $already = StudentEnrollment::query()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $targetYear->id)
                ->where('status', 'active')
                ->exists();

            if ($already) {
                return;
            }

            if (! empty($data['section_id'])) {
                $section = Section::query()->find($data['section_id']);
                if ($section && (int) $section->grade_level_id !== (int) $nextGrade->id) {
                    throw new \RuntimeException('The selected section does not belong to the target grade.');
                }
            }

            $enrollment->update(['status' => 'completed', 'left_on' => now()->toDateString(), 'transfer_note' => ucfirst($data['decision'])]);

            $admissions->enroll($student, [
                'academic_year_id' => $targetYear->id,
                'grade_level_id' => $nextGrade->id,
                'section_id' => $data['section_id'] ?? null,
                'enrolled_on' => $targetYear->start_date->toDateString(),
                'admission_category' => 'regular',
            ]);
        });

        $this->audit('promotion.decided', $student, "Promotion decision recorded: {$data['decision']} for {$student->fullName()}");

        return back()->with('success', "Promotion decision recorded for {$student->fullName()}.".($apply ? ' The enrollment change has been applied.' : ''));
    }

    public function approveAll(Request $request, ResultService $results): RedirectResponse
    {
        $school = $this->currentSchool();
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
        ]);

        $year = AcademicYear::query()->findOrFail($data['academic_year_id']);
        $minAverage = (float) $school->setting('promotion_min_average', 50);
        $minAttendance = (float) $school->setting('promotion_min_attendance', 75);

        $created = 0;
        $skipped = 0;

        $enrollments = StudentEnrollment::query()
            ->where('academic_year_id', $year->id)->where('status', 'active')
            ->with(['student', 'gradeLevel'])->get();

        $studentIds = $enrollments->pluck('student_id');
        $averages = $results->averagesForStudents($studentIds, $year->id);
        $attendanceRates = $results->attendanceRatesForStudents($studentIds, $year);
        $existing = PromotionRecord::query()
            ->where('academic_year_id', $year->id)
            ->pluck('student_id')
            ->flip();
        $gradesByLevel = GradeLevel::query()->where('school_id', $schoolId)->get()->keyBy('level');

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            if (! $student || $student->status !== 'active' || ! $enrollment->gradeLevel) {
                continue;
            }

            if ($existing->has($student->id)) {
                continue;
            }

            $average = $averages[(int) $student->id] ?? null;
            $attendance = $attendanceRates[(int) $student->id] ?? null;

            if ($average === null) {
                $skipped++;

                continue;
            }

            $eligible = $average >= $minAverage && ($attendance ?? 0) >= $minAttendance;
            $isFinal = (int) $enrollment->gradeLevel->level >= 12;

            $decision = $eligible ? ($isFinal ? 'graduate' : 'promote') : 'repeat';
            $nextGrade = $eligible && ! $isFinal
                ? $gradesByLevel->get((int) $enrollment->gradeLevel->level + 1)
                : $enrollment->gradeLevel;

            PromotionRecord::query()->create([
                'school_id' => $schoolId,
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'from_grade_level_id' => $enrollment->grade_level_id,
                'to_grade_level_id' => $decision === 'graduate' ? null : $nextGrade?->id,
                'decision' => $decision,
                'average' => $average,
                'attendance_rate' => $attendance,
                'criteria_snapshot' => ['min_average' => $minAverage, 'min_attendance' => $minAttendance],
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'remarks' => 'Bulk decision from review screen (enrollment changes not yet applied)',
            ]);

            $created++;
        }

        $this->audit('promotion.bulk', null, "Bulk promotion decisions recorded: {$created}");

        return back()->with('success', "{$created} promotion decision(s) recorded. {$skipped} student(s) skipped because no published results exist. Enrollment changes are applied per student with “Apply enrollment”.");
    }
}
