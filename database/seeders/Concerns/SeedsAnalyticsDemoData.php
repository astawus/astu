<?php

namespace Database\Seeders\Concerns;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseModule;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LmsCategory;
use App\Models\PromotionRecord;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;

/**
 * Shared historical and current-period sample data for local demo schools.
 *
 * Adds a completed 2025/2026 academic year, published assessments across
 * multiple periods, attendance registers, historical LMS activity and
 * promotion decisions so analytics, M&E, cross-school comparison and
 * regression workflows have realistic data to evaluate.
 */
trait SeedsAnalyticsDemoData
{
    /**
     * @param  array<string, mixed>  $academic
     * @param  array<string, array{teacher: mixed, user: User}>  $teacherData
     * @param  array<string, mixed>  $studentData
     */
    protected function seedAnalyticsDemoData(School $school, array $academic, array $teacherData, array $studentData, User $admin): void
    {
        $metas = $this->analyticsStudentMeta($studentData);
        $history = $this->seedAnalyticsHistoryYear($school);
        $this->seedAnalyticsHistoricalEnrollments($school, $academic, $history, $metas);

        $historyScores = $this->seedAnalyticsHistoricalExams($school, $academic, $history, $teacherData, $metas, $admin);
        $this->seedAnalyticsCurrentExams($school, $academic, $teacherData, $metas, $admin);

        $historyAttendance = $this->seedAnalyticsHistoricalAttendance($school, $academic, $history, $teacherData, $metas);
        $this->seedAnalyticsCurrentAttendance($school, $academic, $teacherData, $metas);

        $this->seedAnalyticsLms($school, $academic, $teacherData, $metas, $admin);
        $this->seedAnalyticsPromotions($school, $academic, $history, $metas, $historyScores, $historyAttendance, $admin);
    }

    /**
     * @param  array<string, mixed>  $studentData
     * @return array<int, array{student: Student, level: int, position: int, index: int, historical_level: int}>
     */
    protected function analyticsStudentMeta(array $studentData): array
    {
        $metas = [];
        $index = 0;

        foreach ($studentData['by_grade'] as $level => $students) {
            foreach ($students as $position => $student) {
                $index++;
                $metas[(int) $student->id] = [
                    'student' => $student,
                    'level' => (int) $level,
                    'position' => (int) $position,
                    'index' => $index,
                    'historical_level' => max(7, (int) $level - 1),
                ];
            }
        }

        return $metas;
    }

