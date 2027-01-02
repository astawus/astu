<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\Student;
use App\Services\GuardianManagementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GuardianController extends Controller
{
    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();
        $baseQuery = fn (): Builder => $this->visibleGuardiansQuery($schoolId);
        $query = $baseQuery();

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function (Builder $builder) use ($search) {
                $builder->where('full_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('alt_phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $studentFilter = $request->integer('student_id');

        if ($studentFilter > 0) {
            $query->whereHas('students', function (Builder $builder) use ($schoolId, $studentFilter) {
                $builder->withTrashed()
                    ->where('students.school_id', $schoolId)
                    ->where('students.id', $studentFilter);
            });
        }

        $verification = $request->string('verification')->toString();

        if ($verification === 'verified') {
            $query->whereNotNull('phone_verified_at');
        } elseif ($verification === 'unverified') {
            $query->whereNull('phone_verified_at');
        }

        $account = $request->string('account')->toString();

        if ($account === 'linked') {
            $query->whereNotNull('user_id');
        } elseif ($account === 'none') {
            $query->whereNull('user_id');
        }

        $channel = strtolower($request->string('channel')->toString());

        if (in_array($channel, GuardianManagementService::PREFERRED_CHANNELS, true)) {
            $query->where('preferred_channel', $channel);
        }

        $linkState = $request->string('link_state')->toString();

        if ($linkState === 'current') {
            $query->whereHas('students', fn (Builder $builder) => $builder->where('students.school_id', $schoolId));
        } elseif ($linkState === 'archived') {
            $query->whereHas('students', fn (Builder $builder) => $builder->withTrashed()->where('students.school_id', $schoolId))
                ->whereDoesntHave('students', fn (Builder $builder) => $builder->where('students.school_id', $schoolId));
        }

        $guardians = $query
            ->with([
                'user',
                'students' => fn ($relation) => $relation
                    ->withTrashed()
                    ->where('students.school_id', $schoolId)
                    ->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'mergedInto'])
                    ->orderBy('students.last_name')
                    ->orderBy('students.first_name'),
            ])
            ->orderBy('full_name')
            ->paginate(20)
            ->withQueryString();

        return view('guardians.index', [
            'guardians' => $guardians,
            'students' => $this->currentStudents($schoolId),
            'stats' => [
                'total' => $baseQuery()->count(),
                'verified' => $baseQuery()->whereNotNull('phone_verified_at')->count(),
                'accounts' => $baseQuery()->whereNotNull('user_id')->count(),
                'archived_only' => $baseQuery()
                    ->whereDoesntHave('students', fn (Builder $builder) => $builder->where('students.school_id', $schoolId))
                    ->count(),
            ],
        ]);
    }

    public function create(): View
    {
        $schoolId = $this->schoolId();

        return view('guardians.create', [
            'students' => $this->currentStudents($schoolId),
        ]);
    }

    public function store(Request $request, GuardianManagementService $service): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'alt_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', 'string', 'max:40'],
            'preferred_channel' => ['nullable', Rule::in(GuardianManagementService::PREFERRED_CHANNELS)],
            'phone_verified' => ['nullable', 'boolean'],
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')->where(fn ($query) => $query
                    ->where('school_id', $schoolId)
                    ->whereNull('deleted_at')
                    ->whereNull('merged_into_student_id')),
            ],
            'relationship' => ['required', 'string', 'max:40'],
            'is_primary' => ['nullable', 'boolean'],
            'is_emergency' => ['nullable', 'boolean'],
        ]);

        $student = $this->eligibleStudent($schoolId, (int) $data['student_id']);
        abort_if($student === null, 404);

        $guardian = $service->create($data, $student);

        return redirect()->route('guardians.show', $guardian)
            ->with('success', "Guardian {$guardian->full_name} created and linked to {$student->fullName()}.");
    }

    public function show(Guardian $guardian): View
    {
        $schoolId = $this->schoolId();
        $this->ensureGuardianVisible($guardian, $schoolId);

        $guardian->load([
            'user',
            'students' => fn ($relation) => $relation
                ->withTrashed()
                ->where('students.school_id', $schoolId)
                ->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'mergedInto'])
                ->orderBy('students.last_name')
                ->orderBy('students.first_name'),
        ]);

        $linkedIds = $guardian->students->pluck('id')->all();

        return view('guardians.show', [
            'guardian' => $guardian,
            'availableStudents' => $this->currentStudents($schoolId)
                ->reject(fn (Student $student): bool => in_array($student->id, $linkedIds, true))
                ->values(),
        ]);
    }

    public function edit(Guardian $guardian): View
    {
        $schoolId = $this->schoolId();
        $this->ensureGuardianVisible($guardian, $schoolId);

        return view('guardians.edit', [
            'guardian' => $guardian,
        ]);
    }

    public function update(Request $request, Guardian $guardian, GuardianManagementService $service): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $this->ensureGuardianVisible($guardian, $schoolId);

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'alt_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', 'string', 'max:40'],
            'preferred_channel' => ['nullable', Rule::in(GuardianManagementService::PREFERRED_CHANNELS)],
        ]);

        $originalPhone = $guardian->phone;
        $updated = $service->update($guardian, $data);
        $normalizedOriginal = preg_replace('/[^\d+]/', '', (string) $originalPhone) ?? '';

        if ($updated->phone !== $normalizedOriginal) {
            return redirect()->route('guardians.show', $updated)
                ->with('success', 'Guardian updated. The phone number changed, so phone verification was reset; verify the new number before absence SMS can be sent.');
        }

        return redirect()->route('guardians.show', $updated)
            ->with('success', 'Guardian contact details updated.');
    }

    public function verifyPhone(Guardian $guardian, GuardianManagementService $service): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $this->ensureGuardianVisible($guardian, $schoolId);

        $changed = $service->verifyPhone($guardian);

        return redirect()->route('guardians.show', $guardian)
            ->with('success', $changed
                ? 'Guardian phone marked as verified. Absence alerts can now be delivered to this number.'
                : 'Guardian phone is already verified.');
    }

    public function unverifyPhone(Guardian $guardian, GuardianManagementService $service): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $this->ensureGuardianVisible($guardian, $schoolId);

        $changed = $service->unverifyPhone($guardian);

        return redirect()->route('guardians.show', $guardian)
            ->with('success', $changed
                ? 'Guardian phone verification removed. Absence SMS alerts will not be sent until the number is verified again.'
                : 'Guardian phone was already unverified.');
    }

    public function createAccount(Guardian $guardian, GuardianManagementService $service): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $this->ensureGuardianVisible($guardian, $schoolId);

        $hasCurrentStudentLink = Guardian::query()
            ->whereKey($guardian->id)
            ->whereHas('students', fn (Builder $builder) => $builder
                ->where('students.school_id', $schoolId)
                ->whereNull('students.merged_into_student_id'))
            ->exists();

        if (! $hasCurrentStudentLink) {
            return redirect()->route('guardians.show', $guardian)
                ->with('error', 'A portal account cannot be created while this guardian is only linked to archived or merged student records.');
        }

        $result = $service->ensurePortalAccount($guardian, $schoolId);

        if (! $result['created']) {
            return redirect()->route('guardians.show', $guardian)
                ->with('error', 'This guardian already has a portal account.');
        }

        return redirect()->route('guardians.show', $guardian)
            ->with('success', "Parent account created. Username: {$result['user']->username}. Temporary password: {$result['password']} - share securely.");
    }

    public function linkStudent(Request $request, Guardian $guardian, GuardianManagementService $service): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $this->ensureGuardianVisible($guardian, $schoolId);

        $data = $request->validate([
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')->where(fn ($query) => $query
                    ->where('school_id', $schoolId)
                    ->whereNull('deleted_at')
                    ->whereNull('merged_into_student_id')),
            ],
            'relationship' => ['required', 'string', 'max:40'],
            'is_primary' => ['nullable', 'boolean'],
            'is_emergency' => ['nullable', 'boolean'],
        ]);

        $student = $this->eligibleStudent($schoolId, (int) $data['student_id']);
        abort_if($student === null, 404);

        $service->linkToStudent($guardian, $student, $data);

        return redirect()->route('guardians.show', $guardian)
            ->with('success', "Student {$student->fullName()} linked to {$guardian->full_name}.");
    }

    public function unlinkStudent(Guardian $guardian, Student $student, GuardianManagementService $service): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $this->ensureGuardianVisible($guardian, $schoolId);
        $this->ensureTenant($student);

        $linked = DB::table('student_guardians')
            ->where('student_id', $student->id)
            ->where('guardian_id', $guardian->id)
            ->exists();

        abort_unless($linked, 404);

        $service->unlinkFromStudent($guardian, $student);

        $hasRemainingLinks = Guardian::query()
            ->whereKey($guardian->id)
            ->whereHas('students', fn (Builder $builder) => $builder->withTrashed()->where('students.school_id', $schoolId))
            ->exists();

        if (! $hasRemainingLinks) {
            return redirect()->route('guardians.index')
                ->with('success', 'Guardian unlinked. This guardian has no remaining links to students in this school.');
        }

        return redirect()->route('guardians.show', $guardian)
            ->with('success', "Student {$student->fullName()} unlinked from {$guardian->full_name}.");
    }

    protected function visibleGuardiansQuery(int $schoolId): Builder
    {
        return Guardian::query()->whereHas(
            'students',
            fn (Builder $builder) => $builder->withTrashed()->where('students.school_id', $schoolId)
        );
    }

    /**
     * @return Collection<int, Student>
     */
    protected function currentStudents(int $schoolId)
    {
        return Student::query()
            ->where('school_id', $schoolId)
            ->whereNull('merged_into_student_id')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    protected function eligibleStudent(int $schoolId, int $studentId): ?Student
    {
        return Student::query()
            ->where('school_id', $schoolId)
            ->whereNull('merged_into_student_id')
            ->find($studentId);
    }

    protected function ensureGuardianVisible(Guardian $guardian, int $schoolId): void
    {
        abort_unless(
            Guardian::query()
                ->whereKey($guardian->id)
                ->whereHas('students', fn (Builder $builder) => $builder->withTrashed()->where('students.school_id', $schoolId))
                ->exists(),
            404
        );
    }
}
