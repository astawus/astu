<?php

namespace App\Support;

use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceSession;

class AttendanceSessionPresenter
{
    /**
     * Build the canonical attendance session payload shared by API reads and sync responses.
     *
     * @return array<string, mixed>
     */
    public static function detail(AttendanceSession $session): array
    {
        $session->load([
            'subject',
            'section.gradeLevel',
            'gradeLevel',
            'teacher',
            'records.student',
        ]);

        return [
            'id' => $session->id,
            'date' => $session->date?->toDateString(),
            'session_label' => $session->session_label,
            'status' => $session->status,
            'revision' => (int) $session->revision,
            'submitted_at' => $session->submitted_at?->toIso8601String(),
            'locked_at' => $session->locked_at?->toIso8601String(),
            'subject' => $session->subject ? [
                'id' => $session->subject->id,
                'name' => $session->subject->name,
                'code' => $session->subject->code,
            ] : null,
            'section' => $session->section ? [
                'id' => $session->section->id,
                'name' => $session->section->name,
                'grade_level' => $session->section->gradeLevel ? [
                    'id' => $session->section->gradeLevel->id,
                    'name' => $session->section->gradeLevel->name,
                ] : null,
            ] : null,
            'teacher' => $session->teacher ? [
                'id' => $session->teacher->id,
                'full_name' => $session->teacher->fullName(),
            ] : null,
            'records' => AttendanceRecordResource::collection($session->records)->resolve(),
        ];
    }
}
