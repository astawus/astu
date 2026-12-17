<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ResultApproval extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'exam_id', 'user_id', 'action', 'remarks'];
}
