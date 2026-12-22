<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QueryEfficiencyTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $callback();
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
        }

        return count($queries);
    }

    /**
     * @return array{school: School, admin: mixed, structure: array<string, mixed>, session: AttendanceSession, exam: Exam}
     */
    private function academicPerformanceSetup(): array
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $structure['year']->start_date->copy()->addMonth()->toDateString(),
        ]);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);

        return compact('school', 'admin', 'structure', 'session', 'exam');
    }

    /**
     * @param  array{school: School, structure: array<string, mixed>}  $context
     */
    private function studentWithPerformance(array $context, string $number, int $mark): Student
    {
        $student = $this->enrolledStudent(
            $context['school'],
            $context['structure']['year'],
            $context['structure']['grade'],
            $context['structure']['section'],
            ['student_number' => $number],
        );

        AttendanceRecord::factory()->create([
            'attendance_session_id' => $context['session']->id,
            'school_id' => $context['school']->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        ExamMark::factory()->create([
            'exam_id' => $context['exam']->id,
            'school_id' => $context['school']->id,
            'student_id' => $student->id,
            'marks_obtained' => $mark,
            'is_absent' => false,
        ]);

        return $student;
    }

    public function test_analytics_risk_queries_stay_constant_as_enrolments_grow(): void
    {
        $context = $this->academicPerformanceSetup();

        $this->studentWithPerformance($context, 'PERF-001', 80);
        $this->studentWithPerformance($context, 'PERF-002', 75);

        // Warm authenticated user/role resolution before measuring steady-state page queries.
        $this->actingAs($context['admin'])->get(route('analytics.index', ['refresh' => 1]))->assertOk();

        $first = null;
        $firstQueries = $this->countQueries(function () use (&$first, $context) {
            $first = $this->actingAs($context['admin'])->get(route('analytics.index', ['refresh' => 1]))->assertOk();
        });

        $first->assertViewHas('risk', fn ($rows) => $rows->count() === 0);

        for ($index = 3; $index <= 12; $index++) {
            $this->studentWithPerformance($context, sprintf('PERF-%03d', $index), 40);
        }

        $second = null;
        $secondQueries = $this->countQueries(function () use (&$second, $context) {
            $second = $this->actingAs($context['admin'])->get(route('analytics.index', ['refresh' => 1]))->assertOk();
        });

        $second->assertViewHas('risk', fn ($rows) => $rows->count() === 10);
        $this->assertSame($firstQueries, $secondQueries);
    }

    public function test_promotion_review_queries_stay_constant_as_students_are_added(): void
    {
        $context = $this->academicPerformanceSetup();
        $this->studentWithPerformance($context, 'PERF-101', 80);

        // Warm authenticated user/role resolution before measuring steady-state page queries.
        $this->actingAs($context['admin'])->get(route('promotion.index'))->assertOk();

        $first = null;
        $firstQueries = $this->countQueries(function () use (&$first, $context) {
            $first = $this->actingAs($context['admin'])->get(route('promotion.index'))->assertOk();
        });

        $first->assertViewHas('rows', fn ($rows) => $rows->count() === 1);

        for ($index = 2; $index <= 9; $index++) {
            $this->studentWithPerformance($context, sprintf('PERF-%03d', 100 + $index), 70);
        }

        $second = null;
        $secondQueries = $this->countQueries(function () use (&$second, $context) {
            $second = $this->actingAs($context['admin'])->get(route('promotion.index'))->assertOk();
        });

        $second->assertViewHas('rows', fn ($rows) => $rows->count() === 9);
        $this->assertSame($firstQueries, $secondQueries);
    }

    public function test_student_register_queries_stay_constant_with_guardians_on_every_row(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $addStudent = function (int $index) use ($school, $structure): void {
            $student = $this->enrolledStudent(
                $school,
                $structure['year'],
                $structure['grade'],
                $structure['section'],
                ['student_number' => sprintf('REG-%03d', $index)],
            );

            $guardian = Guardian::factory()->create(['full_name' => 'Guardian '.$index]);

            $student->guardians()->attach($guardian->id, [
                'relationship' => 'parent',
                'is_primary' => true,
                'is_emergency' => false,
            ]);
        };

        $addStudent(1);
        $addStudent(2);

        // Warm authenticated user/role resolution before measuring steady-state page queries.
        $this->actingAs($admin)->get(route('students.index'))->assertOk();

        $firstQueries = $this->countQueries(function () use ($admin) {
            $this->actingAs($admin)->get(route('students.index'))->assertOk()->assertSee('Guardian 1');
        });

        for ($index = 3; $index <= 12; $index++) {
            $addStudent($index);
        }

        $second = null;
        $secondQueries = $this->countQueries(function () use (&$second, $admin) {
            $second = $this->actingAs($admin)->get(route('students.index'))->assertOk();
        });

        $second->assertSee('Guardian 12')
            ->assertViewHas('students', fn ($students) => $students->total() === 12);
        $this->assertSame($firstQueries, $secondQueries);
    }

    public function test_student_export_streams_without_per_row_guardian_queries(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $addStudent = function (int $index) use ($school, $structure): void {
            $student = $this->enrolledStudent(
                $school,
                $structure['year'],
                $structure['grade'],
                $structure['section'],
                ['student_number' => sprintf('EXP-%03d', $index)],
            );

            $guardian = Guardian::factory()->create(['full_name' => 'Export Guardian '.$index]);

            $student->guardians()->attach($guardian->id, [
                'relationship' => 'parent',
                'is_primary' => true,
                'is_emergency' => false,
            ]);
        };

        $addStudent(1);
        $addStudent(2);

        $firstResponse = $this->actingAs($admin)->get(route('reports.export', 'students'))->assertOk();
        $firstCsv = '';
        $firstQueries = $this->countQueries(function () use ($firstResponse, &$firstCsv) {
            $firstCsv = $firstResponse->streamedContent();
        });

        $this->assertStringContainsString('Export Guardian 1', $firstCsv);

        for ($index = 3; $index <= 12; $index++) {
            $addStudent($index);
        }

        $secondResponse = $this->actingAs($admin)->get(route('reports.export', 'students'))->assertOk();
        $secondCsv = '';
        $secondQueries = $this->countQueries(function () use ($secondResponse, &$secondCsv) {
            $secondCsv = $secondResponse->streamedContent();
        });

        $this->assertStringContainsString('Export Guardian 12', $secondCsv);
        $this->assertSame(13, count(array_filter(preg_split('/\r\n|\r|\n/', trim($secondCsv)))));
        $this->assertSame($firstQueries, $secondQueries);
    }
}
