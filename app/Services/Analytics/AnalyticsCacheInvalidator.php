<?php

namespace App\Services\Analytics;

use App\Models\AcademicYear;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\LessonProgress;
use App\Models\Payment;
use App\Models\QuizAttempt;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Model;

class AnalyticsCacheInvalidator
{
    /**
     * Models whose writes change one or more cached analytics aggregates.
     *
     * @var array<int, class-string<Model>>
     */
    public const MODELS = [
        AcademicYear::class,
        AssignmentSubmission::class,
        AttendanceRecord::class,
        AttendanceSession::class,
        Course::class,
        CourseEnrollment::class,
        Exam::class,
        ExamMark::class,
        GradeLevel::class,
        Invoice::class,
        LessonProgress::class,
        Payment::class,
        QuizAttempt::class,
        Section::class,
        Student::class,
        StudentEnrollment::class,
        Subject::class,
        Teacher::class,
    ];

    public function __construct(private AnalyticsSummaryService $summaries) {}

    /**
     * Register model events once per application boot.
     */
    public function register(): void
    {
        foreach (self::MODELS as $model) {
            $model::saved(fn (Model $record) => $this->invalidate($record));
            $model::deleted(fn (Model $record) => $this->invalidate($record));
        }
    }

    public function invalidate(Model $record): void
    {
        $schoolId = $record->getAttribute('school_id');

        if ($schoolId === null || $schoolId === '') {
            return;
        }

        $this->summaries->invalidateSchool((int) $schoolId);
    }
}
