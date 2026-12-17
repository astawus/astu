<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingScale extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'name', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(GradingRule::class)->orderByDesc('min_score');
    }

    /**
     * Resolve a grade for a percentage score.
     *
     * @return array{grade: string, remark: ?string, grade_point: ?float}|null
     */
    public function gradeFor(float $score): ?array
    {
        $rule = $this->rules->first(fn (GradingRule $rule) => $score >= (float) $rule->min_score && $score <= (float) $rule->max_score);

        if (! $rule) {
            return null;
        }

        return [
            'grade' => $rule->grade,
            'remark' => $rule->remark,
            'grade_point' => $rule->grade_point !== null ? (float) $rule->grade_point : null,
        ];
    }
}
