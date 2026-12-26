<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IndicatorDefinition extends Model
{
    use BelongsToSchool, HasFactory;

    public const CATEGORIES = [
        'access' => 'Access and participation',
        'attendance' => 'Attendance',
        'achievement' => 'Academic achievement',
        'progression' => 'Progression and completion',
        'lms' => 'Digital learning (LMS)',
        'workforce' => 'Teacher workforce',
        'performance' => 'Overall performance',
    ];

    public const THRESHOLD_DIRECTIONS = [
        'at_least' => 'At least threshold',
        'at_most' => 'At most threshold',
    ];

    public const UNITS = ['percent', 'ratio', 'count', 'students', 'records', 'enrollments', 'events', 'lessons', 'currency'];

    /**
     * Built-in metric catalogue. Each metric_key maps to a computed value in MonitoringEvaluationService.
     *
     * @var array<string, array<string, mixed>>
     */
    public const METRICS = [
        'student_enrollment' => [
            'code' => 'student_enrollment',
            'name' => 'Student enrollment',
            'category' => 'access',
            'definition' => 'Active student enrollments recorded in the selected school, academic period, grade and section.',
            'numerator_label' => 'Active student enrollments',
            'denominator_label' => 'Not applicable (count)',
            'calculation_method' => 'Count of distinct students with an active enrollment record matching the filters.',
            'data_source' => 'Student enrollments register',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'Registrar / Admissions',
            'performance_threshold' => null,
            'threshold_direction' => 'at_least',
            'unit' => 'students',
            'data_quality' => 'partial',
            'sort_order' => 10,
        ],
        'registration_trends' => [
            'code' => 'registration_trends',
            'name' => 'Registration trends',
            'category' => 'access',
            'definition' => 'New student registrations dated within the selected period, with a monthly registration trend series.',
            'numerator_label' => 'Enrollments with an enrolment date inside the period',
            'denominator_label' => 'Not applicable (count)',
            'calculation_method' => 'Count of enrollment records whose enrolled_on date falls inside the selected period; monthly buckets from enrolled_on dates.',
            'data_source' => 'Student enrollments register (enrolment dates)',
            'reporting_period' => 'Selected academic period (monthly trend)',
            'responsible_unit' => 'Registrar / Admissions',
            'performance_threshold' => null,
            'threshold_direction' => 'at_least',
            'unit' => 'students',
            'data_quality' => 'partial',
            'sort_order' => 20,
        ],
        'attendance_rate' => [
            'code' => 'attendance_rate',
            'name' => 'Student attendance',
            'category' => 'attendance',
            'definition' => 'Attendance rate: present and late attendance records divided by all recorded attendance records.',
            'numerator_label' => 'Present and late records',
            'denominator_label' => 'Recorded attendance records',
            'calculation_method' => '(Present + late) / recorded attendance records x 100',
            'data_source' => 'Attendance registers',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'Academic office / Attendance',
            'performance_threshold' => 85,
            'threshold_direction' => 'at_least',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 30,
        ],
        'absence_rate' => [
            'code' => 'absenteeism_rate',
            'name' => 'Absenteeism',
            'category' => 'attendance',
            'definition' => 'Absenteeism rate: absent attendance records divided by all recorded attendance records. Excused absences are not counted as absent.',
            'numerator_label' => 'Absent records',
            'denominator_label' => 'Recorded attendance records',
            'calculation_method' => 'Absent / recorded attendance records x 100',
            'data_source' => 'Attendance registers',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'Academic office / Attendance',
            'performance_threshold' => 15,
            'threshold_direction' => 'at_most',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 40,
        ],
        'exam_average' => [
            'code' => 'academic_achievement',
            'name' => 'Academic achievement',
            'category' => 'achievement',
            'definition' => 'Average published examination score as a percentage of maximum marks.',
            'numerator_label' => 'Marks obtained in published examinations',
            'denominator_label' => 'Maximum marks for published examinations',
            'calculation_method' => 'Total marks obtained / total maximum marks x 100 (published exams, non-absent marks only)',
            'data_source' => 'Examinations and published marks',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'Academic office / Examinations',
            'performance_threshold' => 60,
            'threshold_direction' => 'at_least',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 50,
        ],
        'exam_marks' => [
            'code' => 'examination_results',
            'name' => 'Examination results',
            'category' => 'achievement',
            'definition' => 'Number of non-absent published examination marks recorded.',
            'numerator_label' => 'Published examination marks recorded',
            'denominator_label' => 'Not applicable (count)',
            'calculation_method' => 'Count of non-absent published examination marks with a recorded score.',
            'data_source' => 'Examinations and published marks',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'Examinations office',
            'performance_threshold' => null,
            'threshold_direction' => 'at_least',
            'unit' => 'records',
            'data_quality' => 'partial',
            'sort_order' => 60,
        ],
        'exam_pass_rate' => [
            'code' => 'pass_rate',
            'name' => 'Pass rate',
            'category' => 'achievement',
            'definition' => 'Share of published examination marks at or above the examination pass mark.',
            'numerator_label' => 'Marks at or above the pass mark',
            'denominator_label' => 'Published examination marks recorded',
            'calculation_method' => 'Marks at or above pass mark / published examination marks x 100',
            'data_source' => 'Examinations and published marks',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'Examinations office',
            'performance_threshold' => 70,
            'threshold_direction' => 'at_least',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 70,
        ],
        'failure_rate' => [
            'code' => 'failure_rate',
            'name' => 'Failure rate',
            'category' => 'achievement',
            'definition' => 'Share of published examination marks below the examination pass mark.',
            'numerator_label' => 'Marks below the pass mark',
            'denominator_label' => 'Published examination marks recorded',
            'calculation_method' => '(Published marks - marks at or above pass mark) / published marks x 100',
            'data_source' => 'Examinations and published marks',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'Examinations office',
            'performance_threshold' => 20,
            'threshold_direction' => 'at_most',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 80,
        ],
        'retention_rate' => [
            'code' => 'retention_rate',
            'name' => 'Student retention',
            'category' => 'progression',
            'definition' => 'Share of enrollment records in the selected academic year, grade and section that are active or completed. Enrollment status is academic-year scoped and is not narrowed by term.',
            'numerator_label' => 'Active and completed enrollments',
            'denominator_label' => 'All enrollment records in scope',
            'calculation_method' => '(Active + completed enrollments) / all enrollment records in scope x 100',
            'data_source' => 'Student enrollments register (status)',
            'reporting_period' => 'Selected academic year (enrollment status is not term scoped)',
            'responsible_unit' => 'Registrar / Academic office',
            'performance_threshold' => 90,
            'threshold_direction' => 'at_least',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 90,
        ],
        'promotion_rate' => [
            'code' => 'promotion_rate',
            'name' => 'Promotion',
            'category' => 'progression',
            'definition' => 'Share of recorded academic-year progression decisions that promote or graduate the student. Excluded when a specific term is selected.',
            'numerator_label' => 'Promote and graduate decisions',
            'denominator_label' => 'Recorded progression decisions',
            'calculation_method' => '(Promote + graduate decisions) / recorded progression decisions x 100',
            'data_source' => 'Promotion decisions',
            'reporting_period' => 'Selected academic year (not term scoped)',
            'responsible_unit' => 'Academic office',
            'performance_threshold' => 80,
            'threshold_direction' => 'at_least',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 100,
        ],
        'graduation_rate' => [
            'code' => 'graduation_rate',
            'name' => 'Graduation',
            'category' => 'progression',
            'definition' => 'Share of recorded academic-year progression decisions resulting in graduation. Excluded when a specific term is selected.',
            'numerator_label' => 'Graduate decisions',
            'denominator_label' => 'Recorded progression decisions',
            'calculation_method' => 'Graduate decisions / recorded progression decisions x 100',
            'data_source' => 'Promotion decisions',
            'reporting_period' => 'Selected academic year (not term scoped)',
            'responsible_unit' => 'Academic office',
            'performance_threshold' => null,
            'threshold_direction' => 'at_least',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 110,
        ],
        'dropout_rate' => [
            'code' => 'dropout_rate',
            'name' => 'Dropout indicators',
            'category' => 'progression',
            'definition' => 'Recorded attrition proxy: share of enrollment records with a recorded exit status of transferred or withdrawn. The system does not capture a separate dropout reason, so transfers are included; interpret with caution. Enrollment status is academic-year scoped and is not narrowed by term.',
            'numerator_label' => 'Enrollments recorded as transferred or withdrawn',
            'denominator_label' => 'All enrollment records in scope',
            'calculation_method' => '(Transferred + withdrawn enrollments) / all enrollment records in scope x 100',
            'data_source' => 'Student enrollments register (status)',
            'reporting_period' => 'Selected academic year (enrollment status is not term scoped)',
            'responsible_unit' => 'Registrar / Student affairs',
            'performance_threshold' => 5,
            'threshold_direction' => 'at_most',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 120,
        ],
        'lms_enrollments' => [
            'code' => 'lms_enrollment',
            'name' => 'LMS enrollment',
            'category' => 'lms',
            'definition' => 'Course enrollment records in the learning management system matching the selected period and filters.',
            'numerator_label' => 'LMS course enrollments',
            'denominator_label' => 'Not applicable (count)',
            'calculation_method' => 'Count of LMS course enrollment records within the period and scope.',
            'data_source' => 'LMS course enrollments',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'LMS / E-learning unit',
            'performance_threshold' => null,
            'threshold_direction' => 'at_least',
            'unit' => 'enrollments',
            'data_quality' => 'partial',
            'sort_order' => 130,
        ],
        'lms_engagement' => [
            'code' => 'lms_usage',
            'name' => 'LMS usage',
            'category' => 'lms',
            'definition' => 'Recorded LMS activity events: course enrollments, completed lessons, scored quiz attempts and assignment submissions.',
            'numerator_label' => 'LMS activity events',
            'denominator_label' => 'Not applicable (count)',
            'calculation_method' => 'Course enrollments + completed lessons + scored quiz attempts + assignment submissions',
            'data_source' => 'LMS activity tables',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'LMS / E-learning unit',
            'performance_threshold' => null,
            'threshold_direction' => 'at_least',
            'unit' => 'events',
            'data_quality' => 'partial',
            'sort_order' => 140,
        ],
        'lessons_completed' => [
            'code' => 'learning_progress',
            'name' => 'Learning progress',
            'category' => 'lms',
            'definition' => 'Completed lesson progress records recorded in the selected period and scope.',
            'numerator_label' => 'Completed lessons',
            'denominator_label' => 'Not applicable (count)',
            'calculation_method' => 'Count of lesson progress entries marked completed within the period.',
            'data_source' => 'LMS lesson progress',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'LMS / E-learning unit',
            'performance_threshold' => null,
            'threshold_direction' => 'at_least',
            'unit' => 'lessons',
            'data_quality' => 'partial',
            'sort_order' => 150,
        ],
        'course_completion_rate' => [
            'code' => 'course_completion',
            'name' => 'Course completion',
            'category' => 'lms',
            'definition' => 'Share of LMS course enrollments completed in the selected period and scope.',
            'numerator_label' => 'Completed course enrollments',
            'denominator_label' => 'Course enrollments in period',
            'calculation_method' => 'Completed course enrollments / course enrollments x 100',
            'data_source' => 'LMS course enrollments',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'LMS / E-learning unit',
            'performance_threshold' => 75,
            'threshold_direction' => 'at_least',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'sort_order' => 160,
        ],
        'teacher_workload' => [
            'code' => 'teacher_workload',
            'name' => 'Teacher workload',
            'category' => 'workforce',
            'definition' => 'Average number of active students in scope per active teacher with matching teaching assignments.',
            'numerator_label' => 'Active students in scope',
            'denominator_label' => 'Active teachers in scope with matching assignments',
            'calculation_method' => 'Active students / active teachers with matching assignments; unavailable when no active teacher matches',
            'data_source' => 'Teacher register and teaching assignments',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'Academic office / HR',
            'performance_threshold' => null,
            'threshold_direction' => 'at_least',
            'unit' => 'ratio',
            'data_quality' => 'partial',
            'sort_order' => 170,
        ],
        'school_performance' => [
            'code' => 'school_performance',
            'name' => 'School performance',
            'category' => 'performance',
            'definition' => 'Unweighted mean of the observed percentage rates available in scope: attendance, published examination average, pass rate, promotion rate, LMS course completion and retention. Missing rates are excluded rather than treated as zero.',
            'numerator_label' => 'Sum of available observed rates',
            'denominator_label' => 'Number of available observed rates',
            'calculation_method' => 'Arithmetic mean of available observed percentage rates in scope',
            'data_source' => 'Derived from recorded school indicators',
            'reporting_period' => 'Selected academic period',
            'responsible_unit' => 'School leadership / M&E unit',
            'performance_threshold' => 60,
            'threshold_direction' => 'at_least',
            'unit' => 'percent',
            'data_quality' => 'estimated',
            'sort_order' => 180,
        ],
    ];

    protected $fillable = [
        'school_id', 'code', 'name', 'category', 'metric_key', 'definition',
        'numerator_label', 'denominator_label', 'calculation_method', 'data_source',
        'reporting_period', 'responsible_unit', 'performance_threshold', 'threshold_direction',
        'unit', 'data_quality', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'performance_threshold' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function metricKeys(): array
    {
        return array_keys(self::METRICS);
    }

    /**
     * Built-in definition attributes keyed by code.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function defaultCatalog(): array
    {
        $catalog = [];

        foreach (self::METRICS as $metricKey => $attributes) {
            $catalog[$attributes['code']] = [
                'metric_key' => $metricKey,
                ...$attributes,
            ];
        }

        return $catalog;
    }

    /**
     * Effective definitions for a school: stored overrides merged over the built-in catalogue,
     * plus any custom metric-based definitions stored for the school.
     *
     * @return Collection<int, IndicatorDefinition>
     */
    public static function effectiveForSchool(int $schoolId): Collection
    {
        $stored = static::query()
            ->withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->get()
            ->keyBy('code');
        $catalog = self::defaultCatalog();

        $definitions = collect($catalog)->map(function (array $attributes, string $code) use ($schoolId, $stored): self {
            if ($stored->has($code)) {
                return $stored->get($code);
            }

            return new self([
                'school_id' => $schoolId,
                'is_active' => true,
                ...$attributes,
            ]);
        });

        $custom = $stored->reject(fn (self $definition) => array_key_exists($definition->code, $catalog));

        return new Collection(
            $definitions->concat($custom)
                ->sortBy(fn (self $definition) => sprintf('%05d|%s', (int) $definition->sort_order, mb_strtolower((string) $definition->name)))
                ->values()
                ->all()
        );
    }
}
