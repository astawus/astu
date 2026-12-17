<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function session(AttendanceSession $session): JsonResponse
    {
        $this->ensureTenant($session);

        $session->load([
            'subject',
            'section.gradeLevel',
            'gradeLevel',
            'teacher',
            'records.student',
        ]);

        return response()->json([
            'data' => [
                'id' => $session->id,
                'date' => $session->date?->toDateString(),
                'session_label' => $session->session_label,
                'status' => $session->status,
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
                'records' => AttendanceRecordResource::collection($session->records),
            ],
        ]);
    }

    public function student(Request $request, Student $student): JsonResponse
    {
        $this->ensureTenant($student);

        $query = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->with(['session.subject', 'session.section']);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $perPage = min(max($request->integer('per_page', 30), 1), 100);
        $records = $query->latest('id')->paginate($perPage)->withQueryString();

        $totals = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total);

        $total = (int) $totals->sum();
        $present = (int) ($totals['present'] ?? 0) + (int) ($totals['late'] ?? 0);

        return response()->json([
            'data' => AttendanceRecordResource::collection($records->items()),
            'meta' => [
                'current_page' => $records->currentPage(),
                'per_page' => $records->perPage(),
                'total' => $records->total(),
                'last_page' => $records->lastPage(),
                'student' => [
                    'id' => $student->id,
                    'student_number' => $student->student_number,
                    'full_name' => $student->fullName(),
                ],
                'totals' => [
                    'present' => (int) ($totals['present'] ?? 0),
                    'late' => (int) ($totals['late'] ?? 0),
                    'absent' => (int) ($totals['absent'] ?? 0),
                    'excused' => (int) ($totals['excused'] ?? 0),
                    'total' => $total,
                ],
                'percentage' => $total > 0 ? round($present / $total * 100, 1) : null,
            ],
        ]);
    }
}
