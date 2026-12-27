<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\PromotionRecord;
use App\Models\School;
use App\Models\User;
use App\Services\ComparativeAnalysisService;
use App\Services\MonitoringEvaluationService;
use App\Services\RegressionService;
use Database\Seeders\AbadirSecondarySchoolSeeder;
use Database\Seeders\AbokerSecondarySchoolSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class DemoSchoolSeedersTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_demo_school_seeders_refuse_to_run_in_production(): void
    {
        $this->seedAccessControl();

        try {
            $this->app['env'] = 'production';

            (new AbadirSecondarySchoolSeeder)->run();
            (new AbokerSecondarySchoolSeeder)->run();
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertDatabaseMissing('schools', ['code' => AbadirSecondarySchoolSeeder::SCHOOL_CODE]);
        $this->assertDatabaseMissing('schools', ['code' => AbokerSecondarySchoolSeeder::SCHOOL_CODE]);
    }

    public function test_demo_school_seeders_create_both_schools_with_analytics_ready_data_and_are_idempotent(): void
    {
        $this->seed(AbadirSecondarySchoolSeeder::class);
        $this->seed(AbokerSecondarySchoolSeeder::class);

        $abadir = School::withoutGlobalScopes()->where('code', 'ABADIR')->firstOrFail();
        $aboker = School::withoutGlobalScopes()->where('code', 'ABOKER')->firstOrFail();

        $this->assertSame('Abadir Secondary School', $abadir->name);
        $this->assertSame('Aboker Secondary School', $aboker->name);
        $this->assertNotSame($abadir->telephone, $aboker->telephone);
        $this->assertNotSame($abadir->official_email, $aboker->official_email);
        $this->assertNotNull(User::query()->where('username', 'aboker.admin')->first());
        $this->assertNotNull(User::query()->where('username', 'aboker.student')->first());
        $this->assertNotNull(User::query()->where('username', 'aboker.parent')->first());

        foreach ([$abadir, $aboker] as $school) {
            $this->assertSame(
                ['2026/2027', '2025/2026'],
                AcademicYear::withoutGlobalScopes()->where('school_id', $school->id)->orderByDesc('name')->pluck('name')->all(),
            );
            $this->assertSame(
                6,
                AcademicTerm::withoutGlobalScopes()->where('school_id', $school->id)->count(),
            );
            $this->assertGreaterThanOrEqual(3, Exam::withoutGlobalScopes()->where('school_id', $school->id)->whereNotNull('published_at')->count());
            $this->assertGreaterThanOrEqual(90, ExamMark::withoutGlobalScopes()->where('school_id', $school->id)->count());
            $this->assertGreaterThanOrEqual(15, AttendanceSession::withoutGlobalScopes()->where('school_id', $school->id)->count());
            $this->assertGreaterThanOrEqual(200, AttendanceRecord::withoutGlobalScopes()->where('school_id', $school->id)->count());
            $this->assertGreaterThanOrEqual(30, CourseEnrollment::withoutGlobalScopes()->where('school_id', $school->id)->count());
            $this->assertGreaterThanOrEqual(25, PromotionRecord::withoutGlobalScopes()->where('school_id', $school->id)->count());
        }

        $regression = app(RegressionService::class);

        foreach ([$abadir, $aboker] as $school) {
            $dataset = $regression->dataset($school->id);
            $this->assertGreaterThanOrEqual(RegressionService::MIN_OBSERVATIONS, $dataset->count());
            $this->assertGreaterThanOrEqual(2, $dataset->pluck('period_key')->unique()->count());
            $targetClasses = $dataset->filter(fn (array $row): bool => (float) $row['target'] < RegressionService::PASS_THRESHOLD)->count();
            $this->assertGreaterThanOrEqual(3, $targetClasses);
            $this->assertGreaterThan(0, $dataset->count() - $targetClasses);

            $trained = $regression->train($school->id);
            $this->assertNotEmpty($trained['diagnostics']['features']);
            $this->assertSame('temporal_holdout', $trained['diagnostics']['validation_method']);
            $this->assertNotNull($trained['diagnostics']['classification']);
            $this->assertGreaterThanOrEqual(3, $regression->schoolTrend($school->id)['observed'] !== [] ? count($regression->schoolTrend($school->id)['observed']) : 0);
            $this->assertTrue($regression->schoolTrend($school->id)['sufficient']);
        }

        $comparison = app(ComparativeAnalysisService::class)->compareSchools(['academic_year_name' => '2025/2026']);
        $rows = collect($comparison['rows'])->keyBy(fn (array $row): string => $row['school']->code);

        foreach (['ABADIR', 'ABOKER'] as $code) {
            $this->assertArrayHasKey($code, $rows->all());
            $row = $rows[$code];
            $this->assertTrue($row['has_data']);
            $this->assertGreaterThan(0, $row['students']);
            $this->assertGreaterThan(0, $row['attendance_records']);
            $this->assertGreaterThan(0, $row['exam_marks']);
            $this->assertGreaterThan(0, $row['promotion_records']);
            $this->assertGreaterThan(0, $row['lms_enrollments']);
            $this->assertGreaterThan(0, $row['lms_engagement']);
        }

        $monitoring = app(MonitoringEvaluationService::class);

        foreach ([$abadir, $aboker] as $school) {
            $evaluation = $monitoring->evaluate($school);
            $this->assertTrue($evaluation['matched']);
            $this->assertTrue($evaluation['has_data']);
            $this->assertGreaterThan(0, $evaluation['stats']['configured']);
            $this->assertGreaterThan(0, $evaluation['stats']['with_data']);
        }

        $overview = $monitoring->platformOverview();
        $overviewCodes = collect($overview['rows'])->map(fn (array $row): string => $row['school']->code)->all();
        $this->assertContains('ABADIR', $overviewCodes);
        $this->assertContains('ABOKER', $overviewCodes);

        $counts = [
            'users' => User::withoutGlobalScopes()->count(),
            'exams' => Exam::withoutGlobalScopes()->count(),
            'exam_marks' => ExamMark::withoutGlobalScopes()->count(),
            'attendance_sessions' => AttendanceSession::withoutGlobalScopes()->count(),
            'attendance_records' => AttendanceRecord::withoutGlobalScopes()->count(),
            'course_enrollments' => CourseEnrollment::withoutGlobalScopes()->count(),
            'promotion_records' => PromotionRecord::withoutGlobalScopes()->count(),
        ];

        $this->seed(AbadirSecondarySchoolSeeder::class);
        $this->seed(AbokerSecondarySchoolSeeder::class);

        $this->assertSame($counts, [
            'users' => User::withoutGlobalScopes()->count(),
            'exams' => Exam::withoutGlobalScopes()->count(),
            'exam_marks' => ExamMark::withoutGlobalScopes()->count(),
            'attendance_sessions' => AttendanceSession::withoutGlobalScopes()->count(),
            'attendance_records' => AttendanceRecord::withoutGlobalScopes()->count(),
            'course_enrollments' => CourseEnrollment::withoutGlobalScopes()->count(),
            'promotion_records' => PromotionRecord::withoutGlobalScopes()->count(),
        ]);
    }
}
