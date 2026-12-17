<?php

namespace App\Http\Resources;

use App\Models\AttendanceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AttendanceRecord
 */
class AttendanceRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attendance_session_id' => $this->attendance_session_id,
            'student_id' => $this->student_id,
            'status' => $this->status,
            'remarks' => $this->remarks,
            'student' => $this->whenLoaded('student', fn () => $this->student ? [
                'id' => $this->student->id,
                'student_number' => $this->student->student_number,
                'full_name' => $this->student->fullName(),
            ] : null),
            'session' => $this->whenLoaded('session', fn () => $this->session ? [
                'id' => $this->session->id,
                'date' => $this->session->date?->toDateString(),
                'session_label' => $this->session->session_label,
                'status' => $this->session->status,
                'subject' => $this->session->relationLoaded('subject') && $this->session->subject ? [
                    'id' => $this->session->subject->id,
                    'name' => $this->session->subject->name,
                ] : null,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
