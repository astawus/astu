<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\User;
use App\Services\SchoolProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SchoolController extends Controller
{
    public function index(Request $request): View
    {
        $query = School::query()->withCount(['students', 'teachers']);

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return view('platform.schools.index', [
            'schools' => $query->latest()->paginate(12)->withQueryString(),
            'counts' => [
                'all' => School::query()->count(),
                'active' => School::query()->where('status', 'active')->count(),
                'suspended' => School::query()->where('status', 'suspended')->count(),
                'archived' => School::query()->where('status', 'archived')->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('platform.schools.create');
    }

    public function store(Request $request, SchoolProvisioner $provisioner): RedirectResponse
    {
        $data = $this->validateSchool($request);
        $result = $provisioner->register($data);

        $message = "School {$result['school']->name} registered. Administrator account: {$result['admin']->username} ({$result['admin']->email}).";

        if ($result['temporary_password']) {
            $message .= " Temporary password: {$result['temporary_password']} — share it securely; it must be changed on first login.";
        }

        return redirect()->route('platform.schools.show', $result['school'])
            ->with('success', $message);
    }

    public function show(School $school): View
    {
        $stats = [
            'students' => Student::withoutGlobalScopes()->where('school_id', $school->id)->whereNull('deleted_at')->count(),
            'teachers' => Teacher::withoutGlobalScopes()->where('school_id', $school->id)->count(),
            'staff' => Staff::withoutGlobalScopes()->where('school_id', $school->id)->count(),
            'admins' => User::query()->where('school_id', $school->id)->count(),
            'enrollments' => StudentEnrollment::withoutGlobalScopes()->where('school_id', $school->id)->where('status', 'active')->count(),
        ];

        $admins = User::query()->where('school_id', $school->id)
            ->whereHas('roles', fn ($q) => $q->where('slug', 'school_admin'))
            ->get();

        return view('platform.schools.show', compact('school', 'stats', 'admins'));
    }

    public function edit(School $school): View
    {
        return view('platform.schools.edit', compact('school'));
    }

    public function update(Request $request, School $school): RedirectResponse
    {
        $data = $this->validateSchool($request, $school);
        unset($data['admin_name'], $data['admin_email'], $data['admin_username'], $data['admin_password'], $data['admin_phone']);

        $old = $school->only(['name', 'code', 'status', 'city', 'telephone']);
        $school->update($data);

        $this->audit('school.updated', $school, "School {$school->name} updated", $old, $school->only(['name', 'code', 'status', 'city', 'telephone']));

        return redirect()->route('platform.schools.show', $school)->with('success', 'School profile updated.');
    }

    public function updateStatus(Request $request, School $school): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended', 'archived'])],
        ]);

        $old = $school->status;
        $school->update(['status' => $data['status']]);

        $this->audit('school.status_changed', $school, "School status changed from {$old} to {$data['status']}", ['status' => $old], ['status' => $data['status']]);

        return back()->with('success', "School is now {$data['status']}.");
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateSchool(Request $request, ?School $school = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('schools', 'code')->ignore($school?->id)],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(['primary', 'secondary', 'combined', 'other'])],
            'description' => ['nullable', 'string', 'max:2000'],
            'established_year' => ['nullable', 'integer', 'min:1800', 'max:2100'],
            'region' => ['nullable', 'string', 'max:100'],
            'zone' => ['nullable', 'string', 'max:100'],
            'woreda' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'official_email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'url', 'max:150'],
            'principal_name' => ['nullable', 'string', 'max:150'],
        ];

        if (! $school) {
            $rules += [
                'admin_name' => ['required', 'string', 'max:150'],
                'admin_email' => ['required', 'email', 'max:150', 'unique:users,email'],
                'admin_username' => ['nullable', 'alpha_dash', 'max:60', 'unique:users,username'],
                'admin_phone' => ['nullable', 'string', 'max:40'],
                'admin_password' => ['nullable', 'string', 'min:10'],
            ];
        }

        return $request->validate($rules);
    }
}
