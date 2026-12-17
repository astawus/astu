<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendanceLock extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'date', 'locked_by', 'locked_at'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'locked_at' => 'datetime',
        ];
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }
}
