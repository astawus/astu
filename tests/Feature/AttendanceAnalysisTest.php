<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\School;
use App\Models\Student;
use App\Models\Subject;
use App\Services\AttendanceAnalysisService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceAnalysisTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array{school: School, year: AcademicYear, grade: mixed, section: mixed, subject: Subject, term: AcademicTerm, student: Student, classmate: Student}
     */
    protected function buildAttendanceFixture(?School $school = null): array
    {
        $school ??= School::factory()->create(['name' => 'Attendance Academy']);
        $structure = $this->academicSetup($school);

        $english = Subject::factory()->forGrade($structure['grade'])->create([
            'name' => 'English',
            'code' => 'ENG-ATT',
        ]);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Selam',
            'last_name' => 'Abebe',
            'student_number' => 'ATT-001',
        ]);

        $classmate = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Dawit',
            'last_name' => 'Bekele',
            'student_number' => 'ATT-002',
        ]);

        // Dates are fixed so the reports use an explicit custom range independent of "today".
        $this->seedSession($school, $structure['year'], $structure['term'], $structure['grade'], $structure['section'], $structure['subject'], '2026-03-09', [
            $student->id => 'present',
            $classmate->id => 'absent',
        ]);
        $this->seedSession($school, $structure['year'], $structure['term'], $structure['grade'], $structure['section'], $structure['subject'], '2026-03-10', [
            $student->id => 'absent',
            $classmate->id => 'absent',
        ]);
        $this->seedSession($school, $structure['year'], $structure['term'], $structure['grade'], $structure['section'], $english, '2026-03-12', [
            $student->id => 'present',
            $classmate->id => 'excused',
        ]);
        $this->seedSession($school, $structure['year'], $structure['term'], $structure['grade'], $structure['section'], $english, '2026-03-11', [
            $student->id => 'absent',
            $classmate->id => 'absent',
        ]);
        $this->seedSession($school, $structure['year'], $structure['term'], $structure['grade'], $structure['section'], $structure['subject'], '2026-03-13', [
            $student->id => 'late',
            $classmate->id => 'absent',
        ]);

        return [
            'school' => $school,
            ...$structure,
            'english' => $english,
            'student' => $student,
            'classmate' => $classmate,
        ];
    }

    /**
     * @param  array<int, string>  $statuses  student id => attendance status
     */
    protected function seedSession(
        School $school,
        AcademicYear $year,
        AcademicTerm $term,
        mixed $grade,
        mixed $section,
        Subject $subject,
        string $date,
        array $statuses,
    ): AttendanceSession {
        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'date' => $date,
        ]);

        foreach ($statuses as $studentId => $status) {
            AttendanceRecord::factory()->create([
                'attendance_session_id' => $session->id,
                'school_id' => $school->id,
                'student_id' => $studentId,
                'status' => $status,
            ]);
        }

        return $session;
    }

    public function test_attendance_report_presents_summary_breakdowns_followups_and_accessible_charts(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildAttendanceFixture();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');

        $response = $this->actingAs($admin)->get(route('attendance.reports', [
            'from' => '2026-03-09',
            'to' => '2026-03-13',
        ]));

        $response->assertOk()
            ->assertSee('Attendance reports')
            ->assertSee('Students requiring follow-up')
            ->assertSee('Dawit')->assertSee('ATT-002')
            ->assertSee('Attendance rate below 75%')
            ->assertSee('Absence rate above 20%')
            ->assertSee('3 consecutive absence day(s) (threshold 3)')
            ->assertSee('Absenteeism by subject')
            ->assertSee('Mathematics')
            ->assertSee('English')
            ->assertSee('Absenteeism by section')
            ->assertSee('Absenteeism by grade')
            ->assertSee('Daily attendance rate')
            ->assertSee('Period trend')
            ->assertSee('Export CSV')
            ->assertSee('Export PDF')
            ->assertSee('id="attendanceChart"', false)
            ->assertSee('id="dailyBreakdown"', false)
            ->assertSee('id="attendanceTrendChart"', false)
            ->assertSee('id="trendBreakdown"', false)
            ->assertSee('role="img"', false)
            ->assertSee('aria-describedby="dailyBreakdown"', false)
            ->assertSee('Daily attendance rate chart', false)
            ->assertSee('Daily attendance rate breakdown')
            ->assertSee('Attendance rate trend breakdown');

        $response->assertViewHas('period', 'custom');
        $response->assertViewHas('from', '2026-03-09');
        $response->assertViewHas('to', '2026-03-13');

        $response->assertViewHas('summary', function (array $summary): bool {
            return $summary['present'] === 2
                && $summary['late'] === 1
                && $summary['absent'] === 6
                && $summary['excused'] === 1
                && $summary['total'] === 10
                && $summary['rate'] === 30.0
                && $summary['absence_rate'] === 60.0;
        });

        $response->assertViewHas('byStudent', function ($rows) use ($fixture): bool {
            $student = $rows->firstWhere('student.id', $fixture['student']->id);
            $classmate = $rows->firstWhere('student.id', $fixture['classmate']->id);

            return $rows->count() === 2
                && $student !== null
                && $student['present'] === 2
                && $student['late'] === 1
                && $student['absent'] === 2
                && $student['rate'] === 60.0
                && $student['absence_rate'] === 40.0
                && $student['consecutive_absences'] === 2
                && $student['requires_followup'] === true
                && $classmate !== null
                && $classmate['present'] === 0
                && $classmate['late'] === 0
                && $classmate['absent'] === 4
                && $classmate['excused'] === 1
                && $classmate['rate'] === 0.0
                && $classmate['absence_rate'] === 80.0
                && $classmate['consecutive_absences'] === 3
                && $classmate['requires_followup'] === true;
        });

        $response->assertViewHas('followups', fn ($rows) => $rows->count() === 2);

        $response->assertViewHas('bySubject', function ($rows): bool {
            $math = $rows->firstWhere('subject', 'Mathematics');
            $english = $rows->firstWhere('subject', 'English');

            return $rows->count() === 2
                && $math !== null
                && $math['total'] === 6
                && $math['present'] === 1
                && $math['late'] === 1
                && $math['absent'] === 4
                && $math['rate'] === 33.3
                && $math['absence_rate'] === 66.7
                && $english !== null
                && $english['total'] === 4
                && $english['present'] === 1
                && $english['late'] === 0
                && $english['absent'] === 2
                && $english['excused'] === 1
                && $english['rate'] === 25.0
                && $english['absence_rate'] === 50.0;
        });

        $response->assertViewHas('bySection', function ($rows) use ($fixture): bool {
            $row = $rows->first();

            return $rows->count() === 1
                && $row['section'] === $fixture['section']->name
                && $row['grade'] === $fixture['grade']->name
                && $row['total'] === 10
                && $row['absent'] === 6;
        });

        $response->assertViewHas('byGrade', function ($rows) use ($fixture): bool {
            $row = $rows->first();

            return $rows->count() === 1
                && $row['grade'] === $fixture['grade']->name
                && $row['total'] === 10
                && $row['present'] === 2
                && $row['late'] === 1
                && $row['absent'] === 6
                && $row['excused'] === 1;
        });

        // Filtering to one student keeps the same rate semantics with separate present/late counts.
        $filtered = $this->actingAs($admin)->get(route('attendance.reports', [
            'from' => '2026-03-09',
            'to' => '2026-03-13',
            'student_id' => $fixture['student']->id,
        ]));

        $filtered->assertOk()
            ->assertSee('ATT-001');

        $filtered->assertViewHas('byStudent', function ($rows) use ($fixture): bool {
            return $rows->count() === 1
                && $rows->first()['student']['id'] === $fixture['student']->id;
        });

        $filtered->assertViewHas('summary', fn (array $summary): bool => $summary['total'] === 5
            && $summary['present'] === 2
            && $summary['late'] === 1
            && $summary['absent'] === 2
            && $summary['rate'] === 60.0
            && $summary['absence_rate'] === 40.0);
    }

    public function test_report_period_modes_resolve_expected_ranges(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::parse('2026-03-18 10:00:00'));

        try {
            $school = School::factory()->create();
            $year = AcademicYear::factory()->create([
                'school_id' => $school->id,
                'name' => '2025/2026',
                'start_date' => '2025-09-01',
                'end_date' => '2026-06-30',
                'is_current' => true,
            ]);
            $term = AcademicTerm::factory()->forYear($year)->create([
                'name' => 'Term 2',
                'sequence' => 2,
                'start_date' => '2026-01-05',
                'end_date' => '2026-04-03',
                'is_current' => true,
            ]);

            $service = app(AttendanceAnalysisService::class);

            // Default is month-to-date anchored on today.
            $resolved = $service->resolvePeriod([], $school);
            $this->assertSame('monthly', $resolved['period']);
            $this->assertSame('2026-03-01', $resolved['from']);
            $this->assertSame('2026-03-18', $resolved['to']);
            $this->assertSame('2026-03-18', $resolved['anchor']);

            // A custom from/to range takes precedence when no explicit period is supplied.
            $resolved = $service->resolvePeriod(['from' => '2026-03-02', 'to' => '2026-03-06'], $school);
            $this->assertSame('custom', $resolved['period']);
            $this->assertSame('2026-03-02', $resolved['from']);
            $this->assertSame('2026-03-06', $resolved['to']);

            // Reversed custom ranges are swapped.
            $resolved = $service->resolvePeriod(['from' => '2026-03-08', 'to' => '2026-03-04'], $school);
            $this->assertSame('2026-03-04', $resolved['from']);
            $this->assertSame('2026-03-08', $resolved['to']);
            $this->assertStringContainsString('04 Mar 2026 to 08 Mar 2026', $resolved['period_label']);

            // Anchor date alone implies a daily report.
            $resolved = $service->resolvePeriod(['date' => '2026-03-11'], $school);
            $this->assertSame('daily', $resolved['period']);
            $this->assertSame('2026-03-11', $resolved['from']);
            $this->assertSame('2026-03-11', $resolved['to']);

            // Weekly reports run Monday to Sunday around the anchor.
            $resolved = $service->resolvePeriod(['period' => 'weekly', 'date' => '2026-03-18'], $school);
            $this->assertSame('weekly', $resolved['period']);
            $this->assertSame('2026-03-16', $resolved['from']);
            $this->assertSame('2026-03-22', $resolved['to']);

            // Monthly reports honour a Y-m month selection.
            $resolved = $service->resolvePeriod(['period' => 'monthly', 'month' => '2026-02'], $school);
            $this->assertSame('monthly', $resolved['period']);
            $this->assertSame('2026-02-01', $resolved['from']);
            $this->assertSame('2026-02-28', $resolved['to']);
            $this->assertStringContainsString('February 2026', $resolved['period_label']);

            // Invalid or empty month values fall back to the anchor month-to-date.
            $resolved = $service->resolvePeriod(['period' => 'monthly', 'month' => 'not-a-month', 'date' => '2026-03-11'], $school);
            $this->assertSame('2026-03-01', $resolved['from']);
            $this->assertSame('2026-03-11', $resolved['to']);

            // Term reports use the selected term dates.
            $resolved = $service->resolvePeriod(['period' => 'term', 'academic_term_id' => $term->id], $school);
            $this->assertSame('term', $resolved['period']);
            $this->assertSame('2026-01-05', $resolved['from']);
            $this->assertSame('2026-04-03', $resolved['to']);
            $this->assertStringContainsString('Term 2', $resolved['period_label']);

            // Without a selected term, the current term of the current year is used.
            $resolved = $service->resolvePeriod(['period' => 'term'], $school);
            $this->assertSame('2026-01-05', $resolved['from']);
            $this->assertSame('2026-04-03', $resolved['to']);

            // Annual reports cover the selected academic year.
            $resolved = $service->resolvePeriod(['period' => 'annual', 'academic_year_id' => $year->id], $school);
            $this->assertSame('annual', $resolved['period']);
            $this->assertSame('2025-09-01', $resolved['from']);
            $this->assertSame('2026-06-30', $resolved['to']);
            $this->assertStringContainsString('2025/2026', $resolved['period_label']);

            // An explicit valid period wins even when from/to are present.
            $resolved = $service->resolvePeriod([
                'period' => 'daily',
                'date' => '2026-03-11',
                'from' => '2026-01-01',
                'to' => '2026-01-31',
            ], $school);
            $this->assertSame('daily', $resolved['period']);
            $this->assertSame('2026-03-11', $resolved['from']);
            $this->assertSame('2026-03-11', $resolved['to']);

            // An unknown period falls back using the remaining inputs.
            $resolved = $service->resolvePeriod(['period' => 'bogus', 'date' => '2026-03-11'], $school);
            $this->assertSame('daily', $resolved['period']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_attendance_followup_thresholds_are_configurable_and_preserved_when_omitted(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildAttendanceFixture();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');

        $payload = [
            'name' => $fixture['school']->name,
            'address' => 'Bole Road',
            'city' => 'Addis Ababa',
            'region' => 'Addis Ababa',
            'promotion_min_average' => 50,
            'promotion_min_attendance' => 80,
            'lms_access_fee' => 500,
            'currency' => 'ETB',
            'attendance_followup_min_rate' => 90,
            'attendance_followup_absence_rate' => 10,
            'attendance_followup_consecutive_absences' => 0,
        ];

        $this->actingAs($admin)
            ->post(route('settings.school.update'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $school = $fixture['school']->fresh();
        $this->assertSame(90.0, (float) $school->setting('attendance_followup_min_rate'));
        $this->assertSame(10.0, (float) $school->setting('attendance_followup_absence_rate'));
        $this->assertSame(0, (int) $school->setting('attendance_followup_consecutive_absences'));

        // Thresholds are surfaced on the school settings form.
        $settingsPage = $this->actingAs($admin)->get(route('settings.index'));
        $settingsPage->assertOk()->assertSee('Attendance follow-up thresholds');
        $settingsHtml = (string) $settingsPage->getContent();
        $this->assertMatchesRegularExpression('/name="attendance_followup_min_rate"[^>]*value="90(\.0)?"/', $settingsHtml);
        $this->assertMatchesRegularExpression('/name="attendance_followup_absence_rate"[^>]*value="10(\.0)?"/', $settingsHtml);
        $this->assertMatchesRegularExpression('/name="attendance_followup_consecutive_absences"[^>]*value="0"/', $settingsHtml);

        // The consecutive-day rule is disabled when configured as 0, while rate rules still apply.
        $report = $this->actingAs($admin)->get(route('attendance.reports', [
            'from' => '2026-03-09',
            'to' => '2026-03-13',
        ]));

        $report->assertOk();
        $report->assertViewHas('thresholds', fn (array $thresholds): bool => $thresholds['min_rate'] === 90.0
            && $thresholds['absence_rate'] === 10.0
            && $thresholds['consecutive_absences'] === 0);
        $report->assertViewHas('followups', function ($rows): bool {
            $classmate = $rows->firstWhere('student.student_number', 'ATT-002');

            return $rows->count() === 2
                && $classmate !== null
                && $classmate['consecutive_absences'] === 3
                && ! collect($classmate['followup_reasons'])->contains(fn (string $reason) => str_contains($reason, 'consecutive'));
        });

        // Invalid values are rejected.
        $this->actingAs($admin)
            ->post(route('settings.school.update'), array_merge($payload, [
                'attendance_followup_min_rate' => 150,
                'attendance_followup_absence_rate' => -5,
                'attendance_followup_consecutive_absences' => -1,
            ]))
            ->assertSessionHasErrors([
                'attendance_followup_min_rate',
                'attendance_followup_absence_rate',
                'attendance_followup_consecutive_absences',
            ]);

        // Re-saving without the threshold fields preserves previously saved values.
        $minimal = array_diff_key($payload, array_flip([
            'attendance_followup_min_rate',
            'attendance_followup_absence_rate',
            'attendance_followup_consecutive_absences',
        ]));

        $this->actingAs($admin)
            ->post(route('settings.school.update'), $minimal)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $school = $fixture['school']->fresh();
        $this->assertSame(90.0, (float) $school->setting('attendance_followup_min_rate'));
        $this->assertSame(10.0, (float) $school->setting('attendance_followup_absence_rate'));
        $this->assertSame(0, (int) $school->setting('attendance_followup_consecutive_absences'));
    }

    public function test_invalid_threshold_settings_fall_back_to_defaults_and_boundaries_do_not_trigger(): void
    {
        $school = School::factory()->create([
            'settings' => [
                'attendance_followup_min_rate' => 'not-a-number',
                'attendance_followup_absence_rate' => '',
                'attendance_followup_consecutive_absences' => 'many',
            ],
        ]);

        $service = app(AttendanceAnalysisService::class);

        $this->assertSame([
            'min_rate' => AttendanceAnalysisService::DEFAULT_MIN_RATE,
            'absence_rate' => AttendanceAnalysisService::DEFAULT_ABSENCE_RATE,
            'consecutive_absences' => AttendanceAnalysisService::DEFAULT_CONSECUTIVE_ABSENCES,
        ], $service->thresholds($school));

        // Out-of-range stored numbers are clamped.
        $school->update([
            'settings' => [
                'attendance_followup_min_rate' => -20,
                'attendance_followup_absence_rate' => 250,
                'attendance_followup_consecutive_absences' => -4,
            ],
        ]);

        $this->assertSame([
            'min_rate' => 0.0,
            'absence_rate' => 100.0,
            'consecutive_absences' => 0,
        ], $service->thresholds($school->fresh()));

        $thresholds = [
            'min_rate' => 75.0,
            'absence_rate' => 20.0,
            'consecutive_absences' => 3,
        ];

        // Values exactly on a threshold boundary are not breaches.
        $evaluation = $service->followupEvaluation(75.0, 20.0, 2, $thresholds);
        $this->assertFalse($evaluation['requires_followup']);
        $this->assertSame([], $evaluation['reasons']);

        $evaluation = $service->followupEvaluation(74.9, 20.1, 3, $thresholds);
        $this->assertTrue($evaluation['requires_followup']);
        $this->assertCount(3, $evaluation['reasons']);
        $this->assertStringContainsString('below 75%', $evaluation['reasons'][0]);
        $this->assertStringContainsString('above 20%', $evaluation['reasons'][1]);
        $this->assertStringContainsString('3 consecutive absence day(s)', $evaluation['reasons'][2]);

        // Zero disables only the consecutive-day trigger.
        $disabled = $service->followupEvaluation(100.0, 0.0, 10, [
            'min_rate' => 75.0,
            'absence_rate' => 20.0,
            'consecutive_absences' => 0,
        ]);
        $this->assertFalse($disabled['requires_followup']);
    }

    public function test_attendance_report_pdf_export_supports_daily_weekly_monthly_and_custom_periods(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildAttendanceFixture();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');

        $cases = [
            'daily' => [
                'query' => ['period' => 'daily', 'date' => '2026-03-09'],
                'from' => '2026-03-09',
                'to' => '2026-03-09',
                'total' => 2,
            ],
            'weekly' => [
                'query' => ['period' => 'weekly', 'date' => '2026-03-11'],
                'from' => '2026-03-09',
                'to' => '2026-03-15',
                'total' => 10,
            ],
            'monthly' => [
                'query' => ['period' => 'monthly', 'month' => '2026-03'],
                'from' => '2026-03-01',
                'to' => '2026-03-31',
                'total' => 10,
            ],
            'custom' => [
                'query' => ['period' => 'custom', 'from' => '2026-03-11', 'to' => '2026-03-12'],
                'from' => '2026-03-11',
                'to' => '2026-03-12',
                'total' => 4,
            ],
        ];

        foreach ($cases as $period => $case) {
            $report = $this->actingAs($admin)->get(route('attendance.reports', $case['query']));
            $report->assertOk();
            $report->assertViewHas('period', $period);
            $report->assertViewHas('from', $case['from']);
            $report->assertViewHas('to', $case['to']);
            $report->assertViewHas('summary', fn (array $summary): bool => $summary['total'] === $case['total']);

            $pdf = $this->actingAs($admin)->get(route('attendance.reports.export', array_merge(
                $case['query'],
                ['format' => 'pdf'],
            )));

            $pdf->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $this->assertStringContainsString(
                'attendance-report-'.$case['from'].'-to-'.$case['to'].'.pdf',
                (string) $pdf->headers->get('content-disposition'),
            );
        }
    }

    public function test_attendance_report_exports_csv_and_pdf_and_rejects_unknown_formats(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildAttendanceFixture();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');
        $studentUser = $this->userWithRole($fixture['school'], 'student');
        $teacher = $this->userWithRole($fixture['school'], 'teacher');

        $query = ['from' => '2026-03-09', 'to' => '2026-03-13'];

        $csv = $this->actingAs($admin)->get(route('attendance.reports.export', array_merge($query, ['format' => 'csv'])));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
        $csvContent = $csv->streamedContent();
        $this->assertStringContainsString('Attendance report', $csvContent);
        $this->assertStringContainsString('Students requiring follow-up', $csvContent);
        $this->assertStringContainsString('ATT-001', $csvContent);
        $this->assertStringContainsString('Mathematics', $csvContent);
        $this->assertStringContainsString('English', $csvContent);
        $this->assertStringContainsString('Attendance trend', $csvContent);

        $pdf = $this->actingAs($admin)->get(route('attendance.reports.export', array_merge($query, ['format' => 'pdf'])));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $this->actingAs($admin)
            ->get(route('attendance.reports.export', array_merge($query, ['format' => 'xlsx'])))
            ->assertNotFound();

        $this->actingAs($studentUser)
            ->get(route('attendance.reports', $query))
            ->assertForbidden();
        $this->actingAs($studentUser)
            ->get(route('attendance.reports.export', array_merge($query, ['format' => 'csv'])))
            ->assertForbidden();

        // Teachers lack attendance.reports and cannot view or export attendance reports.
        $this->actingAs($teacher)
            ->get(route('attendance.reports', $query))
            ->assertForbidden();
        $this->actingAs($teacher)
            ->get(route('attendance.reports.export', array_merge($query, ['format' => 'pdf'])))
            ->assertForbidden();
    }

    public function test_attendance_reports_are_scoped_to_the_current_school_and_reject_cross_school_periods(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildAttendanceFixture();

        $otherSchool = School::factory()->create(['name' => 'Other Attendance School']);
        $otherStructure = $this->academicSetup($otherSchool);
        $otherStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section'], [
            'first_name' => 'Cross',
            'last_name' => 'Schoolchild',
            'student_number' => 'OTH-999',
        ]);

        $this->seedSession(
            $otherSchool,
            $otherStructure['year'],
            $otherStructure['term'],
            $otherStructure['grade'],
            $otherStructure['section'],
            $otherStructure['subject'],
            '2026-03-10',
            [$otherStudent->id => 'absent'],
        );

        $admin = $this->userWithRole($fixture['school'], 'school_admin');

        $response = $this->actingAs($admin)->get(route('attendance.reports', [
            'from' => '2026-03-09',
            'to' => '2026-03-13',
        ]));

        $response->assertOk()
            ->assertDontSee('Cross Schoolchild')
            ->assertDontSee('OTH-999')
            ->assertDontSee('Other Attendance School');

        $response->assertViewHas('byStudent', function ($rows) use ($fixture): bool {
            return $rows->count() === 2
                && $rows->pluck('student.id')->sort()->values()->all() === collect([$fixture['student']->id, $fixture['classmate']->id])->sort()->values()->all();
        });

        // Exported CSV is scoped to the current school too.
        $csv = $this->actingAs($admin)->get(route('attendance.reports.export', [
            'from' => '2026-03-09',
            'to' => '2026-03-13',
            'format' => 'csv',
        ]));
        $csv->assertOk();
        $this->assertStringNotContainsString('OTH-999', $csv->streamedContent());

        // Selecting another school's term or year for a period report is rejected.
        $this->actingAs($admin)
            ->get(route('attendance.reports', [
                'period' => 'term',
                'academic_term_id' => $otherStructure['term']->id,
            ]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('attendance.reports', [
                'period' => 'annual',
                'academic_year_id' => $otherStructure['year']->id,
            ]))
            ->assertNotFound();
    }

    public function test_platform_reports_compare_attendance_across_schools(): void
    {
        $this->seedAccessControl();
        $first = $this->buildAttendanceFixture(School::factory()->create(['name' => 'Alpha Academy']));

        $secondSchool = School::factory()->create(['name' => 'Beta Academy']);
        $secondStructure = $this->academicSetup($secondSchool);
        $secondStudent = $this->enrolledStudent($secondSchool, $secondStructure['year'], $secondStructure['grade'], $secondStructure['section'], [
            'first_name' => 'Beta',
            'last_name' => 'Learner',
            'student_number' => 'BETA-001',
        ]);
        $secondClassmate = $this->enrolledStudent($secondSchool, $secondStructure['year'], $secondStructure['grade'], $secondStructure['section'], [
            'first_name' => 'Beta',
            'last_name' => 'Peer',
            'student_number' => 'BETA-002',
        ]);

        $this->seedSession(
            $secondSchool,
            $secondStructure['year'],
            $secondStructure['term'],
            $secondStructure['grade'],
            $secondStructure['section'],
            $secondStructure['subject'],
            '2026-03-10',
            [
                $secondStudent->id => 'present',
                $secondClassmate->id => 'absent',
            ],
        );

        // A session outside the selected range must not influence the comparison.
        $this->seedSession(
            $secondSchool,
            $secondStructure['year'],
            $secondStructure['term'],
            $secondStructure['grade'],
            $secondStructure['section'],
            $secondStructure['subject'],
            '2026-02-01',
            [$secondStudent->id => 'absent'],
        );

        $platformAdmin = $this->platformAdmin();
        $response = $this->actingAs($platformAdmin)->get(route('platform.reports.index', [
            'from' => '2026-03-09',
            'to' => '2026-03-13',
        ]));

        $response->assertOk()
            ->assertSee('Alpha Academy')
            ->assertSee('Beta Academy')
            ->assertSee('Attendance rate')
            ->assertSee('Absence rate')
            ->assertSee('Follow-up students')
            ->assertSee('Cross-school attendance, finance and SMS comparison');

        $response->assertViewHas('from', '2026-03-09');
        $response->assertViewHas('to', '2026-03-13');

        $response->assertViewHas('rows', function ($rows) use ($first, $secondSchool): bool {
            $alpha = $rows->firstWhere('school.id', $first['school']->id);
            $beta = $rows->firstWhere('school.id', $secondSchool->id);

            return $rows->count() === 2
                && $alpha !== null
                && $alpha['attendance_records'] === 10
                && $alpha['attendance_present'] === 3
                && $alpha['attendance_rate'] === 30.0
                && $alpha['absence_rate'] === 60.0
                && $alpha['students_flagged'] === 2
                && $beta !== null
                && $beta['attendance_records'] === 2
                && $beta['attendance_present'] === 1
                && $beta['attendance_rate'] === 50.0
                && $beta['absence_rate'] === 50.0
                && $beta['students_flagged'] === 1;
        });

        $response->assertViewHas('totals', function (array $totals): bool {
            return $totals['schools'] === 2
                && $totals['attendance_records'] === 12
                && $totals['attendance_rate'] === 33.3
                && $totals['students_flagged'] === 3;
        });

        // Reversed dates are normalised.
        $reversed = $this->actingAs($platformAdmin)->get(route('platform.reports.index', [
            'from' => '2026-03-13',
            'to' => '2026-03-09',
        ]));
        $reversed->assertOk();
        $reversed->assertViewHas('from', '2026-03-09');
        $reversed->assertViewHas('to', '2026-03-13');

        // School-scoped administrators cannot access platform reports.
        $schoolAdmin = $this->userWithRole($first['school'], 'school_admin');
        $this->actingAs($schoolAdmin)
            ->get(route('platform.reports.index'))
            ->assertForbidden();
    }
}
