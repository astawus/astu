<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\FeeStructure;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableSession;
use App\Models\User;

class SchoolOnboardingService
{
    /**
     * Build the permission-aware setup checklist for a school dashboard.
     *
     * @return array{
     *     visible: bool,
     *     completed: int,
     *     total: int,
     *     percent: int,
     *     width: int,
     *     steps: array<int, array{key: string, label: string, description: string, complete: bool, url: string}>
     * }
     */
    public function checklist(School $school, User $user): array
    {
        $steps = [
            [
                'key' => 'academic_year',
                'label' => 'Set the current academic year',
                'description' => 'Create and activate the academic year students will be enrolled in.',
                'complete' => AcademicYear::query()
                    ->where('school_id', $school->id)
                    ->where('is_current', true)
                    ->exists(),
                'url' => route('academic.index'),
                'permission' => 'academic.manage',
            ],
            [
                'key' => 'academic_structure',
                'label' => 'Create grades and sections',
                'description' => 'Add the grade levels and class sections your school runs.',
                'complete' => GradeLevel::query()->where('school_id', $school->id)->exists()
                    && Section::query()->where('school_id', $school->id)->exists(),
                'url' => route('academic.index'),
                'permission' => 'academic.manage',
            ],
            [
                'key' => 'subjects',
                'label' => 'Register subjects',
                'description' => 'Add the subjects taught in each grade.',
                'complete' => Subject::query()->where('school_id', $school->id)->exists(),
                'url' => route('academic.index'),
                'permission' => 'academic.manage',
            ],
            [
                'key' => 'teachers',
                'label' => 'Add teachers',
                'description' => 'Record teaching staff and their subject assignments.',
                'complete' => Teacher::query()
                    ->where('school_id', $school->id)
                    ->where('status', 'active')
                    ->exists(),
                'url' => route('teachers.create'),
                'permission' => 'teachers.manage',
            ],
            [
                'key' => 'students',
                'label' => 'Admit students',
                'description' => 'Create student records and enroll them in sections.',
                'complete' => Student::query()
                    ->where('school_id', $school->id)
                    ->where('status', 'active')
                    ->exists(),
                'url' => route('students.create'),
                'permission' => 'students.create',
            ],
            [
                'key' => 'fees',
                'label' => 'Configure fee structures',
                'description' => 'Set up fee types and amounts for the academic year.',
                'complete' => FeeStructure::query()
                    ->where('school_id', $school->id)
                    ->where('is_active', true)
                    ->exists(),
                'url' => route('finance.fees.index'),
                'permission' => 'finance.manage',
            ],
            [
                'key' => 'timetable',
                'label' => 'Build the timetable',
                'description' => 'Schedule weekly periods for each section.',
                'complete' => TimetableSession::query()
                    ->where('school_id', $school->id)
                    ->exists(),
                'url' => route('timetable.index'),
                'permission' => 'timetable.manage',
            ],
        ];

        $steps = array_values(array_filter(
            $steps,
            fn (array $step): bool => $user->hasPermission($step['permission']),
        ));

        $total = count($steps);
        $completed = count(array_filter($steps, fn (array $step): bool => $step['complete']));
        $percent = $total > 0 ? (int) round($completed / $total * 100) : 0;

        return [
            'visible' => $total > 0 && $completed < $total,
            'completed' => $completed,
            'total' => $total,
            'percent' => $percent,
            'width' => (int) round($percent / 5) * 5,
            'steps' => array_map(fn (array $step): array => [
                'key' => $step['key'],
                'label' => $step['label'],
                'description' => $step['description'],
                'complete' => $step['complete'],
                'url' => $step['url'],
            ], $steps),
        ];
    }
}
