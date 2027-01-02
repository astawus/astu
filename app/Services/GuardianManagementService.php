<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GuardianManagementService
{
    /**
     * Accepted preferred contact channels.
     *
     * @var list<string>
     */
    public const PREFERRED_CHANNELS = ['sms', 'email', 'both'];

    public function __construct(protected AccountProvisioner $provisioner) {}

    /**
     * Normalize and validate guardian contact fields.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{full_name: string, phone: string, alt_phone: ?string, email: ?string, address: ?string, language: ?string, preferred_channel: string}
     */
    public function normalizeContactData(array $attributes): array
    {
        $errors = [];
        $phone = $this->normalizePhone((string) ($attributes['phone'] ?? ''));

        if (! $this->isValidPhone($phone)) {
            $errors['phone'] = 'Enter a valid phone number (7 to 15 digits, optionally starting with +).';
        }

        $altPhone = null;
        $rawAltPhone = trim((string) ($attributes['alt_phone'] ?? ''));

        if ($rawAltPhone !== '') {
            $altPhone = $this->normalizePhone($rawAltPhone);

            if (! $this->isValidPhone($altPhone)) {
                $errors['alt_phone'] = 'Enter a valid alternate phone number (7 to 15 digits, optionally starting with +).';
            }
        }

        $preferredChannel = strtolower(trim((string) ($attributes['preferred_channel'] ?? '')));

        if ($preferredChannel === '') {
            $preferredChannel = 'sms';
        }

        if (! in_array($preferredChannel, self::PREFERRED_CHANNELS, true)) {
            $errors['preferred_channel'] = 'Preferred channel must be sms, email or both.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'full_name' => trim((string) $attributes['full_name']),
            'phone' => $phone,
            'alt_phone' => $altPhone,
            'email' => $this->nullableTrimmed($attributes['email'] ?? null),
            'address' => $this->nullableTrimmed($attributes['address'] ?? null),
            'language' => $this->nullableTrimmed($attributes['language'] ?? null),
            'preferred_channel' => $preferredChannel,
        ];
    }

    /**
     * Create a guardian and link them to the selected student.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, Student $student): Guardian
    {
        $contact = $this->normalizeContactData($attributes);
        $verified = (bool) ($attributes['phone_verified'] ?? false);

        if (Guardian::query()->where('phone', $contact['phone'])->exists()) {
            throw ValidationException::withMessages([
                'phone' => 'A guardian with this phone number already exists in the system. Search the guardian directory for the existing profile and link the student there instead of creating a duplicate.',
            ]);
        }

        return DB::transaction(function () use ($contact, $verified, $attributes, $student) {
            $guardian = Guardian::query()->create([
                ...$contact,
                'phone_verified_at' => $verified ? now() : null,
            ]);

            Audit::log('guardian.created', $guardian, "Guardian {$guardian->full_name} created", [], [
                ...$contact,
                'phone_verified' => $verified,
                'school_id' => $student->school_id,
            ]);

            $this->attachToStudent($guardian, $student, $attributes);

            return $guardian;
        });
    }

    /**
     * Update guardian contact details, resetting phone verification if the phone changed.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Guardian $guardian, array $attributes): Guardian
    {
        $contact = $this->normalizeContactData($attributes);

        if (Guardian::query()->where('phone', $contact['phone'])->whereKeyNot($guardian->id)->exists()) {
            throw ValidationException::withMessages([
                'phone' => 'Another guardian already uses this phone number. Guardian phone numbers must be unique so records can be reused safely.',
            ]);
        }

        $oldValues = $guardian->only(array_keys($contact));
        $oldValues['phone_verified'] = $guardian->isVerified();

        $updates = $contact;
        $phoneChanged = $guardian->phone !== $contact['phone'];

        if ($phoneChanged) {
            $updates['phone_verified_at'] = null;
        }

        $guardian->update($updates);

        $newValues = $contact;
        $newValues['phone_verified'] = $guardian->isVerified();

        $description = "Guardian {$guardian->full_name} updated";

        if ($phoneChanged && $oldValues['phone_verified']) {
            $description .= '; phone verification reset because the phone number changed';
        }

        Audit::log('guardian.updated', $guardian, $description, $oldValues, [
            ...$newValues,
            'phone_changed' => $phoneChanged,
        ]);

        return $guardian->fresh();
    }

    /**
     * Link an existing guardian to an additional student.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function linkToStudent(Guardian $guardian, Student $student, array $attributes): void
    {
        DB::transaction(function () use ($guardian, $student, $attributes) {
            $this->attachToStudent($guardian, $student, $attributes);
        });
    }

    /**
     * Unlink a guardian from a student in the current school.
     */
    public function unlinkFromStudent(Guardian $guardian, Student $student): void
    {
        DB::transaction(function () use ($guardian, $student) {
            $detached = DB::table('student_guardians')
                ->where('student_id', $student->id)
                ->where('guardian_id', $guardian->id)
                ->delete();

            if ($detached > 0) {
                Audit::log('guardian.unlinked', $student, "Guardian {$guardian->full_name} unlinked");
            }
        });
    }

    /**
     * Mark a guardian phone as verified. Returns false when already verified.
     */
    public function verifyPhone(Guardian $guardian): bool
    {
        if ($guardian->phone_verified_at !== null) {
            return false;
        }

        $guardian->update(['phone_verified_at' => now()]);
        Audit::log('guardian.phone_verified', $guardian, "Guardian phone verified for {$guardian->full_name}");

        return true;
    }

    /**
     * Remove phone verification. Returns false when already unverified.
     */
    public function unverifyPhone(Guardian $guardian): bool
    {
        if ($guardian->phone_verified_at === null) {
            return false;
        }

        $guardian->update(['phone_verified_at' => null]);
        Audit::log('guardian.phone_unverified', $guardian, "Guardian phone unverified for {$guardian->full_name}; absence SMS alerts disabled until re-verified");

        return true;
    }

    /**
     * Create one parent portal account for the guardian if none exists yet.
     *
     * @return array{created: bool, guardian: Guardian, user: ?User, password: ?string}
     */
    public function ensurePortalAccount(Guardian $guardian, int $schoolId): array
    {
        return DB::transaction(function () use ($guardian, $schoolId) {
            $locked = Guardian::query()->lockForUpdate()->findOrFail($guardian->id);

            if ($locked->user_id !== null) {
                return ['created' => false, 'guardian' => $locked, 'user' => null, 'password' => null];
            }

            $username = (string) preg_replace('/[^\d]/', '', $locked->phone);

            $result = $this->provisioner->create(
                $schoolId,
                $locked->full_name,
                'parent',
                $username !== '' ? $username : null,
                $locked->email,
                $locked->phone,
            );

            $locked->update(['user_id' => $result['user']->id]);

            Audit::log('guardian.account_created', $locked, "Parent portal account created for {$locked->full_name}", [], [
                'user_id' => $result['user']->id,
                'school_id' => $schoolId,
            ]);

            return [
                'created' => true,
                'guardian' => $locked,
                'user' => $result['user'],
                'password' => $result['password'],
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function attachToStudent(Guardian $guardian, Student $student, array $attributes): void
    {
        $exists = DB::table('student_guardians')
            ->where('student_id', $student->id)
            ->where('guardian_id', $guardian->id)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'student_id' => 'This guardian is already linked to the selected student.',
            ]);
        }

        $relationship = trim((string) ($attributes['relationship'] ?? '')) ?: 'guardian';
        $requestedPrimary = (bool) ($attributes['is_primary'] ?? false);
        $isEmergency = (bool) ($attributes['is_emergency'] ?? false);
        $hasGuardians = DB::table('student_guardians')->where('student_id', $student->id)->exists();

        if ($requestedPrimary && $hasGuardians) {
            DB::table('student_guardians')
                ->where('student_id', $student->id)
                ->update(['is_primary' => false]);
        }

        $isPrimary = $requestedPrimary || ! $hasGuardians;

        $student->guardians()->attach($guardian->id, [
            'relationship' => $relationship,
            'is_primary' => $isPrimary,
            'is_emergency' => $isEmergency,
        ]);

        Audit::log('guardian.linked', $student, "Guardian {$guardian->full_name} linked to {$student->fullName()}", [], [
            'guardian_id' => $guardian->id,
            'relationship' => $relationship,
            'is_primary' => $isPrimary,
            'is_emergency' => $isEmergency,
        ]);
    }

    protected function normalizePhone(string $value): string
    {
        return preg_replace('/[^\d+]/', '', trim($value)) ?? '';
    }

    protected function isValidPhone(string $value): bool
    {
        return preg_match('/^\+?[0-9]{7,15}$/', $value) === 1;
    }

    protected function nullableTrimmed(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }
}
