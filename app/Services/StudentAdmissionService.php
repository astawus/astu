<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class StudentAdmissionService
{
    public function __construct(protected StudentNumberGenerator $numbers) {}

    /**
     * Admit a student into the master register and create the first enrollment.
     *
     * @param  array<string, mixed>  $data
     */
    public function admit(array $data, int $schoolId): Student
    {
        return DB::transaction(function () use ($data, $schoolId) {
            $school = School::query()->findOrFail($schoolId);

            $student = Student::query()->create([
                'school_id' => $schoolId,
                'student_number' => $this->numbers->next($school),
                'registration_number' => filled($data['registration_number'] ?? null) ? trim((string) $data['registration_number']) : null,
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'gender' => $data['gender'],
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'photo_path' => $data['photo_path'] ?? null,
                'nationality' => $data['nationality'] ?? null,
                'national_id' => $data['national_id'] ?? null,
                'language' => $data['language'] ?? null,
                'region' => $data['region'] ?? null,
                'zone' => $data['zone'] ?? null,
                'woreda' => $data['woreda'] ?? null,
                'city' => $data['city'] ?? null,
                'address' => $data['address'] ?? null,
                'sociodemographic' => array_filter([
                    'living_with' => $data['living_with'] ?? null,
                    'household_size' => $data['household_size'] ?? null,
                    'residence_type' => $data['residence_type'] ?? null,
                ], fn ($value) => $value !== null && $value !== ''),
                'support_needs' => ! empty($data['support_needs']) ? ['notes' => $data['support_needs']] : null,
                'admission_date' => $data['admission_date'] ?? now()->toDateString(),
                'status' => 'active',
                'created_by' => auth()->id(),
            ]);

            $this->enroll($student, [
                'academic_year_id' => $data['academic_year_id'],
                'grade_level_id' => $data['grade_level_id'],
                'section_id' => $data['section_id'] ?? null,
                'roll_number' => $data['roll_number'] ?? null,
                'admission_category' => $data['admission_category'] ?? 'regular',
                'previous_school' => $data['previous_school'] ?? null,
                'previous_grade' => $data['previous_grade'] ?? null,
                'enrolled_on' => $data['admission_date'] ?? now()->toDateString(),
            ]);

            Audit::log('student.admitted', $student, "Student {$student->fullName()} admitted ({$student->student_number})", [], [
                'student_number' => $student->student_number,
                'registration_number' => $student->registration_number,
                'grade_level_id' => $data['grade_level_id'],
                'section_id' => $data['section_id'] ?? null,
            ]);

            return $student;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function enroll(Student $student, array $attributes): StudentEnrollment
    {
        $student->loadMissing('school');
        $school = $student->school;
        $maxPerSection = Section::withoutGlobalScopes()->whereKey($attributes['section_id'] ?? 0)->value('capacity');

        if ($maxPerSection) {
            $active = StudentEnrollment::withoutGlobalScopes()
                ->where('section_id', $attributes['section_id'])
                ->where('academic_year_id', $attributes['academic_year_id'])
                ->where('status', 'active')
                ->count();

            if ($active >= $maxPerSection) {
                throw new \RuntimeException('The selected section has reached its configured capacity.');
            }
        }

        $enrollment = StudentEnrollment::withoutGlobalScopes()->create([
            'student_id' => $student->id,
            'school_id' => $student->school_id,
            'academic_year_id' => $attributes['academic_year_id'],
            'grade_level_id' => $attributes['grade_level_id'],
            'section_id' => $attributes['section_id'] ?? null,
            'roll_number' => $attributes['roll_number'] ?? null,
            'status' => 'active',
            'enrolled_on' => $attributes['enrolled_on'] ?? now()->toDateString(),
            'admission_category' => $attributes['admission_category'] ?? 'regular',
            'previous_school' => $attributes['previous_school'] ?? null,
            'previous_grade' => $attributes['previous_grade'] ?? null,
            'transfer_note' => $attributes['transfer_note'] ?? null,
        ]);

        unset($school);

        return $enrollment;
    }

    /**
     * Find likely duplicate students during admission.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, Student>
     */
    public function findDuplicates(array $data, int $schoolId): Collection
    {
        $firstName = mb_strtolower(trim((string) ($data['first_name'] ?? '')));
        $lastName = mb_strtolower(trim((string) ($data['last_name'] ?? '')));
        $dob = $data['date_of_birth'] ?? null;

        if ($firstName === '' || $lastName === '') {
            return Student::withoutGlobalScopes()->newCollection();
        }

        return Student::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->whereNull('merged_into_student_id')
            ->whereRaw('LOWER(first_name) = ?', [$firstName])
            ->whereRaw('LOWER(last_name) = ?', [$lastName])
            ->when($dob, fn ($query) => $query->whereDate('date_of_birth', $dob))
            ->limit(5)
            ->get();
    }

    /**
     * Link a guardian to a student (reusing an existing guardian with the same phone).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function linkGuardian(Student $student, array $attributes): Guardian
    {
        $phone = preg_replace('/[^\d+]/', '', (string) $attributes['phone']);

        $guardian = Guardian::query()->firstOrNew(['phone' => $phone]);

        if (! $guardian->exists) {
            $guardian->fill([
                'full_name' => $attributes['full_name'],
                'alt_phone' => $attributes['alt_phone'] ?? null,
                'email' => $attributes['email'] ?? null,
                'address' => $attributes['address'] ?? null,
                'language' => $attributes['language'] ?? null,
                'preferred_channel' => $attributes['preferred_channel'] ?? 'sms',
                'phone_verified_at' => ! empty($attributes['verified']) ? now() : null,
            ])->save();
        } elseif (! empty($attributes['verified']) && $guardian->phone_verified_at === null) {
            $guardian->update(['phone_verified_at' => now()]);
        }

        if (! empty($attributes['is_primary'])) {
            DB::table('student_guardians')
                ->where('student_id', $student->id)
                ->update(['is_primary' => false]);
        }

        if (! $student->guardians()->where('guardian_id', $guardian->id)->exists()) {
            $student->guardians()->attach($guardian->id, [
                'relationship' => $attributes['relationship'],
                'is_primary' => ! empty($attributes['is_primary']) || $student->guardians()->count() === 0,
                'is_emergency' => ! empty($attributes['is_emergency']),
            ]);
        } elseif (! empty($attributes['is_primary'])) {
            $student->guardians()->updateExistingPivot($guardian->id, ['is_primary' => true]);
        }

        Audit::log('guardian.linked', $student, "Guardian {$guardian->full_name} linked to {$student->fullName()}", [], [
            'guardian_id' => $guardian->id,
            'relationship' => $attributes['relationship'],
        ]);

        return $guardian;
    }
}
