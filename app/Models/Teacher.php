<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Teacher extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id', 'user_id', 'employee_no', 'first_name', 'middle_name', 'last_name',
        'gender', 'marital_status', 'phone', 'email', 'address', 'qualification', 'specialization',
        'employment_date', 'status', 'photo_path',
    ];

    protected function casts(): array
    {
        return ['employment_date' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class);
    }

    public function fullName(): string
    {
        return implode(' ', array_filter(
            [$this->first_name, $this->middle_name, $this->last_name],
            fn ($part) => filled($part)
        ));
    }

    public function salutation(): ?string
    {
        return match ($this->gender) {
            'male' => 'Mr.',
            'female' => $this->marital_status === 'married' ? 'Mrs.' : 'Miss',
            default => null,
        };
    }

    public function titledName(): string
    {
        $name = $this->fullName();
        $salutation = $this->salutation();

        return $salutation ? $salutation.' '.$name : $name;
    }

    public function maritalStatusLabel(): string
    {
        return match ($this->marital_status) {
            'married' => 'Married',
            'unmarried' => 'Unmarried',
            default => 'Not specified',
        };
    }
}
