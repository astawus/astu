<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    /**
     * Record an auditable action. Never throws, so a failed log cannot break a workflow.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public static function log(
        string $action,
        Model|string|null $model = null,
        ?string $description = null,
        array $old = [],
        array $new = [],
        ?int $schoolId = null,
    ): ?AuditLog {
        try {
            $modelType = $model instanceof Model ? $model::class : $model;
            $modelId = $model instanceof Model ? $model->getKey() : null;

            return AuditLog::create([
                'school_id' => $schoolId ?? (app(TenantContext::class)->id() ?? ($model instanceof Model ? $model->getAttribute('school_id') : null)),
                'user_id' => auth()->id(),
                'action' => $action,
                'model_type' => $modelType,
                'model_id' => $modelId,
                'description' => $description,
                'old_values' => $old ?: null,
                'new_values' => $new ?: null,
                'ip_address' => request()->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
