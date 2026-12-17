<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Staff extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'school_id', 'user_id', 'employee_no', 'first_name', 'middle_name', 'last_name',
        'gender', 'date_of_birth', 'phone', 'email', 'address', 'department',
        'position', 'employment_type', 'employment_date', 'salary', 'status',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'employment_date' => 'date',
            'salary' => 'decimal:2',
        ];
    }

    public function fullName(): string
    {
        return implode(' ', array_filter(
            [$this->first_name, $this->middle_name, $this->last_name],
            fn ($part) => filled($part)
        ));
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(StaffAttendance::class);
    }

    public function leaveRecords(): HasMany
    {
        return $this->hasMany(LeaveRecord::class);
    }
}
