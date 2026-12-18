<?php

namespace App\Models;

use App\Support\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'school_id', 'name', 'username', 'email', 'phone', 'password',
        'status', 'avatar_path', 'must_change_password', 'locale',
        'last_login_at', 'email_verified_at',
    ];

    protected $hidden = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
    ];

    /**
     * Roles that must enrol in two-factor authentication.
     *
     * @var array<int, string>
     */
    public const PRIVILEGED_ROLE_SLUGS = [
        'super_admin', 'multi_school_admin', 'school_admin', 'principal',
        'vice_principal', 'academic_director', 'registrar', 'exam_officer',
        'finance_officer', 'hr_officer', 'ict_admin',
    ];

    /** @var array<string, bool>|null */
    protected ?array $permissionCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_timestep' => 'integer',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot('school_id')
            ->withTimestamps();
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function guardian(): HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isPrivileged(): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains(fn (Role $role) => $role->scope === 'platform'
            || in_array($role->slug, self::PRIVILEGED_ROLE_SLUGS, true));
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null
            && is_string($this->two_factor_secret)
            && $this->two_factor_secret !== '';
    }

    public function hasTwoFactorConfigured(): bool
    {
        $raw = $this->getRawOriginal('two_factor_secret');

        return is_string($raw) && $raw !== '';
    }

    /**
     * Roles that apply to the given school, or to the whole platform.
     *
     * @return Collection<int, Role>
     */
    public function applicableRoles(?int $schoolId = null): Collection
    {
        $schoolId ??= app(TenantContext::class)->id() ?? $this->school_id;
        $this->loadMissing('roles');

        return $this->roles->filter(function (Role $role) use ($schoolId) {
            if ($role->scope === 'platform') {
                return true;
            }

            $roleSchool = $role->pivot->school_id;

            return $roleSchool === null || (int) $roleSchool === (int) $schoolId;
        });
    }

    public function isPlatformAdmin(): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains(fn (Role $role) => $role->scope === 'platform');
    }

    public function hasRole(string $slug, ?int $schoolId = null): bool
    {
        return $this->applicableRoles($schoolId)->contains(fn (Role $role) => $role->slug === $slug);
    }

    /**
     * Atomic, school-aware permission check used by the Gate.
     */
    public function hasPermission(string $slug): bool
    {
        if ($this->permissionCache === null) {
            $this->permissionCache = [];

            foreach ($this->applicableRoles() as $role) {
                foreach ($role->permissions as $permission) {
                    $this->permissionCache[$permission->slug] = true;
                }
            }
        }

        return isset($this->permissionCache[$slug]);
    }

    /**
     * @return array<int, string>
     */
    public function permissionSlugs(): array
    {
        if ($this->permissionCache === null) {
            $this->hasPermission('__prime');
        }

        return array_keys($this->permissionCache ?? []);
    }

    /**
     * Priority-ordered role slug used for dashboard routing and navigation.
     */
    public function primaryRoleSlug(): ?string
    {
        $priority = [
            'super_admin', 'multi_school_admin', 'school_admin', 'principal',
            'vice_principal', 'academic_director', 'registrar', 'exam_officer',
            'finance_officer', 'hr_officer', 'librarian', 'ict_admin',
            'teacher', 'instructor', 'external_instructor', 'student', 'parent',
        ];

        $slugs = $this->applicableRoles()->pluck('slug')->all();

        foreach ($priority as $slug) {
            if (in_array($slug, $slugs, true)) {
                return $slug;
            }
        }

        return $slugs[0] ?? null;
    }

    public function dashboardRoute(): string
    {
        $role = $this->primaryRoleSlug();

        return match (true) {
            in_array($role, ['super_admin', 'multi_school_admin'], true) => 'dashboard.platform',
            $role === 'teacher', $role === 'instructor', $role === 'external_instructor' => 'dashboard.teacher',
            $role === 'student' => 'dashboard.student',
            $role === 'parent' => 'dashboard.parent',
            $role === null => 'profile.edit',
            default => 'dashboard.school',
        };
    }
}
