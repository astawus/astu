<?php

namespace App\Models\Concerns;

use App\Models\School;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Applies school-level tenant isolation to a model that owns a school_id column.
 */
trait BelongsToSchool
{
    protected static function bootBelongsToSchool(): void
    {
        static::addGlobalScope('school', function (Builder $builder) {
            $tenant = app(TenantContext::class);

            if ($tenant->shouldScope()) {
                $builder->where(
                    $builder->getModel()->qualifyColumn('school_id'),
                    $tenant->id()
                );
            }
        });

        static::creating(function (Model $model) {
            $tenant = app(TenantContext::class);

            if (empty($model->getAttribute('school_id')) && $tenant->id() !== null) {
                $model->setAttribute('school_id', $tenant->id());
            }
        });
    }

    /**
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * Query without tenant filtering for an explicit school.
     */
    public function scopeForSchool(Builder $query, int $schoolId): Builder
    {
        return $query->withoutGlobalScope('school')->where('school_id', $schoolId);
    }
}
