<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamQuestion extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'exam_id', 'school_id', 'question_no', 'question_type', 'question_text',
        'marks', 'correct_answer', 'topic', 'difficulty_level',
    ];

    protected function casts(): array
    {
        return ['marks' => 'decimal:2'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('label');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(StudentResponse::class);
    }

    public function isObjective(): bool
    {
        return in_array($this->question_type, ['mcq', 'true_false'], true);
    }
}
