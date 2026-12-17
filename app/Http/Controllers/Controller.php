<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Support\Audit;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;

abstract class Controller
{
    protected function tenant(): TenantContext
    {
        return app(TenantContext::class);
    }

    /**
     * The school that owns the current request context.
     */
    protected function schoolId(): int
    {
        $id = $this->tenant()->id();

        abort_if($id === null, 403, 'No school context is active. Select a school first.');

        return (int) $id;
    }

    protected function currentSchool(): ?School
    {
        $id = $this->tenant()->id();

        return $id ? School::query()->find($id) : null;
    }

    /**
     * Abort with 404 when a record belongs to a different school than the active tenant.
     */
    protected function ensureTenant(?Model $model): void
    {
        abort_if($model === null, 404);
        abort_unless($this->tenant()->allowsSchool($model->getAttribute('school_id')), 404);
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    protected function audit(string $action, ?Model $model = null, ?string $description = null, array $old = [], array $new = []): void
    {
        Audit::log($action, $model, $description, $old, $new);
    }
}
