<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class TimetablePeriod extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'name', 'day_of_week', 'start_time', 'end_time', 'is_break'];

    protected function casts(): array
    {
        return ['is_break' => 'boolean'];
    }
}
