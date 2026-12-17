<?php

namespace App\Support;

/**
 * Holds the resolved tenant (school) context for the current request.
 */
class TenantContext
{
    protected ?int $schoolId = null;

    protected bool $restricted = false;

    protected bool $platformAdmin = false;

    public function set(?int $schoolId, bool $restricted, bool $platformAdmin = false): void
    {
        $this->schoolId = $schoolId;
        $this->restricted = $restricted;
        $this->platformAdmin = $platformAdmin;
    }

    public function id(): ?int
    {
        return $this->schoolId;
    }

    public function isRestricted(): bool
    {
        return $this->restricted;
    }

    public function isPlatformAdmin(): bool
    {
        return $this->platformAdmin;
    }

    /**
     * Whether tenant-owned queries should be filtered to the current school.
     */
    public function shouldScope(): bool
    {
        return $this->restricted && $this->schoolId !== null;
    }

    /**
     * Whether a record belonging to the given school is visible in this context.
     */
    public function allowsSchool(?int $schoolId): bool
    {
        if (! $this->restricted) {
            return true;
        }

        return $schoolId !== null && (int) $schoolId === (int) $this->schoolId;
    }

    public function reset(): void
    {
        $this->schoolId = null;
        $this->restricted = false;
        $this->platformAdmin = false;
    }
}
