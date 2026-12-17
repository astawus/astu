<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccountProvisioner
{
    /**
     * Create a portal account with a one-time temporary password.
     *
     * @return array{user: User, password: string}
     */
    public function create(
        ?int $schoolId,
        string $name,
        string $roleSlug,
        ?string $preferredUsername = null,
        ?string $email = null,
        ?string $phone = null,
    ): array {
        $username = $this->uniqueUsername($preferredUsername ?: Str::slug($name, '.'));
        $email = $this->uniqueEmail($email ?: "{$username}@iems.local");
        $password = 'Iems@'.Str::upper(Str::random(6)).'!';

        $user = User::query()->create([
            'school_id' => $schoolId,
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make($password),
            'status' => 'active',
            'must_change_password' => true,
        ]);

        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $user->roles()->attach($role->id, ['school_id' => $role->scope === 'platform' ? null : $schoolId]);

        return ['user' => $user, 'password' => $password];
    }

    public function uniqueUsername(string $candidate): string
    {
        $base = Str::lower(preg_replace('/[^a-zA-Z0-9._-]/', '', $candidate) ?: 'user');
        $username = $base;
        $counter = 2;

        while (User::query()->where('username', $username)->exists()) {
            $username = "{$base}{$counter}";
            $counter++;
        }

        return $username;
    }

    public function uniqueEmail(string $candidate): string
    {
        [$local, $domain] = array_pad(explode('@', $candidate, 2), 2, 'iems.local');
        $email = "{$local}@{$domain}";
        $counter = 2;

        while (User::query()->where('email', $email)->exists()) {
            $email = "{$local}{$counter}@{$domain}";
            $counter++;
        }

        return $email;
    }
}
