<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'phone' => $this->phone,
            'status' => $this->status,
            'locale' => $this->locale,
            'school_id' => $this->school_id,
            'must_change_password' => (bool) $this->must_change_password,
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'two_factor_enrollment_required' => $this->isPrivileged() && ! $this->hasTwoFactorEnabled(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'primary_role' => $this->primaryRoleSlug(),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->map(fn ($role) => [
                'slug' => $role->slug,
                'name' => $role->name,
                'scope' => $role->scope,
                'school_id' => $role->pivot?->school_id,
            ])->values()),
            'permissions' => $this->permissionSlugs(),
            'school' => new SchoolResource($this->whenLoaded('school')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
