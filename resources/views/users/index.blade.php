@extends('layouts.app')

@section('title', 'Users & roles')
@section('header', 'Users & roles')
@section('subtitle', 'Accounts, role assignment and granular permissions.')

@section('actions')
    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#userModal"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>New user</button>
    @can('roles.manage')
        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#roleModal"><i class="bi bi-shield-plus me-1" aria-hidden="true"></i>New role</button>
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Accounts</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-person-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['active'] }}</div><div class="stat-label">Active</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-person-dash" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['suspended'] }}</div><div class="stat-label">Suspended</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-key" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['must_change'] }}</div><div class="stat-label">Must change password</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name, username, email or phone" aria-label="Search"></div>
            <div class="col-md-3">
                <label class="form-label">Role</label>
                <select name="role" class="form-select form-select-sm" aria-label="Role">
                    <option value="">Any role</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->slug }}" @selected(request('role') === $role->slug)>{{ $role->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    @foreach (['active', 'suspended'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-person-badge me-1" aria-hidden="true"></i> User accounts</span>
        <span class="badge-soft blue">{{ $users->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">User</th><th scope="col">Roles</th><th scope="col">School</th><th scope="col">Status</th><th scope="col">Last login</th><th scope="col" class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $user->name }}</div>
                            <small class="text-muted">{{ $user->username }}@if ($user->email) · {{ $user->email }}@endif</small>
                            @if ($user->must_change_password)<span class="badge-soft amber ms-1">Password change required</span>@endif
                            @if ($user->hasTwoFactorEnabled())<span class="badge-soft green ms-1">2FA enabled</span>@endif
                        </td>
                        <td>
                            @forelse ($user->roles as $role)
                                <span class="badge-soft {{ $role->scope === 'platform' ? 'purple' : 'blue' }} d-inline-block mb-1">{{ $role->name }}</span>
                            @empty
                                <span class="badge-soft red">No role</span>
                            @endforelse
                        </td>
                        <td class="small">{{ $user->school?->name ?? 'Platform-wide' }}</td>
                        <td><span class="badge-soft {{ $user->status === 'active' ? 'green' : 'red' }}">{{ ucfirst($user->status) }}</span></td>
                        <td class="small">{{ $user->last_login_at?->format('d M Y H:i') ?? 'Never' }}</td>
                        <td class="text-end">
                            @can('users.manage')
                                <div class="d-flex flex-wrap gap-1 justify-content-end">
                                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#edit-user-{{ $user->id }}">Edit</button>
                                    <form method="POST" action="{{ route('users.reset-password', $user) }}" data-confirm="Reset the password for {{ $user->name }}?">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-secondary">Reset password</button>
                                    </form>
                                    @if ($user->hasTwoFactorConfigured() && $user->id !== auth()->id())
                                        <form method="POST" action="{{ route('users.reset-two-factor', $user) }}" data-confirm="Reset two-factor authentication for {{ $user->name }}? They must enrol again.">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-secondary">Reset 2FA</button>
                                        </form>
                                    @endif
                                    @if ($user->id !== auth()->id())
                                        <form method="POST" action="{{ route('users.status', $user) }}" data-confirm="Toggle the status for {{ $user->name }}?">
                                            @csrf
                                            <button class="btn btn-sm {{ $user->status === 'active' ? 'btn-outline-danger' : 'btn-outline-success' }}">{{ $user->status === 'active' ? 'Suspend' : 'Activate' }}</button>
                                        </form>
                                    @endif
                                </div>

                                <div class="modal fade text-start" id="edit-user-{{ $user->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <form method="POST" action="{{ route('users.update', $user) }}" class="modal-content">
                                            @csrf @method('PUT')
                                            <div class="modal-header"><h5 class="modal-title">Edit {{ $user->name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                            <div class="modal-body row g-2">
                                                <div class="col-12"><label class="form-label">Name *</label><input name="name" value="{{ $user->name }}" class="form-control form-control-sm" required maxlength="120" aria-label="Name"></div>
                                                <div class="col-12"><label class="form-label">Email *</label><input type="email" name="email" value="{{ $user->email }}" class="form-control form-control-sm" required maxlength="150" aria-label="Email"></div>
                                                <div class="col-12"><label class="form-label">Phone</label><input name="phone" value="{{ $user->phone }}" class="form-control form-control-sm" maxlength="30" aria-label="Phone"></div>
                                                <div class="col-12">
                                                    <label class="form-label">Role *</label>
                                                    <select name="role_slug" class="form-select form-select-sm" required aria-label="Role">
                                                        @foreach ($roles as $role)
                                                            <option value="{{ $role->slug }}" @selected($user->roles->contains('id', $role->id))>{{ $role->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">Status *</label>
                                                    <select name="status" class="form-select form-select-sm" required aria-label="Status">
                                                        @foreach (['active', 'suspended'] as $status)
                                                            <option value="{{ $status }}" @selected($user->status === $status)>{{ ucfirst($status) }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-12"><div class="alert alert-light border small mb-0">Changing the role replaces this user's role assignment for the current school.</div></div>
                                            </div>
                                            <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Save changes</button></div>
                                        </form>
                                    </div>
                                </div>
                            @else
                                <span class="small text-muted">View only</span>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-people" aria-hidden="true"></i>No users match this filter.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($users->hasPages())
        <div class="card-body py-2">{{ $users->links() }}</div>
    @endif
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-shield-lock me-1" aria-hidden="true"></i> Roles and permissions</span>
        <span class="badge-soft blue">{{ $roles->count() }} role(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Role</th><th scope="col">Scope</th><th scope="col" class="text-end">Permissions</th><th scope="col">Description</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr>
                        <td><div class="fw-semibold">{{ $role->name }}</div><code class="small">{{ $role->slug }}</code>@if ($role->is_system)<span class="badge-soft gray ms-1">System</span>@endif</td>
                        <td><span class="badge-soft {{ $role->scope === 'platform' ? 'purple' : 'blue' }}">{{ ucfirst($role->scope) }}</span></td>
                        <td class="text-end">{{ $role->permissions_count }}</td>
                        <td class="small text-muted">{{ $role->description ?? '—' }}</td>
                        <td class="text-end">
                            @can('roles.manage')
                                @if (! $role->is_system && ($role->users_count ?? 0) === 0)
                                    <form method="POST" action="{{ route('roles.destroy', $role) }}" class="d-inline" data-confirm="Delete this custom role?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                @endif
                                @if (! $role->is_system || $isPlatform)
                                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#role-perms-{{ $role->id }}">Permissions</button>
                                    <div class="modal fade text-start" id="role-perms-{{ $role->id }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-lg">
                                            <form method="POST" action="{{ route('roles.permissions', $role) }}" class="modal-content">
                                                @csrf
                                                <div class="modal-header"><h5 class="modal-title">{{ $role->name }} permissions</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                                <div class="modal-body">
                                                    @php($assigned = $role->permissions->pluck('slug')->all())
                                                    @foreach ($permissions as $group => $groupPermissions)
                                                        <div class="mb-3">
                                                            <div class="small fw-bold text-uppercase text-muted mb-2">{{ $group ?: 'General' }}</div>
                                                            <div class="row g-2">
                                                                @foreach ($groupPermissions as $permission)
                                                                    <div class="col-md-6">
                                                                        <div class="form-check">
                                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission->slug }}" id="perm-{{ $role->id }}-{{ $permission->id }}" @checked(in_array($permission->slug, $assigned, true))>
                                                                            <label class="form-check-label small" for="perm-{{ $role->id }}-{{ $permission->id }}">{{ $permission->name }} <code class="text-muted">{{ $permission->slug }}</code></label>
                                                                        </div>
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Save permissions</button></div>
                                            </form>
                                        </div>
                                    </div>
                                @else
                                    <span class="small text-muted">System role</span>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('users.store') }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">New user account</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body row g-2">
                <div class="col-12"><label class="form-label">Full name *</label><input name="name" value="{{ old('name') }}" class="form-control form-control-sm" required maxlength="120" aria-label="Full name"></div>
                <div class="col-12">
                    <label class="form-label">Role *</label>
                    <select name="role_slug" class="form-select form-select-sm" required aria-label="Role">
                        <option value="">Select role…</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->slug }}" @selected(old('role_slug') === $role->slug)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6"><label class="form-label">Username</label><input name="username" value="{{ old('username') }}" class="form-control form-control-sm" maxlength="60" placeholder="Auto-generated if blank" aria-label="Username"></div>
                <div class="col-md-6"><label class="form-label">Phone</label><input name="phone" value="{{ old('phone') }}" class="form-control form-control-sm" maxlength="30" aria-label="Phone"></div>
                <div class="col-12"><label class="form-label">Email</label><input type="email" name="email" value="{{ old('email') }}" class="form-control form-control-sm" maxlength="150" aria-label="Email"></div>
                <div class="col-12"><div class="alert alert-light border small mb-0">A temporary password is generated and shown once. The user must change it at first sign-in.</div></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Create account</button></div>
        </form>
    </div>
</div>

@can('roles.manage')
    <div class="modal fade" id="roleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" action="{{ route('roles.store') }}" class="modal-content">
                @csrf
                <div class="modal-header"><h5 class="modal-title">New custom role</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body row g-2">
                    <div class="col-md-6"><label class="form-label">Role name *</label><input name="name" value="{{ old('name') }}" class="form-control form-control-sm" required maxlength="120" aria-label="Role name"></div>
                    <div class="col-md-6"><label class="form-label">Slug</label><input name="slug" value="{{ old('slug') }}" class="form-control form-control-sm" maxlength="60" placeholder="Auto from name" aria-label="Slug"></div>
                    <div class="col-12"><label class="form-label">Description</label><input name="description" value="{{ old('description') }}" class="form-control form-control-sm" maxlength="300" aria-label="Description"></div>
                    <div class="col-12">
                        <label class="form-label">Permissions</label>
                        @foreach ($permissions as $group => $groupPermissions)
                            <div class="mb-2">
                                <div class="small fw-bold text-uppercase text-muted">{{ $group ?: 'General' }}</div>
                                <div class="row g-1">
                                    @foreach ($groupPermissions as $permission)
                                        <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission->slug }}" id="new-perm-{{ $permission->id }}"><label class="form-check-label small" for="new-perm-{{ $permission->id }}">{{ $permission->name }}</label></div></div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Create role</button></div>
            </form>
        </div>
    </div>
@endcan
@endsection
