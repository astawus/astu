<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountProvisioner;
use App\Services\CredentialRevocationService;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        $this->schoolId();
        $actor = $request->user();

        $query = User::query()->with(['roles', 'school']);

        if (! $actor->isPlatformAdmin()) {
            $query->where('school_id', $this->schoolId());
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $role = Role::query()->where('slug', $request->string('role')->toString())->first();
            if ($role) {
                $query->whereHas('roles', fn ($q) => $q->where('roles.id', $role->id));
            }
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return view('users.index', [
            'users' => $query->orderBy('name')->paginate(20)->withQueryString(),
            'roles' => Role::query()
                ->when(! $actor->isPlatformAdmin(), fn ($q) => $q->where('scope', 'school'))
                ->withCount(['permissions', 'users'])
                ->orderBy('name')
                ->get(),
            'permissions' => Permission::query()->orderBy('group')->orderBy('name')->get()->groupBy('group'),
            'stats' => [
                'total' => User::query()->when(! $actor->isPlatformAdmin(), fn ($q) => $q->where('school_id', $this->schoolId()))->count(),
                'active' => User::query()->when(! $actor->isPlatformAdmin(), fn ($q) => $q->where('school_id', $this->schoolId()))->where('status', 'active')->count(),
                'suspended' => User::query()->when(! $actor->isPlatformAdmin(), fn ($q) => $q->where('school_id', $this->schoolId()))->where('status', 'suspended')->count(),
                'must_change' => User::query()->when(! $actor->isPlatformAdmin(), fn ($q) => $q->where('school_id', $this->schoolId()))->where('must_change_password', true)->count(),
            ],
            'isPlatform' => $actor->isPlatformAdmin(),
        ]);
    }

    public function store(Request $request, AccountProvisioner $provisioner): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $actor = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role_slug' => ['required', 'string', Rule::exists('roles', 'slug')],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'username' => ['nullable', 'string', 'max:60'],
        ]);

        $role = Role::query()->where('slug', $data['role_slug'])->firstOrFail();

        if ($role->scope === 'platform' && ! $actor->isPlatformAdmin()) {
            abort(403, 'Only platform administrators can grant platform roles.');
        }

        if (! $actor->isPlatformAdmin() && ! $schoolId) {
            abort(403, 'Select a school before creating school users.');
        }

        $result = $provisioner->create(
            $role->scope === 'platform' && ! $schoolId ? null : (int) $schoolId,
            $data['name'],
            $role->slug,
            $data['username'] ?? null,
            $data['email'] ?? null,
            $data['phone'] ?? null,
        );

        $this->audit('user.created', $result['user'], "User {$result['user']->name} created with role {$role->name}");

        return back()->with('success', "{$result['user']->name} can sign in with username “{$result['user']->username}” and temporary password “{$result['password']}”. They must change it on first login.");
    }

    public function update(Request $request, User $user, CredentialRevocationService $revocation): RedirectResponse
    {
        $this->authorizeUser($request, $user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'role_slug' => ['required', 'string', Rule::exists('roles', 'slug')],
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);

        $role = Role::query()->where('slug', $data['role_slug'])->firstOrFail();

        if ($role->scope === 'platform' && ! $request->user()->isPlatformAdmin()) {
            abort(403, 'Only platform administrators can grant platform roles.');
        }

        if ($user->isPlatformAdmin() && ! $request->user()->isPlatformAdmin()) {
            abort(403, 'Only platform administrators can modify platform administrators.');
        }

        abort_if(
            $user->id === $request->user()->id && $data['status'] === 'suspended',
            422,
            'You cannot suspend your own account.',
        );

        $wasSuspended = $user->status === 'suspended';

        DB::transaction(function () use ($user, $data, $role) {
            $user->update([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'status' => $data['status'],
            ]);

            $user->roles()->wherePivot('school_id', $this->schoolId())->detach();
            $user->roles()->attach($role->id, ['school_id' => $this->schoolId()]);
        });

        if (! $wasSuspended && $data['status'] === 'suspended') {
            $revoked = $revocation->revokeAll($user);
            $this->audit('user.updated', $user, "User {$user->name} updated and suspended; revoked {$revoked['sessions']} session(s) and {$revoked['tokens']} API token(s)");
        } else {
            $this->audit('user.updated', $user, "User {$user->name} updated");
        }

        return back()->with('success', 'User account and role updated.');
    }

    public function resetPassword(Request $request, User $user, CredentialRevocationService $revocation): RedirectResponse
    {
        $this->authorizeUser($request, $user);

        $password = 'Iems@'.Str::upper(Str::random(6)).'!';

        $user->update([
            'password' => Hash::make($password),
            'must_change_password' => true,
        ]);

        $revoked = $revocation->revokeAll($user);

        $this->audit('user.password_reset', $user, "Password reset for {$user->name}; revoked {$revoked['sessions']} session(s) and {$revoked['tokens']} API token(s)");

        return back()->with('success', "Temporary password for {$user->name}: “{$password}”. Share it securely; the user must change it at next sign-in. Existing sessions and API tokens were revoked.");
    }

    public function resetTwoFactor(Request $request, User $user, TwoFactorService $twoFactor, CredentialRevocationService $revocation): RedirectResponse
    {
        $this->authorizeUser($request, $user);

        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot reset your own two-factor authentication. Use your profile settings instead.');
        }

        if ($user->isPlatformAdmin() && ! $request->user()->isPlatformAdmin()) {
            abort(403, 'Only platform administrators can reset platform administrators.');
        }

        if (! $user->hasTwoFactorConfigured()) {
            return back()->with('error', "Two-factor authentication is not configured for {$user->name}.");
        }

        $twoFactor->disable($user);
        $revoked = $revocation->revokeAll($user);

        $this->audit('user.two_factor_reset', $user, "Two-factor authentication reset for {$user->name}; revoked {$revoked['sessions']} session(s) and {$revoked['tokens']} API token(s)");

        return back()->with('success', "Two-factor authentication reset for {$user->name}. They must enrol again at next sign-in if required. Existing sessions and API tokens were revoked.");
    }

    public function toggleStatus(Request $request, User $user, CredentialRevocationService $revocation): RedirectResponse
    {
        $this->authorizeUser($request, $user);

        abort_if($user->id === $request->user()->id, 422, 'You cannot suspend your own account.');

        $status = $user->status === 'active' ? 'suspended' : 'active';
        $user->update(['status' => $status]);

        if ($status === 'suspended') {
            $revoked = $revocation->revokeAll($user);
            $this->audit('user.status_changed', $user, "User {$user->name} set to {$status}; revoked {$revoked['sessions']} session(s) and {$revoked['tokens']} API token(s)");

            return back()->with('success', "{$user->name} is now {$status}. Existing sessions and API tokens were revoked.");
        }

        $this->audit('user.status_changed', $user, "User {$user->name} set to {$status}");

        return back()->with('success', "{$user->name} is now {$status}.");
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:60', 'alpha_dash', Rule::unique('roles', 'slug')],
            'description' => ['nullable', 'string', 'max:300'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'slug')],
        ]);

        $slug = ($data['slug'] ?? null) ?: Str::slug($data['name'], '_');

        $role = Role::query()->create([
            'name' => $data['name'],
            'slug' => $slug,
            'scope' => 'school',
            'description' => $data['description'] ?? null,
            'is_system' => false,
        ]);

        $permissionIds = Permission::query()->whereIn('slug', $data['permissions'] ?? [])->pluck('id');
        $role->permissions()->sync($permissionIds);

        $this->audit('role.created', $role, "Role {$role->name} created");

        return back()->with('success', "Role {$role->name} created with {$permissionIds->count()} permission(s).");
    }

    public function updateRolePermissions(Request $request, Role $role): RedirectResponse
    {
        if ($role->is_system && ! $request->user()->isPlatformAdmin()) {
            return back()->with('error', 'System roles cannot be modified at school level. Create a custom role instead.');
        }

        $data = $request->validate([
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'slug')],
        ]);

        $permissionIds = Permission::query()->whereIn('slug', $data['permissions'] ?? [])->pluck('id');
        $role->permissions()->sync($permissionIds);

        $this->audit('role.permissions_updated', $role, "Permissions updated for role {$role->name}");

        return back()->with('success', "Permissions updated for {$role->name}.");
    }

    public function destroyRole(Request $request, Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', 'System roles cannot be deleted.');
        }

        if ($role->isPlatform() && ! $request->user()->isPlatformAdmin()) {
            abort(403, 'Only platform administrators can delete platform roles.');
        }

        $assigned = DB::table('user_roles')->where('role_id', $role->id)->count();

        if ($assigned > 0) {
            return back()->with('error', "Role {$role->name} is assigned to {$assigned} user(s). Reassign them before deleting the role.");
        }

        $roleName = $role->name;
        $role->permissions()->detach();
        $role->delete();

        $this->audit('role.deleted', null, "Role {$roleName} deleted");

        return back()->with('success', "Role {$roleName} deleted.");
    }

    protected function authorizeUser(Request $request, User $user): void
    {
        if ($request->user()->isPlatformAdmin()) {
            return;
        }

        abort_unless((int) $user->school_id === (int) $this->schoolId(), 404);
    }
}
