<?php

namespace App\Http\Resources;

use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin School
 */
class SchoolResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $settings = $this->settings ?? [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'slug' => $this->slug,
            'registration_number' => $this->registration_number,
            'type' => $this->type,
            'description' => $this->description,
            'region' => $this->region,
            'zone' => $this->zone,
            'woreda' => $this->woreda,
            'city' => $this->city,
            'address' => $this->address,
            'telephone' => $this->telephone,
            'official_email' => $this->official_email,
            'website' => $this->website,
            'principal_name' => $this->principal_name,
            'established_year' => $this->established_year,
            'status' => $this->status,
            'settings' => [
                'currency' => $settings['currency'] ?? 'ETB',
                'lms_access_fee' => (float) ($settings['lms_access_fee'] ?? 500),
                'lms_fee_required_for_paid_courses' => (bool) ($settings['lms_fee_required_for_paid_courses'] ?? true),
                'promotion_min_average' => (float) ($settings['promotion_min_average'] ?? 50),
                'promotion_min_attendance' => (float) ($settings['promotion_min_attendance'] ?? 75),
                'attendance_absence_alert' => (bool) ($settings['attendance_absence_alert'] ?? true),
            ],
        ];
    }
}
