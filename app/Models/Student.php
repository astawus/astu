<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use BelongsToSchool, HasFactory, SoftDeletes;

    protected $fillable = [
        'school_id', 'user_id', 'merged_into_student_id', 'student_number', 'registration_number', 'first_name', 'middle_name', 'last_name',
        'gender', 'date_of_birth', 'photo_path', 'nationality', 'national_id', 'language',
        'region', 'zone', 'woreda', 'city', 'address', 'sociodemographic', 'support_needs',
        'admission_date', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'admission_date' => 'date',
            'sociodemographic' => 'array',
            'support_needs' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_student_id')->withTrashed();
    }

    public function merges(): HasMany
    {
        return $this->hasMany(StudentMerge::class, 'target_student_id')->latest('merged_at');
    }

    public function isMerged(): bool
    {
        return $this->merged_into_student_id !== null;
    }

    public function resolvedMergeTarget(): ?self
    {
        $target = $this->mergedInto;
        $visited = [$this->id => true];

        while ($target !== null && ! isset($visited[$target->id])) {
            if ($target->merged_into_student_id === null) {
                return $target;
            }
            $visited[$target->id] = true;
            $target = $target->mergedInto;
        }

        return null;
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardians')
            ->withPivot(['relationship', 'is_primary', 'is_emergency'])
            ->withTimestamps();
    }

    public function primaryGuardian(): ?Guardian
    {
        if ($this->relationLoaded('guardians')) {
            return $this->guardians->first(fn (Guardian $guardian) => (bool) ($guardian->pivot->is_primary ?? false))
                ?? $this->guardians->first();
        }

        return $this->guardians()->wherePivot('is_primary', true)->first()
            ?? $this->guardians()->first();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)->latest('enrolled_on');
    }

    public function activeEnrollment(): HasOne
    {
        return $this->hasOne(StudentEnrollment::class)
            ->where('status', 'active')
            ->latestOfMany('enrolled_on');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(StudentTransfer::class)->latest('transfer_date')->latest('id');
    }

    public function readmissions(): HasMany
    {
        return $this->hasMany(StudentReadmission::class)->latest('readmitted_on')->latest('id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function examMarks(): HasMany
    {
        return $this->hasMany(ExamMark::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function feeExemptions(): HasMany
    {
        return $this->hasMany(FeeExemption::class);
    }

    public function courseEnrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);
    }

    public function fullName(): string
    {
        return implode(' ', array_filter(
            [$this->first_name, $this->middle_name, $this->last_name],
            fn ($part) => filled($part)
        ));
    }

    public function displayRegistrationNumber(): string
    {
        return filled($this->registration_number)
            ? (string) $this->registration_number
            : (string) $this->student_number;
    }

    public function age(): ?int
    {
        return $this->date_of_birth?->age;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
