<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\IndicatorDefinition;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PromotionRecord;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\MonitoringEvaluationService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MonitoringEvaluationTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildMonitoringFixture(School $school, string $name = 'Alpha Monitoring Academy'): array
    {
        $school->update(['name' => $name, 'status' => 'active']);

        $structure = $this->academicSetup($school);
        $year = $structure['year']->fresh();
        $year->update([
            'name' => '2025/2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
            'is_current' => true,
            'status' => 'active',
        ]);

        $term = $structure['term']->fresh();
        $term->update([
            'name' => 'Term 1',
            'sequence' => 1,
            'start_date' => '2025-09-01',
            'end_date' => '2025-12-15',
            'is_current' => true,
        ]);

        $grade = $structure['grade'];
        $section = $structure['section'];
        $subject = $structure['subject'];

        $s1 = $this->enrolledStudent($school, $year, $grade, $section, ['student_number' => 'MON-'.$school->id.'-001']);
        $s2 = $this->enrolledStudent($school, $year, $grade, $section, ['student_number' => 'MON-'.$school->id.'-002']);
        $s3 = Student::factory()->forSchool($school)->create(['student_number' => 'MON-'.$school->id.'-003']);
        $s4 = Student::factory()->forSchool($school)->create(['student_number' => 'MON-'.$school->id.'-004']);

        StudentEnrollment::withoutGlobalScopes()
            ->where('student_id', $s2->id)
            ->update(['status' => 'completed', 'left_on' => '2025-11-30']);

        StudentEnrollment::factory()->create([
            'student_id' => $s3->id,
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'status' => 'transferred',
            'enrolled_on' => '2025-10-01',
            'left_on' => '2025-11-01',
        ]);

        StudentEnrollment::factory()->create([
            'student_id' => $s4->id,
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'status' => 'withdrawn',
            'enrolled_on' => '2026-01-10',
            'left_on' => '2026-02-01',
        ]);

        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'date' => '2025-10-10',
        ]);

        AttendanceRecord::factory()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $s1->id,
            'status' => 'present',
        ]);

        AttendanceRecord::factory()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $s2->id,
            'status' => 'absent',
        ]);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'max_marks' => 100,
            'pass_marks' => 50,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $s1->id,
            'marks_obtained' => 80,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $s2->id,
            'marks_obtained' => 40,
        ]);

        foreach ([[$s1, 'promote'], [$s2, 'graduate'], [$s3, 'repeat']] as [$student, $decision]) {
            PromotionRecord::query()->create([
                'school_id' => $school->id,
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'from_grade_level_id' => $grade->id,
                'decision' => $decision,
            ]);
        }

        $course = Course::factory()->published()->create([
            'school_id' => $school->id,
            'subject_id' => $subject->id,
            'title' => 'Algebra Foundations',
            'code' => 'ALG-'.$school->id,
        ]);

        CourseEnrollment::factory()->create([
            'course_id' => $course->id,
            'school_id' => $school->id,
            'student_id' => $s1->id,
            'status' => 'completed',
            'enrolled_at' => '2025-10-05 09:00:00',
            'completed_at' => '2025-11-01 09:00:00',
        ]);

        CourseEnrollment::factory()->create([
            'course_id' => $course->id,
            'school_id' => $school->id,
            'student_id' => $s2->id,
            'status' => 'active',
            'enrolled_at' => '2025-10-06 09:00:00',
            'completed_at' => null,
        ]);

        $lesson = Lesson::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Variables',
        ]);

        LessonProgress::query()->create([
            'school_id' => $school->id,
            'lesson_id' => $lesson->id,
            'student_id' => $s1->id,
            'is_completed' => true,
            'completed_at' => '2025-10-20 10:00:00',
        ]);

        LessonProgress::query()->create([
            'school_id' => $school->id,
            'lesson_id' => $lesson->id,
            'student_id' => $s2->id,
            'is_completed' => false,
            'completed_at' => null,
        ]);

        $quiz = Quiz::query()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Algebra check',
            'pass_mark_percent' => 50,
            'attempts_allowed' => 2,
            'is_published' => true,
        ]);

        QuizAttempt::query()->create([
            'school_id' => $school->id,
            'quiz_id' => $quiz->id,
            'student_id' => $s1->id,
            'status' => 'submitted',
            'score' => 80,
            'max_score' => 100,
            'submitted_at' => '2025-10-22 10:00:00',
        ]);

        $assignment = Assignment::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Homework one',
            'max_marks' => 20,
        ]);

        AssignmentSubmission::query()->create([
            'school_id' => $school->id,
            'assignment_id' => $assignment->id,
            'student_id' => $s1->id,
            'status' => 'submitted',
            'submitted_at' => '2025-10-23 09:00:00',
        ]);

        $teacher = Teacher::factory()->forSchool($school)->create(['status' => 'active']);

        TeacherAssignment::query()->create([
            'school_id' => $school->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'academic_year_id' => $year->id,
        ]);

        return [
            'school' => $school->fresh(),
            'year' => $year->fresh(),
            'term' => $term->fresh(),
            'grade' => $grade,
            'section' => $section,
            'subject' => $subject,
            'students' => [$s1, $s2, $s3, $s4],
            'teacher' => $teacher,
        ];
    }

    /**
     * @param  array<string, mixed>  $evaluation
     * @return array<string, array<string, mixed>>
     */
    protected function indicatorsByMetric(array $evaluation): array
    {
        return collect($evaluation['indicators'])->keyBy('metric_key')->all();
    }

    public function test_monitoring_evaluation_computes_all_indicators_honestly_with_filters(): void
    {
        $school = School::factory()->create();
        $fixture = $this->buildMonitoringFixture($school);
        $service = app(MonitoringEvaluationService::class);

        $evaluation = $service->evaluate($school, [
            'academic_year_id' => $fixture['year']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['section']->id,
        ]);

        $this->assertTrue($evaluation['matched']);
        $this->assertTrue($evaluation['has_data']);
        $this->assertCount(count(IndicatorDefinition::METRICS), $evaluation['indicators']);
        $this->assertSame([
            'configured' => 18,
            'with_data' => 18,
            'meets' => 1,
            'below' => 9,
            'no_data' => 0,
        ], $evaluation['stats']);

        $byMetric = $this->indicatorsByMetric($evaluation);

        $this->assertEquals(1, $byMetric['student_enrollment']['value']);
        $this->assertSame('1', $byMetric['student_enrollment']['display_value']);
        $this->assertSame('no_threshold', $byMetric['student_enrollment']['threshold_status']);
        $this->assertEquals(4, $byMetric['registration_trends']['value']);
        $this->assertStringContainsString('out of 4 enrollment record(s) in scope', $byMetric['registration_trends']['detail']);
        $this->assertSame(50.0, $byMetric['attendance_rate']['value']);
        $this->assertSame('below', $byMetric['attendance_rate']['threshold_status']);
        $this->assertSame(1.0, $byMetric['attendance_rate']['numerator']);
        $this->assertSame(2.0, $byMetric['attendance_rate']['denominator']);
        $this->assertSame(50.0, $byMetric['absence_rate']['value']);
        $this->assertSame('above', $byMetric['absence_rate']['threshold_status']);
        $this->assertSame(60.0, $byMetric['exam_average']['value']);
        $this->assertSame('meets', $byMetric['exam_average']['threshold_status']);
        $this->assertEquals(2, $byMetric['exam_marks']['value']);
        $this->assertSame(50.0, $byMetric['exam_pass_rate']['value']);
        $this->assertSame(50.0, $byMetric['failure_rate']['value']);
        $this->assertSame('above', $byMetric['failure_rate']['threshold_status']);
        $this->assertSame(50.0, $byMetric['retention_rate']['value']);
        $this->assertSame(66.7, $byMetric['promotion_rate']['value']);
        $this->assertSame(33.3, $byMetric['graduation_rate']['value']);
        $this->assertSame(50.0, $byMetric['dropout_rate']['value']);
        $this->assertStringContainsString('no separate dropout reason is captured', $byMetric['dropout_rate']['detail']);
        $this->assertEquals(2, $byMetric['lms_enrollments']['value']);
        $this->assertEquals(5, $byMetric['lms_engagement']['value']);
        $this->assertEquals(1, $byMetric['lessons_completed']['value']);
        $this->assertSame(50.0, $byMetric['course_completion_rate']['value']);
        $this->assertSame(1.0, $byMetric['teacher_workload']['value']);
        $this->assertSame('1.00', $byMetric['teacher_workload']['display_value']);

        $expectedPerformance = round((50 + 60 + 50 + 66.7 + 50 + 50) / 6, 1);
        $this->assertSame($expectedPerformance, $byMetric['school_performance']['value']);
        $this->assertSame('partial', $byMetric['attendance_rate']['data_quality']);
        $this->assertSame('estimated', $byMetric['school_performance']['data_quality']);
        $this->assertStringContainsString('school-defined monitoring targets', $evaluation['threshold_note']);

        $trend = $evaluation['registration_trend'];
        $this->assertSame(4, array_sum($trend['values']));
        $trendMap = array_combine($trend['labels'], $trend['values']);
        $this->assertSame(2, $trendMap['Sep 2025'] ?? null);
        $this->assertSame(1, $trendMap['Oct 2025'] ?? null);
        $this->assertSame(0, $trendMap['Nov 2025'] ?? null);
        $this->assertSame(1, $trendMap['Jan 2026'] ?? null);

        // Selecting a term excludes academic-year progression outcomes and narrows registration dates.
        $termEvaluation = $service->evaluate($school, [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['section']->id,
        ]);
        $termMetrics = $this->indicatorsByMetric($termEvaluation);

        $this->assertEquals(3, $termMetrics['registration_trends']['value']);
        $this->assertFalse($termMetrics['promotion_rate']['available']);
        $this->assertNull($termMetrics['promotion_rate']['value']);
        $this->assertSame('no_data', $termMetrics['promotion_rate']['threshold_status']);
        $this->assertStringContainsString('Academic-year outcome', $termMetrics['promotion_rate']['unavailable_reason']);
        $this->assertFalse($termMetrics['graduation_rate']['available']);
        $this->assertStringContainsString('Academic-year outcome', $termMetrics['graduation_rate']['unavailable_reason']);
        $this->assertSame(50.0, $termMetrics['retention_rate']['value']);
        $this->assertSame(round((50 + 60 + 50 + 50 + 50) / 5, 1), $termMetrics['school_performance']['value']);
        $this->assertSame(16, $termEvaluation['stats']['with_data']);
        $this->assertSame(2, $termEvaluation['stats']['no_data']);
        $this->assertSame(8, $termEvaluation['stats']['below']);

        // Subject filtering is documented as not narrowing enrollment records.
        $subjectEvaluation = $service->evaluate($school, [
            'academic_year_id' => $fixture['year']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['section']->id,
            'subject_id' => $fixture['subject']->id,
        ]);
        $subjectMetrics = $this->indicatorsByMetric($subjectEvaluation);
        $this->assertStringContainsString('subject filter does not narrow this indicator', $subjectMetrics['student_enrollment']['detail']);
        $this->assertEquals(1, $subjectMetrics['student_enrollment']['value']);
    }

    public function test_monitoring_evaluation_handles_no_data_and_unmatched_periods(): void
    {
        $service = app(MonitoringEvaluationService::class);
        $emptySchool = School::factory()->create();
        $structure = $this->academicSetup($emptySchool);

        $emptyEvaluation = $service->evaluate($emptySchool, [
            'academic_year_id' => $structure['year']->id,
        ], true);
        $emptyMetrics = $this->indicatorsByMetric($emptyEvaluation);

        $this->assertTrue($emptyEvaluation['matched']);
        $this->assertFalse($emptyEvaluation['has_data']);
        $this->assertTrue($emptyMetrics['student_enrollment']['available']);
        $this->assertEquals(0, $emptyMetrics['student_enrollment']['value']);
        $this->assertFalse($emptyMetrics['attendance_rate']['available']);
        $this->assertNull($emptyMetrics['attendance_rate']['value']);
        $this->assertSame('no_data', $emptyMetrics['attendance_rate']['threshold_status']);
        $this->assertStringContainsString('No recorded attendance registers', $emptyMetrics['attendance_rate']['unavailable_reason']);
        $this->assertFalse($emptyMetrics['retention_rate']['available']);
        $this->assertFalse($emptyMetrics['promotion_rate']['available']);
        $this->assertFalse($emptyMetrics['teacher_workload']['available']);
        $this->assertFalse($emptyMetrics['school_performance']['available']);
        $this->assertStringContainsString('No active teachers with matching teaching assignments', $emptyMetrics['teacher_workload']['unavailable_reason']);
        $this->assertSame(6, $emptyEvaluation['stats']['with_data']);
        $this->assertSame(12, $emptyEvaluation['stats']['no_data']);

        $unmatched = $service->evaluate($emptySchool, ['academic_year_name' => '1900/1901']);
        $this->assertFalse($unmatched['matched']);
        $this->assertSame(0, $unmatched['stats']['with_data']);
        $this->assertSame(18, $unmatched['stats']['no_data']);
        $this->assertSame([], $unmatched['registration_trend']['labels']);
        foreach ($unmatched['indicators'] as $indicator) {
            $this->assertFalse($indicator['available']);
            $this->assertSame('no_data', $indicator['threshold_status']);
            $this->assertStringContainsString('No academic year or term matches', (string) $indicator['unavailable_reason']);
        }
    }

    public function test_definition_overrides_and_custom_definitions_control_monitoring_results(): void
    {
        $school = School::factory()->create();
        $fixture = $this->buildMonitoringFixture($school);

        IndicatorDefinition::factory()->forSchool($school)->create([
            'code' => 'attendance_rate',
            'name' => 'School attendance target',
            'category' => 'attendance',
            'metric_key' => 'attendance_rate',
            'unit' => 'percent',
            'data_quality' => 'verified',
            'performance_threshold' => 40,
            'threshold_direction' => 'at_least',
            'is_active' => true,
        ]);

        IndicatorDefinition::factory()->forSchool($school)->create([
            'code' => 'custom_dropout_watch',
            'name' => 'Dropout watch',
            'category' => 'progression',
            'metric_key' => 'dropout_rate',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'performance_threshold' => 10,
            'threshold_direction' => 'at_most',
            'is_active' => true,
            'sort_order' => 125,
        ]);

        IndicatorDefinition::factory()->forSchool($school)->create([
            'code' => 'hidden_absence_watch',
            'name' => 'Hidden absence watch',
            'category' => 'attendance',
            'metric_key' => 'absence_rate',
            'unit' => 'percent',
            'data_quality' => 'partial',
            'performance_threshold' => 10,
            'threshold_direction' => 'at_most',
            'is_active' => false,
            'sort_order' => 45,
        ]);

        $evaluation = app(MonitoringEvaluationService::class)->evaluate($school, [
            'academic_year_id' => $fixture['year']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['section']->id,
        ]);
        $byMetric = $this->indicatorsByMetric($evaluation);

        $this->assertCount(19, $evaluation['indicators']);
        $this->assertSame('School attendance target', $byMetric['attendance_rate']['name']);
        $this->assertSame('verified', $byMetric['attendance_rate']['data_quality']);
        $this->assertSame('meets', $byMetric['attendance_rate']['threshold_status']);
        $this->assertSame('At least 40.0%', $byMetric['attendance_rate']['threshold_label']);
        $this->assertSame('custom_dropout_watch', $byMetric['dropout_rate']['code']);
        $this->assertSame('Dropout watch', $byMetric['dropout_rate']['name']);
        $this->assertSame('above', $byMetric['dropout_rate']['threshold_status']);
        $this->assertSame('Above threshold', $byMetric['dropout_rate']['threshold_status_label']);
        $this->assertFalse(collect($evaluation['indicators'])->contains('name', 'Hidden absence watch'));

        $admin = $this->userWithRole($school, 'school_admin');
        $this->actingAs($admin)
            ->get(route('indicators.definitions.index'))
            ->assertOk()
            ->assertSee('School attendance target')
            ->assertSee('Custom override')
            ->assertSee('Dropout watch')
            ->assertSee('Hidden absence watch')
            ->assertSee('Inactive');
    }

    public function test_indicator_definitions_crud_permissions_scoping_and_restore_defaults(): void
    {
        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $principal = $this->userWithRole($school, 'principal');
        $viewer = $this->userWithRole($school, 'vice_principal');
        $teacher = $this->userWithRole($school, 'teacher');
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->actingAs($viewer)->get(route('indicators.definitions.index'))
            ->assertOk()
            ->assertSee('Indicator definitions')
            ->assertSee('Built-in default')
            ->assertSee('Student attendance')
            ->assertDontSee('New definition');

        $payload = [
            'code' => 'custom_attendance_watch',
            'name' => 'Custom attendance watch',
            'category' => 'attendance',
            'metric_key' => 'attendance_rate',
            'definition' => 'School-level attendance watch definition.',
            'numerator_label' => 'Present or late records',
            'denominator_label' => 'Recorded attendance records',
            'calculation_method' => 'Display-only custom method text; computed using attendance_rate.',
            'data_source' => 'Attendance registers',
            'reporting_period' => 'Academic term',
            'responsible_unit' => 'Dean of students',
            'performance_threshold' => 40,
            'threshold_direction' => 'at_least',
            'unit' => 'percent',
            'data_quality' => 'verified',
            'is_active' => '1',
            'sort_order' => 5,
        ];

        $this->actingAs($viewer)->post(route('indicators.definitions.store'), $payload)->assertForbidden();
        $this->actingAs($teacher)->get(route('indicators.definitions.index'))->assertForbidden();
        $this->assertSame(0, IndicatorDefinition::withoutGlobalScopes()->count());

        $this->actingAs($principal)
            ->post(route('indicators.definitions.store'), [
                'code' => '',
                'name' => '',
                'category' => 'bogus',
                'metric_key' => 'arbitrary_formula',
                'unit' => 'bogus',
                'data_quality' => 'unknown',
            ])
            ->assertSessionHasErrors(['code', 'name', 'category', 'metric_key', 'unit', 'data_quality']);

        $this->actingAs($principal)
            ->post(route('indicators.definitions.store'), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $definition = IndicatorDefinition::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('code', 'custom_attendance_watch')
            ->firstOrFail();

        $this->assertSame('Custom attendance watch', $definition->name);
        $this->assertSame('attendance_rate', $definition->metric_key);
        $this->assertSame('verified', $definition->data_quality);
        $this->assertSame('40.00', (string) $definition->performance_threshold);
        $this->assertSame('Dean of students', $definition->responsible_unit);
        $this->assertTrue($definition->is_active);
        $this->assertTrue(AuditLog::query()->where('action', 'indicator_definition.created')->exists());

        $this->actingAs($principal)->post(route('indicators.definitions.store'), $payload)->assertSessionHasErrors('code');

        $this->actingAs($otherAdmin)->post(route('indicators.definitions.store'), $payload)->assertRedirect()->assertSessionHas('success');
        $otherDefinition = IndicatorDefinition::withoutGlobalScopes()
            ->where('school_id', $otherSchool->id)
            ->where('code', 'custom_attendance_watch')
            ->firstOrFail();

        // Built-in code can be overridden for a school.
        $this->actingAs($principal)
            ->post(route('indicators.definitions.store'), array_merge($payload, [
                'code' => 'attendance_rate',
                'name' => 'Local attendance target',
                'metric_key' => 'attendance_rate',
                'performance_threshold' => 45,
                'sort_order' => 30,
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $override = IndicatorDefinition::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('code', 'attendance_rate')
            ->firstOrFail();

        $updatePayload = array_merge($payload, [
            'name' => 'Updated attendance watch',
            'performance_threshold' => 45,
            'is_active' => '1',
        ]);

        $this->actingAs($principal)
            ->put(route('indicators.definitions.update', $definition), $updatePayload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $definition->refresh();
        $this->assertSame('Updated attendance watch', $definition->name);
        $this->assertSame('45.00', (string) $definition->performance_threshold);
        $this->assertTrue(AuditLog::query()->where('action', 'indicator_definition.updated')->exists());

        $this->actingAs($principal)
            ->put(route('indicators.definitions.update', $definition), array_merge($updatePayload, ['metric_key' => 'arbitrary_formula']))
            ->assertSessionHasErrors('metric_key');

        // Inactive state persists when unchecked (hidden 0 + unchecked checkbox).
        $this->actingAs($principal)
            ->put(route('indicators.definitions.update', $definition), array_merge($updatePayload, ['is_active' => '0']))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertFalse($definition->fresh()->is_active);

        $this->actingAs($principal)
            ->put(route('indicators.definitions.update', $otherDefinition), $updatePayload)
            ->assertNotFound();
        $this->assertSame('Custom attendance watch', $otherDefinition->fresh()->name);

        $this->actingAs($principal)
            ->delete(route('indicators.definitions.destroy', $otherDefinition))
            ->assertNotFound();
        $this->assertNotNull($otherDefinition->fresh());

        $this->actingAs($principal)
            ->delete(route('indicators.definitions.destroy', $definition))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull(IndicatorDefinition::withoutGlobalScopes()->find($definition->id));
        $this->assertTrue(AuditLog::query()->where('action', 'indicator_definition.deleted')->exists());

        // Index shows stored override and offers restore.
        $this->actingAs($principal)
            ->get(route('indicators.definitions.index'))
            ->assertOk()
            ->assertSee('Local attendance target')
            ->assertSee('Custom override')
            ->assertSee('Restore default definitions');

        $this->actingAs($principal)
            ->post(route('indicators.definitions.restore'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, IndicatorDefinition::withoutGlobalScopes()->where('school_id', $school->id)->count());
        $this->assertSame(1, IndicatorDefinition::withoutGlobalScopes()->where('school_id', $otherSchool->id)->count());
        $this->assertNull(IndicatorDefinition::withoutGlobalScopes()->find($override->id));
        $this->assertTrue(AuditLog::query()->where('action', 'indicator_definition.restored')->exists());
        $this->assertSame(18, IndicatorDefinition::effectiveForSchool($school->id)->count());
    }

    public function test_monitoring_pages_permissions_charts_and_platform_overview(): void
    {
        $alpha = School::factory()->create();
        $beta = School::factory()->create();
        $alphaFixture = $this->buildMonitoringFixture($alpha, 'Alpha Monitoring Academy');
        $this->buildMonitoringFixture($beta, 'Beta Monitoring Academy');

        $alphaAdmin = $this->userWithRole($alpha, 'school_admin');
        $viewer = $this->userWithRole($alpha, 'vice_principal');
        $teacher = $this->userWithRole($alpha, 'teacher');
        $platformAdmin = $this->platformAdmin();

        $dashboard = $this->actingAs($alphaAdmin)->get(route('analytics.monitoring'))->assertOk();
        $dashboard->assertSee('Educational monitoring &amp; evaluation', false)
            ->assertSee('Alpha Monitoring Academy')
            ->assertSee('Configured indicators')
            ->assertSee('Student attendance')
            ->assertSee('Dropout indicators')
            ->assertSee('Numerator:')
            ->assertSee('Denominator:')
            ->assertSee('Calculation method:')
            ->assertSee('Data source:')
            ->assertSee('Reporting period:')
            ->assertSee('Responsible unit:')
            ->assertSee('Partial quality')
            ->assertSee('id="monitoringRegistrationChart"', false)
            ->assertSee('id="monitoringThresholdChart"', false)
            ->assertSee('aria-describedby="monitoringRegistrationData"', false)
            ->assertSee('aria-describedby="monitoringThresholdData"', false)
            ->assertSee('role="img"', false)
            ->assertSee('id="monitoringRegistrationData"', false)
            ->assertSee('id="monitoringThresholdData"', false)
            ->assertSee('View chart data')
            ->assertSee(route('indicators.definitions.index'), false)
            ->assertSee(route('analytics.monitoring'), false);

        $dashboardHtml = (string) $dashboard->getContent();
        $this->assertSame(1, substr_count($dashboardHtml, 'vendor/chartjs/chart.umd.min.js'));
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/i', $dashboardHtml);
        $this->assertDoesNotMatchRegularExpression('/\son(?:click|submit|change|input|load|error|keyup|keydown)="/i', $dashboardHtml);

        $this->actingAs($alphaAdmin)
            ->get(route('analytics.monitoring', ['academic_term_id' => $alphaFixture['term']->id]))
            ->assertOk()
            ->assertSee('Academic-year outcome')
            ->assertSee('No data');

        $this->actingAs($viewer)->get(route('analytics.monitoring'))->assertOk();
        $this->actingAs($teacher)->get(route('analytics.monitoring'))->assertForbidden();
        $this->actingAs($alphaAdmin)->get(route('analytics.index'))->assertOk()->assertSee(route('analytics.monitoring'), false);
        $this->actingAs($alphaAdmin)->get(route('indicators.index'))->assertOk()->assertSee(route('indicators.definitions.index'), false);

        // Platform overview across both schools using shared period names.
        $platform = $this->actingAs($platformAdmin)->get(route('platform.reports.monitoring', [
            'academic_year_name' => '2025/2026',
        ]))->assertOk();

        $platform->assertSee('Multi-school monitoring &amp; evaluation', false)
            ->assertSee('Alpha Monitoring Academy')
            ->assertSee('Beta Monitoring Academy')
            ->assertSee('Cross-school indicator summary')
            ->assertSee('id="platformMonitoringChart"', false)
            ->assertSee('aria-describedby="platformMonitoringData"', false)
            ->assertSee('id="platformMonitoringData"', false)
            ->assertSee(route('platform.reports.monitoring'), false);

        $platformHtml = (string) $platform->getContent();
        $this->assertSame(1, substr_count($platformHtml, 'vendor/chartjs/chart.umd.min.js'));
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/i', $platformHtml);

        // Selecting one school adds its full indicator evaluation and charts.
        $single = $this->actingAs($platformAdmin)->get(route('platform.reports.monitoring', [
            'school_id' => $alpha->id,
            'academic_year_name' => '2025/2026',
        ]))->assertOk();
        $single->assertSee('Indicator evaluation: Alpha Monitoring Academy')
            ->assertSee('id="monitoringThresholdChart"', false)
            ->assertDontSee('Indicator evaluation: Beta Monitoring Academy');
        $singleHtml = (string) $single->getContent();
        $this->assertSame(1, substr_count($singleHtml, 'vendor/chartjs/chart.umd.min.js'));

        // Unmatched shared period names produce no data instead of merging another period.
        $this->actingAs($platformAdmin)->get(route('platform.reports.monitoring', [
            'academic_year_name' => '1900/1901',
        ]))->assertOk()
            ->assertSee('No recorded school data matches the selected shared period names')
            ->assertDontSee('id="platformMonitoringChart"', false);

        $this->actingAs($alphaAdmin)->get(route('platform.reports.monitoring'))->assertForbidden();
        $this->actingAs($platformAdmin)->get(route('platform.reports.index'))->assertOk()->assertSee(route('platform.reports.monitoring'), false);
    }
}