    /**
     * @return array{year: AcademicYear, terms: array<string, AcademicTerm>}
     */
    protected function seedAnalyticsHistoryYear(School $school): array
    {
        $year = AcademicYear::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'name' => '2025/2026',
        ]);
        $year->fill([
            'start_date' => '2025-09-08',
            'end_date' => '2026-06-30',
            'is_current' => false,
            'status' => 'active',
        ])->save();

        $specs = [
            'term1' => ['name' => 'Term 1', 'sequence' => 1, 'start_date' => '2025-09-08', 'end_date' => '2026-01-16'],
            'term2' => ['name' => 'Term 2', 'sequence' => 2, 'start_date' => '2026-01-19', 'end_date' => '2026-04-03'],
            'term3' => ['name' => 'Term 3', 'sequence' => 3, 'start_date' => '2026-04-06', 'end_date' => '2026-06-30'],
        ];
        $terms = [];

        foreach ($specs as $key => $spec) {
            $term = AcademicTerm::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'academic_year_id' => $year->id,
                'sequence' => $spec['sequence'],
            ]);
            $term->fill([
                ...$spec,
                'is_current' => false,
            ])->save();
            $terms[$key] = $term;
        }

        return ['year' => $year, 'terms' => $terms];
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array{year: AcademicYear, terms: array<string, AcademicTerm>}  $history
     * @param  array<int, array{student: Student, level: int, position: int, index: int, historical_level: int}>  $metas
     */
    protected function seedAnalyticsHistoricalEnrollments(School $school, array $academic, array $history, array $metas): void
    {
        foreach ($metas as $meta) {
            $level = $meta['historical_level'];

            StudentEnrollment::withoutGlobalScopes()->updateOrCreate(
                [
                    'student_id' => $meta['student']->id,
                    'academic_year_id' => $history['year']->id,
                ],
                [
                    'school_id' => $school->id,
                    'grade_level_id' => $academic['grades'][$level]->id,
                    'section_id' => $academic['sections'][$level]->id,
                    'roll_number' => sprintf('%dH-%02d', $level, $meta['index']),
                    'status' => 'active',
                    'enrolled_on' => '2025-09-08',
                    'left_on' => null,
                    'admission_category' => 'regular',
                ],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array{year: AcademicYear, terms: array<string, AcademicTerm>}  $history
     * @param  array<string, array{teacher: mixed, user: User}>  $teacherData
     * @param  array<int, array{student: Student, level: int, position: int, index: int, historical_level: int}>  $metas
     * @return array<int, array<int, int>> Scores per student id across historical assessments.
     */
    protected function seedAnalyticsHistoricalExams(School $school, array $academic, array $history, array $teacherData, array $metas, User $admin): array
    {
        $termSpecs = [
            'term1' => ['date' => '2025-11-10', 'offset' => -4, 'term_index' => 1],
            'term2' => ['date' => '2026-02-16', 'offset' => 0, 'term_index' => 2],
            'term3' => ['date' => '2026-05-11', 'offset' => 3, 'term_index' => 3],
        ];
        $subjectOffsets = ['MATH' => 3, 'ENG' => -3];
        $scores = [];

        foreach ($termSpecs as $termKey => $termSpec) {
            foreach ($academic['grades'] as $level => $grade) {
                $section = $academic['sections'][$level];

                foreach ($subjectOffsets as $subjectCode => $subjectOffset) {
                    $subject = $academic['subjects'][$subjectCode];
                    $teacher = $teacherData[$subjectCode];
                    $title = sprintf('Grade %d %s %s Assessment', $level, $subject->name, $history['terms'][$termKey]->name);

                    $exam = $this->ensureAnalyticsExam(
                        $school,
                        $history['year'],
                        $history['terms'][$termKey],
                        $grade,
                        $section,
                        $subject,
                        $teacher,
                        $admin,
                        $title,
                        $termSpec['date'],
                    );

                    foreach ($metas as $meta) {
                        if ($meta['level'] !== (int) $level) {
                            continue;
                        }

                        $score = $this->analyticsScore(
                            $this->analyticsAbility($meta['index'], $meta['level'], $school->code),
                            $termSpec['offset'],
                            $subjectOffset,
                            $meta['index'],
                            $termSpec['term_index'],
                        );

                        ExamMark::withoutGlobalScopes()->updateOrCreate(
                            ['exam_id' => $exam->id, 'student_id' => $meta['student']->id],
                            [
                                'school_id' => $school->id,
                                'marks_obtained' => $score,
                                'is_absent' => false,
                                'remarks' => null,
                                'entered_by' => $teacher['user']->id,
                                'updated_by' => $teacher['user']->id,
                            ],
                        );

                        $scores[(int) $meta['student']->id][] = $score;
                    }
                }
            }
        }

        return $scores;
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array<string, array{teacher: mixed, user: User}>  $teacherData
     * @param  array<int, array{student: Student, level: int, position: int, index: int, historical_level: int}>  $metas
     */
    protected function seedAnalyticsCurrentExams(School $school, array $academic, array $teacherData, array $metas, User $admin): void
    {
        $termSpecs = [
            'MATH' => ['date' => '2026-11-09', 'offset' => 3],
            'ENG' => ['date' => '2026-11-16', 'offset' => -3],
        ];

        foreach ($academic['grades'] as $level => $grade) {
            $section = $academic['sections'][$level];

            foreach ($termSpecs as $subjectCode => $spec) {
                $subject = $academic['subjects'][$subjectCode];
                $teacher = $teacherData[$subjectCode];
                $title = sprintf('Grade %d %s Term 1 Continuous Assessment', $level, $subject->name);

                $exam = $this->ensureAnalyticsExam(
                    $school,
                    $academic['year'],
                    $academic['terms']['term1'],
                    $grade,
                    $section,
                    $subject,
                    $teacher,
                    $admin,
                    $title,
                    $spec['date'],
                );

                foreach ($metas as $meta) {
                    if ($meta['level'] !== (int) $level) {
                        continue;
                    }

                    $score = $this->analyticsScore(
                        $this->analyticsAbility($meta['index'], $meta['level'], $school->code),
                        6,
                        $spec['offset'],
                        $meta['index'],
                        4,
                    );

                    ExamMark::withoutGlobalScopes()->updateOrCreate(
                        ['exam_id' => $exam->id, 'student_id' => $meta['student']->id],
                        [
                            'school_id' => $school->id,
                            'marks_obtained' => $score,
                            'is_absent' => false,
                            'remarks' => null,
                            'entered_by' => $teacher['user']->id,
                            'updated_by' => $teacher['user']->id,
                        ],
                    );
                }
            }
        }
    }

    protected function ensureAnalyticsExam(
        School $school,
        AcademicYear $year,
        AcademicTerm $term,
        mixed $grade,
        mixed $section,
        mixed $subject,
        array $teacher,
        User $admin,
        string $title,
        string $date,
    ): Exam {
        $exam = Exam::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'title' => $title,
        ]);
        $exam->fill([
            'grade_level_id' => $grade->id,
            'type' => 'continuous_assessment',
            'exam_date' => $date,
            'max_marks' => 100,
            'pass_marks' => 50,
            'weight' => 20,
            'duration_minutes' => 60,
            'instructions' => 'Answer all questions and show your working.',
            'status' => 'published',
            'created_by' => $teacher['user']->id,
            'submitted_by' => $teacher['user']->id,
            'submitted_at' => $date.' 15:00:00',
            'approved_by' => $admin->id,
            'approved_at' => $date.' 16:00:00',
            'published_at' => $date.' 17:00:00',
            'locked_at' => null,
        ])->save();

        return $exam;
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array{year: AcademicYear, terms: array<string, AcademicTerm>}  $history
     * @param  array<string, array{teacher: mixed, user: User}>  $teacherData
     * @param  array<int, array{student: Student, level: int, position: int, index: int, historical_level: int}>  $metas
     * @return array<int, array<int, string>> Attendance statuses per student id for the historical year.
     */
    protected function seedAnalyticsHistoricalAttendance(School $school, array $academic, array $history, array $teacherData, array $metas): array
    {
        $schedule = [
            'term1' => ['2025-09-15', '2025-10-13', '2025-11-10'],
            'term2' => ['2026-01-26', '2026-02-16', '2026-03-16'],
            'term3' => ['2026-04-13', '2026-05-11', '2026-06-08'],
        ];

        $byLevel = [];

        foreach ($metas as $meta) {
            $byLevel[$meta['historical_level']][(int) $meta['student']->id] = $meta;
        }

        $statusesByStudent = [];
        $sessionNumber = 0;

        foreach ($schedule as $termKey => $dates) {
            foreach ($dates as $date) {
                $sessionNumber++;

                foreach ($byLevel as $level => $students) {
                    if (! isset($academic['grades'][$level], $academic['sections'][$level])) {
                        continue;
                    }

                    $teacher = $teacherData['MATH'];
                    $session = $this->ensureAnalyticsAttendanceSession(
                        $school,
                        $history['year'],
                        $history['terms'][$termKey],
                        $academic['grades'][$level],
                        $academic['sections'][$level],
                        $academic['subjects']['MATH'],
                        $teacher,
                        $date,
                    );

                    foreach ($students as $studentId => $meta) {
                        $status = $this->analyticsAttendanceStatus($meta['index'], $meta['historical_level'], $sessionNumber, $school->code);

                        AttendanceRecord::withoutGlobalScopes()->updateOrCreate(
                            ['attendance_session_id' => $session->id, 'student_id' => $studentId],
                            [
                                'school_id' => $school->id,
                                'status' => $status,
                                'remarks' => $status === 'absent' ? 'Guardian notified the school.' : null,
                                'recorded_by' => $teacher['user']->id,
                            ],
                        );

                        $statusesByStudent[$studentId][] = $status;
                    }
                }
            }
        }

        return $statusesByStudent;
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array<string, array{teacher: mixed, user: User}>  $teacherData
     * @param  array<int, array{student: Student, level: int, position: int, index: int, historical_level: int}>  $metas
     */
    protected function seedAnalyticsCurrentAttendance(School $school, array $academic, array $teacherData, array $metas): void
    {
        $dates = [
            '2026-09-14',
            '2026-10-12',
            '2026-11-09',
            '2026-12-21',
            '2026-12-22',
            '2026-12-23',
        ];
        $teacher = $teacherData['MATH'];
        $sessionNumber = 0;

        foreach ($dates as $date) {
            $sessionNumber++;

            foreach ($academic['grades'] as $level => $grade) {
                $section = $academic['sections'][$level];
                $session = $this->ensureAnalyticsAttendanceSession(
                    $school,
                    $academic['year'],
                    $academic['terms']['term1'],
                    $grade,
                    $section,
                    $academic['subjects']['MATH'],
                    $teacher,
                    $date,
                );

                foreach ($metas as $meta) {
                    if ($meta['level'] !== (int) $level) {
                        continue;
                    }

                    $status = $this->analyticsAttendanceStatus($meta['index'], $meta['level'], $sessionNumber, $school->code);

                    AttendanceRecord::withoutGlobalScopes()->updateOrCreate(
                        ['attendance_session_id' => $session->id, 'student_id' => $meta['student']->id],
                        [
                            'school_id' => $school->id,
                            'status' => $status,
                            'remarks' => $status === 'late' ? 'Arrived after the register was opened.' : null,
                            'recorded_by' => $teacher['user']->id,
                        ],
                    );
                }
            }
        }
    }

    protected function ensureAnalyticsAttendanceSession(
        School $school,
        AcademicYear $year,
        AcademicTerm $term,
        mixed $grade,
        mixed $section,
        mixed $subject,
        array $teacher,
        string $date,
    ): AttendanceSession {
        $session = AttendanceSession::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('section_id', $section->id)
            ->where('subject_id', $subject->id)
            ->whereDate('date', $date)
            ->where('session_label', 'Period 1')
            ->first();

        if (! $session) {
            $session = new AttendanceSession([
                'school_id' => $school->id,
                'section_id' => $section->id,
                'subject_id' => $subject->id,
                'date' => $date,
                'session_label' => 'Period 1',
            ]);
        }

        $session->fill([
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'teacher_id' => $teacher['teacher']->id,
            'status' => 'submitted',
            'submitted_by' => $teacher['user']->id,
            'submitted_at' => $date.' 08:05:00',
            'locked_by' => null,
            'locked_at' => null,
        ])->save();

        return $session;
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array<string, array{teacher: mixed, user: User}>  $teacherData
     * @param  array<int, array{student: Student, level: int, position: int, index: int, historical_level: int}>  $metas
     */
    protected function seedAnalyticsLms(School $school, array $academic, array $teacherData, array $metas, User $admin): void
    {
        $mathTeacher = $teacherData['MATH'];

        $category = LmsCategory::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'code' => 'STEM',
        ]);
        $category->fill([
            'parent_id' => null,
            'title' => 'STEM',
            'description' => 'Science, technology, engineering and mathematics courses.',
            'icon' => 'bi-calculator',
            'position' => 1,
            'status' => 'active',
        ])->save();

        $course = Course::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'code' => 'ANALYTICS-FOUNDATIONS',
        ]);
        $course->fill([
            'category_id' => $category->id,
            'subject_id' => $academic['subjects']['MATH']->id,
            'grade_level_id' => null,
            'instructor_id' => $mathTeacher['teacher']->id,
            'title' => 'Junior Secondary Mathematics Foundations',
            'description' => 'Completed historical foundations course used for LMS analytics and progress comparison.',
            'objectives' => "Interpret fractions and decimals.\nApply ratio and proportion to everyday problems.",
            'prerequisites' => 'Basic arithmetic.',
            'is_free' => true,
            'price' => 0,
            'course_type' => 'supplementary',
            'duration_hours' => 10,
            'status' => 'published',
            'published_at' => '2025-09-05 08:00:00',
            'created_by' => $mathTeacher['user']->id,
        ])->save();

        $module = CourseModule::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Foundations Module',
        ]);
        $module->fill(['position' => 1])->save();

        $lessonOne = Lesson::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Foundations: Fractions and Decimals',
        ]);
        $lessonOne->fill([
            'course_module_id' => $module->id,
            'content' => 'Convert between fractions and decimals and compare values on a number line.',
            'lesson_type' => 'text',
            'video_url' => null,
            'file_path' => null,
            'position' => 1,
            'duration_minutes' => 15,
            'is_published' => true,
        ])->save();

        $lessonTwo = Lesson::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Foundations: Ratio and Proportion',
        ]);
        $lessonTwo->fill([
            'course_module_id' => $module->id,
            'content' => 'Solve ratio and proportion problems using scale factors and unitary methods.',
            'lesson_type' => 'text',
            'video_url' => null,
            'file_path' => null,
            'position' => 2,
            'duration_minutes' => 15,
            'is_published' => true,
        ])->save();

        $assignmentOne = Assignment::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Foundations Assignment 1',
        ]);
        $assignmentOne->fill([
            'description' => 'Complete the fraction and decimal conversion exercises.',
            'attachment_path' => null,
            'due_at' => '2025-10-15 23:59:00',
            'max_marks' => 20,
            'is_published' => true,
            'created_by' => $mathTeacher['user']->id,
        ])->save();

        $assignmentTwo = Assignment::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Foundations Assignment 2',
        ]);
        $assignmentTwo->fill([
            'description' => 'Solve the ratio and proportion problem set.',
            'attachment_path' => null,
            'due_at' => '2025-11-20 23:59:00',
            'max_marks' => 20,
            'is_published' => true,
            'created_by' => $mathTeacher['user']->id,
        ])->save();

        $quiz = Quiz::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Foundations Check Quiz',
        ]);
        $quiz->fill([
            'description' => 'Historical quiz on fractions, decimals and ratio.',
            'duration_minutes' => 15,
            'pass_mark_percent' => 50,
            'attempts_allowed' => 2,
            'is_published' => true,
            'available_from' => '2025-11-01 08:00:00',
            'available_until' => '2025-12-15 23:59:00',
            'created_by' => $mathTeacher['user']->id,
        ])->save();

        foreach ($metas as $meta) {
            $student = $meta['student'];
            $index = $meta['index'];
            $ability = $this->analyticsAbility($index, $meta['level'], $school->code);
            $completed = $index % 3 === 0;

            CourseEnrollment::withoutGlobalScopes()->updateOrCreate(
                ['course_id' => $course->id, 'student_id' => $student->id],
                [
                    'school_id' => $school->id,
                    'status' => $completed ? 'completed' : 'active',
                    'enrolled_by' => $mathTeacher['user']->id,
                    'enrolled_at' => '2025-09-10 08:00:00',
                    'completed_at' => $completed ? '2026-05-20 10:00:00' : null,
                ],
            );

            if ($index % 4 !== 0) {
                LessonProgress::withoutGlobalScopes()->updateOrCreate(
                    ['lesson_id' => $lessonOne->id, 'student_id' => $student->id],
                    [
                        'school_id' => $school->id,
                        'is_completed' => true,
                        'last_position_seconds' => 0,
                        'completed_at' => '2025-10-05 09:00:00',
                    ],
                );
            }

            if ($index % 2 === 0 && $index % 5 !== 0) {
                LessonProgress::withoutGlobalScopes()->updateOrCreate(
                    ['lesson_id' => $lessonTwo->id, 'student_id' => $student->id],
                    [
                        'school_id' => $school->id,
                        'is_completed' => true,
                        'last_position_seconds' => 0,
                        'completed_at' => '2025-11-05 09:00:00',
                    ],
                );
            }

            if ($index % 5 !== 0) {
                $marks = round(min(20, max(4, ($ability / 100) * 20 + (($index % 5) - 2))), 2);

                AssignmentSubmission::withoutGlobalScopes()->updateOrCreate(
                    ['assignment_id' => $assignmentOne->id, 'student_id' => $student->id],
                    [
                        'school_id' => $school->id,
                        'content' => 'Completed fraction and decimal conversion worksheet.',
                        'file_path' => null,
                        'original_name' => null,
                        'submitted_at' => '2025-10-10 10:00:00',
                        'status' => 'graded',
                        'marks_obtained' => $marks,
                        'feedback' => 'Reviewed and graded.',
                        'graded_by' => $mathTeacher['user']->id,
                        'graded_at' => '2025-10-12 10:00:00',
                    ],
                );
            }

            if ($index % 3 !== 0) {
                $marks = round(min(20, max(4, ($ability / 100) * 20 + (($index % 4) - 1))), 2);

                AssignmentSubmission::withoutGlobalScopes()->updateOrCreate(
                    ['assignment_id' => $assignmentTwo->id, 'student_id' => $student->id],
                    [
                        'school_id' => $school->id,
                        'content' => 'Completed ratio and proportion problem set.',
                        'file_path' => null,
                        'original_name' => null,
                        'submitted_at' => '2025-11-15 10:00:00',
                        'status' => 'graded',
                        'marks_obtained' => $marks,
                        'feedback' => 'Reviewed and graded.',
                        'graded_by' => $mathTeacher['user']->id,
                        'graded_at' => '2025-11-17 10:00:00',
                    ],
                );
            }

            if ($index % 6 !== 0) {
                $score = max(2, min(10, (int) round($ability / 10)));
                $attempt = QuizAttempt::withoutGlobalScopes()->firstOrNew([
                    'school_id' => $school->id,
                    'quiz_id' => $quiz->id,
                    'student_id' => $student->id,
                ]);
                $attempt->fill([
                    'started_at' => '2025-11-25 09:00:00',
                    'submitted_at' => '2025-11-25 09:12:00',
                    'status' => 'graded',
                    'score' => $score,
                    'max_score' => 10,
                ])->save();
            }
        }

        unset($admin);
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array{year: AcademicYear, terms: array<string, AcademicTerm>}  $history
     * @param  array<int, array{student: Student, level: int, position: int, index: int, historical_level: int}>  $metas
     * @param  array<int, array<int, int>>  $scores
     * @param  array<int, array<int, string>>  $attendance
     */
    protected function seedAnalyticsPromotions(
        School $school,
        array $academic,
        array $history,
        array $metas,
        array $scores,
        array $attendance,
        User $admin,
    ): void {
        foreach ($metas as $meta) {
            $studentId = (int) $meta['student']->id;
            $ability = $this->analyticsAbility($meta['index'], $meta['level'], $school->code);
            $decision = $ability < 50 ? 'repeat' : 'promote';
            $historicalLevel = $meta['historical_level'];

            $studentScores = $scores[$studentId] ?? [];
            $average = $studentScores !== [] ? round(array_sum($studentScores) / count($studentScores), 2) : null;

            $statuses = $attendance[$studentId] ?? [];
            $attendanceRate = $statuses !== []
                ? round(count(array_filter($statuses, fn (string $status): bool => in_array($status, ['present', 'late'], true))) / count($statuses) * 100, 2)
                : null;

            PromotionRecord::withoutGlobalScopes()->updateOrCreate(
                [
                    'student_id' => $studentId,
                    'academic_year_id' => $history['year']->id,
                ],
                [
                    'school_id' => $school->id,
                    'from_grade_level_id' => $academic['grades'][$historicalLevel]->id,
                    'to_grade_level_id' => $decision === 'promote'
                        ? $academic['grades'][$meta['level']]->id
                        : $academic['grades'][$historicalLevel]->id,
                    'decision' => $decision,
                    'average' => $average,
                    'attendance_rate' => $attendanceRate,
                    'criteria_snapshot' => [
                        'source' => 'demo_seed',
                        'historical_assessments' => count($studentScores),
                    ],
                    'decided_by' => $admin->id,
                    'decided_at' => '2026-07-05 10:00:00',
                    'remarks' => 'Demo promotion review based on historical sample results.',
                ],
            );
        }
    }

    protected function analyticsAbility(int $index, int $level, string $schoolCode): int
    {
        $shift = (crc32($schoolCode) % 9) - 4;

        return 36 + ((($index * 7) + ($level * 3)) % 47) + $shift;
    }

    protected function analyticsScore(int $ability, int $termOffset, int $subjectOffset, int $index, int $termIndex): int
    {
        $jitter = (($index * 5 + $termIndex * 3) % 7) - 3;

        return max(12, min(98, $ability + $termOffset + $subjectOffset + $jitter));
    }

    protected function analyticsAttendanceStatus(int $index, int $level, int $sessionNumber, string $schoolCode): string
    {
        $ability = $this->analyticsAbility($index, $level, $schoolCode);
        $roll = ($index * 13 + $sessionNumber * 11) % 100;
        $threshold = $ability < 50 ? 58 : 86;

        if ($roll < $threshold - 10) {
            return 'present';
        }

        if ($roll < $threshold) {
            return 'late';
        }

        if ($roll < $threshold + 7) {
            return 'absent';
        }

        return 'excused';
    }
}
