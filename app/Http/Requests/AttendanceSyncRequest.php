<?php

namespace App\Http\Requests;

use App\Models\AttendanceRecord;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        abort_if(
            app(TenantContext::class)->id() === null,
            403,
            'No school context is active. Select a school first.'
        );

        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $schoolId = (int) app(TenantContext::class)->id();

        return [
            'idempotency_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'base_revision' => ['required', 'integer', 'min:0'],
            'base_session_id' => ['nullable', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['nullable', 'integer', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'session_label' => ['nullable', 'string', 'max:40'],
            'remarks' => ['nullable', 'array'],
            'remarks.*' => ['nullable', 'string', 'max:255'],
            'statuses' => ['required', 'array', 'min:1'],
            'statuses.*' => ['required', Rule::in(AttendanceRecord::STATUSES)],
        ];
    }
}
