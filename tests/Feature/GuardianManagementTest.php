<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GuardianManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guardian_directory_permissions_and_navigation(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Permission',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $guardian = Guardian::factory()->create([
            'full_name' => 'Permission Guardian',
            'phone' => '+251911100001',
        ]);
        $this->attachGuardian($student, $guardian);

        $teacher = $this->userWithRole($school, 'teacher');
        $principal = $this->userWithRole($school, 'principal');
        $registrar = $this->userWithRole($school, 'registrar');
        $updatePayload = [
            'full_name' => 'Blocked Update',
            'phone' => '+251911100099',
            'preferred_channel' => 'sms',
        ];

        $this->actingAs($teacher)->get(route('guardians.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('guardians.show', $guardian))->assertForbidden();
        $this->actingAs($teacher)->get(route('guardians.create'))->assertForbidden();
        $this->actingAs($teacher)->post(route('guardians.store'), [])->assertForbidden();
        $this->actingAs($teacher)->get(route('guardians.edit', $guardian))->assertForbidden();
        $this->actingAs($teacher)->put(route('guardians.update', $guardian), $updatePayload)->assertForbidden();
        $this->actingAs($teacher)->post(route('guardians.verify', $guardian))->assertForbidden();
        $this->actingAs($teacher)->post(route('guardians.unverify', $guardian))->assertForbidden();
        $this->actingAs($teacher)->post(route('guardians.account', $guardian))->assertForbidden();
        $this->actingAs($teacher)->post(route('guardians.students.store', $guardian), [])->assertForbidden();
        $this->actingAs($teacher)->delete(route('guardians.students.destroy', [$guardian, $student]))->assertForbidden();

        $this->actingAs($teacher)->get(route('students.index'))
            ->assertOk()
            ->assertDontSee('Guardian directory')
            ->assertDontSee(route('guardians.index'), false);

        $this->actingAs($principal)->get(route('guardians.index'))
            ->assertOk()
            ->assertSee('Permission Guardian')
            ->assertSee(route('guardians.index'), false)
            ->assertDontSee('New guardian')
            ->assertDontSee('Import guardians');

        $this->actingAs($principal)->get(route('guardians.show', $guardian))
            ->assertOk()
            ->assertSee('Permission Guardian')
            ->assertDontSee('Edit guardian')
            ->assertDontSee('Link another student')
            ->assertDontSee('Create parent account')
            ->assertDontSee('Verify phone');

        $this->actingAs($principal)->get(route('guardians.create'))->assertForbidden();
        $this->actingAs($principal)->post(route('guardians.store'), [])->assertForbidden();
        $this->actingAs($principal)->get(route('guardians.edit', $guardian))->assertForbidden();
        $this->actingAs($principal)->put(route('guardians.update', $guardian), $updatePayload)->assertForbidden();
        $this->actingAs($principal)->post(route('guardians.verify', $guardian))->assertForbidden();
        $this->actingAs($principal)->post(route('guardians.unverify', $guardian))->assertForbidden();
        $this->actingAs($principal)->post(route('guardians.account', $guardian))->assertForbidden();
        $this->actingAs($principal)->post(route('guardians.students.store', $guardian), [])->assertForbidden();
        $this->actingAs($principal)->delete(route('guardians.students.destroy', [$guardian, $student]))->assertForbidden();

        $this->actingAs($registrar)->get(route('students.index'))
            ->assertOk()
            ->assertSee('Guardian directory')
            ->assertSee(route('guardians.index'), false);

        $this->actingAs($registrar)->get(route('guardians.index'))
            ->assertOk()
            ->assertSee('Permission Guardian')
            ->assertSee('New guardian')
            ->assertSee('Import guardians');

        $this->actingAs($registrar)->get(route('guardians.show', $guardian))
            ->assertOk()
            ->assertSee('Edit guardian')
            ->assertSee('Link another student')
            ->assertSee('Create parent account')
            ->assertSee('Verify phone');
    }

    public function test_guardian_directory_is_scoped_to_local_student_links_and_handles_shared_guardians(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);

        $alpha = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Alpha',
            'middle_name' => null,
            'last_name' => 'Local',
        ]);
        $beta = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Beta',
            'middle_name' => null,
            'last_name' => 'Local',
        ]);
        $remote = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section'], [
            'first_name' => 'Remote',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);

        $localGuardian = Guardian::factory()->create(['full_name' => 'Local Only Guardian']);
        $remoteGuardian = Guardian::factory()->create(['full_name' => 'Remote Only Guardian']);
        $sharedGuardian = Guardian::factory()->create(['full_name' => 'Shared Across Schools']);
        $this->attachGuardian($alpha, $localGuardian);
        $this->attachGuardian($remote, $remoteGuardian);
        $this->attachGuardian($beta, $sharedGuardian);
        $this->attachGuardian($remote, $sharedGuardian);

        $registrar = $this->userWithRole($school, 'registrar');
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');
        $updatePayload = [
            'full_name' => 'Cross School Update',
            'phone' => '+251911100099',
            'preferred_channel' => 'sms',
        ];

        $this->actingAs($registrar)->get(route('guardians.index'))
            ->assertOk()
            ->assertSee('Local Only Guardian')
            ->assertSee('Shared Across Schools')
            ->assertDontSee('Remote Only Guardian');

        $this->actingAs($otherRegistrar)->get(route('guardians.index'))
            ->assertOk()
            ->assertSee('Remote Only Guardian')
            ->assertSee('Shared Across Schools')
            ->assertDontSee('Local Only Guardian');

        $this->actingAs($otherRegistrar)->get(route('guardians.show', $localGuardian))->assertNotFound();
        $this->actingAs($otherRegistrar)->get(route('guardians.edit', $localGuardian))->assertNotFound();
        $this->actingAs($otherRegistrar)->put(route('guardians.update', $localGuardian), $updatePayload)->assertNotFound();
        $this->actingAs($otherRegistrar)->post(route('guardians.verify', $localGuardian))->assertNotFound();
        $this->actingAs($otherRegistrar)->post(route('guardians.unverify', $localGuardian))->assertNotFound();
        $this->actingAs($otherRegistrar)->post(route('guardians.account', $localGuardian))->assertNotFound();
        $this->actingAs($otherRegistrar)->post(route('guardians.students.store', $localGuardian), [
            'student_id' => $remote->id,
            'relationship' => 'guardian',
        ])->assertNotFound();
        $this->actingAs($otherRegistrar)->delete(route('guardians.students.destroy', [$localGuardian, $alpha]))->assertNotFound();

        $this->actingAs($registrar)->get(route('guardians.show', $sharedGuardian))
            ->assertOk()
            ->assertSee('Beta Local')
            ->assertDontSee('Remote Learner');

        $this->actingAs($otherRegistrar)->get(route('guardians.show', $sharedGuardian))
            ->assertOk()
            ->assertSee('Remote Learner')
            ->assertDontSee('Beta Local');

        $this->actingAs($otherRegistrar)->post(route('guardians.students.store', $remoteGuardian), [
            'student_id' => $alpha->id,
            'relationship' => 'guardian',
        ])->assertSessionHasErrors('student_id');
        $this->assertFalse($remoteGuardian->students()->where('students.id', $alpha->id)->exists());

        $this->actingAs($otherRegistrar)->post(route('guardians.store'), [
            'full_name' => 'Foreign Link Attempt',
            'phone' => '+251911100777',
            'student_id' => $alpha->id,
            'relationship' => 'guardian',
        ])->assertSessionHasErrors('student_id');
        $this->assertDatabaseMissing('guardians', ['phone' => '+251911100777']);
    }

    public function test_guardian_directory_search_filters_statistics_and_archived_links(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);

        $currentOne = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'CurrentOne',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $currentTwo = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'CurrentTwo',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $archivedStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Archived',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $archivedStudent->delete();
        $mergeTarget = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'MergeTarget',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $mergedStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'MergedSource',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $mergedStudent->update(['status' => 'archived', 'merged_into_student_id' => $mergeTarget->id]);
        $mergedStudent->delete();
        $remoteStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);

        $accountUser = $this->userWithRole($school, 'parent');
        $active = Guardian::factory()->verified()->create([
            'user_id' => $accountUser->id,
            'full_name' => 'Active Verified Guardian',
            'phone' => '+251911000101',
            'email' => 'active@example.test',
            'preferred_channel' => 'sms',
        ]);
        $archivedOnly = Guardian::factory()->create([
            'full_name' => 'Archived Only Guardian',
            'phone' => '+251911000202',
            'email' => 'archived@example.test',
            'preferred_channel' => 'email',
        ]);
        $mergedOnly = Guardian::factory()->create([
            'full_name' => 'Merged Only Guardian',
            'phone' => '+251911000303',
            'email' => 'merged@example.test',
            'preferred_channel' => 'sms',
        ]);
        $shared = Guardian::factory()->create([
            'full_name' => 'Shared School Guardian',
            'phone' => '+251911000404',
            'email' => 'shared@example.test',
            'preferred_channel' => 'both',
        ]);
        $hidden = Guardian::factory()->create([
            'full_name' => 'Other School Guardian',
            'phone' => '+251911000505',
        ]);

        $this->attachGuardian($currentOne, $active);
        $this->attachGuardian($archivedStudent, $archivedOnly);
        $this->attachGuardian($mergedStudent, $mergedOnly);
        $this->attachGuardian($currentTwo, $shared);
        $this->attachGuardian($remoteStudent, $shared);
        $this->attachGuardian($remoteStudent, $hidden);

        $registrar = $this->userWithRole($school, 'registrar');

        $all = $this->actingAs($registrar)->get(route('guardians.index'));
        $all->assertOk()
            ->assertSee('Active Verified Guardian')
            ->assertSee('Archived Only Guardian')
            ->assertSee('Merged Only Guardian')
            ->assertSee('Shared School Guardian')
            ->assertSee('Archived / merged links only')
            ->assertSee('Merged')
            ->assertDontSee('Other School Guardian');

        $all->assertViewHas('stats', function (array $stats): bool {
            return $stats === [
                'total' => 4,
                'verified' => 1,
                'accounts' => 1,
                'archived_only' => 2,
            ];
        });

        $this->actingAs($registrar)->get(route('guardians.index', ['q' => 'Active Verified']))
            ->assertOk()
            ->assertSee('Active Verified Guardian')
            ->assertDontSee('Archived Only Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['q' => '000202']))
            ->assertOk()
            ->assertSee('Archived Only Guardian')
            ->assertDontSee('Active Verified Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['q' => 'active@example.test']))
            ->assertOk()
            ->assertSee('Active Verified Guardian')
            ->assertDontSee('Shared School Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['student_id' => $currentOne->id]))
            ->assertOk()
            ->assertSee('Active Verified Guardian')
            ->assertDontSee('Shared School Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['student_id' => $archivedStudent->id]))
            ->assertOk()
            ->assertSee('Archived Only Guardian')
            ->assertDontSee('Active Verified Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['verification' => 'verified']))
            ->assertOk()
            ->assertSee('Active Verified Guardian')
            ->assertDontSee('Shared School Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['verification' => 'unverified']))
            ->assertOk()
            ->assertSee('Shared School Guardian')
            ->assertDontSee('Active Verified Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['account' => 'linked']))
            ->assertOk()
            ->assertSee('Active Verified Guardian')
            ->assertDontSee('Shared School Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['account' => 'none']))
            ->assertOk()
            ->assertSee('Shared School Guardian')
            ->assertDontSee('Active Verified Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['channel' => 'email']))
            ->assertOk()
            ->assertSee('Archived Only Guardian')
            ->assertDontSee('Shared School Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['channel' => 'both']))
            ->assertOk()
            ->assertSee('Shared School Guardian')
            ->assertDontSee('Archived Only Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['link_state' => 'current']))
            ->assertOk()
            ->assertSee('Active Verified Guardian')
            ->assertSee('Shared School Guardian')
            ->assertDontSee('Archived Only Guardian')
            ->assertDontSee('Merged Only Guardian');

        $this->actingAs($registrar)->get(route('guardians.index', ['link_state' => 'archived']))
            ->assertOk()
            ->assertSee('Archived Only Guardian')
            ->assertSee('Merged Only Guardian')
            ->assertDontSee('Active Verified Guardian')
            ->assertDontSee('Shared School Guardian');
    }

    public function test_guardian_creation_and_updates_normalize_contact_data_validate_and_audit(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);
        $registrar = $this->userWithRole($school, 'registrar');

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Primary',
            'middle_name' => null,
            'last_name' => 'Student',
        ]);
        $archived = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Archived',
            'middle_name' => null,
            'last_name' => 'Student',
        ]);
        $archived->delete();
        $merged = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Merged',
            'middle_name' => null,
            'last_name' => 'Student',
        ]);
        $merged->update(['status' => 'archived', 'merged_into_student_id' => $student->id]);
        $merged->delete();
        $otherStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section'], [
            'first_name' => 'Remote',
            'middle_name' => null,
            'last_name' => 'Student',
        ]);

        $this->actingAs($registrar)->get(route('guardians.create'))
            ->assertOk()
            ->assertSee('Add a guardian')
            ->assertSee($student->student_number)
            ->assertDontSee($archived->student_number)
            ->assertDontSee($merged->student_number)
            ->assertDontSee($otherStudent->student_number);

        $this->actingAs($registrar)->post(route('guardians.store'), [
            'full_name' => '',
            'phone' => '',
            'student_id' => '',
            'relationship' => '',
        ])->assertSessionHasErrors(['full_name', 'phone', 'student_id', 'relationship']);

        $basePayload = [
            'full_name' => 'Invalid Phone Guardian',
            'phone' => '123',
            'alt_phone' => 'abc',
            'student_id' => $student->id,
            'relationship' => 'mother',
        ];

        $this->actingAs($registrar)->post(route('guardians.store'), $basePayload)
            ->assertSessionHasErrors(['phone', 'alt_phone']);

        $this->actingAs($registrar)->post(route('guardians.store'), [
            ...$basePayload,
            'phone' => '+251911111111',
            'alt_phone' => null,
            'preferred_channel' => 'carrier-pigeon',
        ])->assertSessionHasErrors('preferred_channel');

        foreach ([$archived->id, $merged->id, $otherStudent->id] as $ineligibleStudentId) {
            $this->actingAs($registrar)->post(route('guardians.store'), [
                ...$basePayload,
                'phone' => '+251911111112',
                'alt_phone' => null,
                'student_id' => $ineligibleStudentId,
            ])->assertSessionHasErrors('student_id');
        }

        $existing = Guardian::factory()->create(['phone' => '+251911000999']);

        $this->actingAs($registrar)->post(route('guardians.store'), [
            ...$basePayload,
            'full_name' => 'Duplicate Phone Guardian',
            'phone' => '+251 (911) 000-999',
            'alt_phone' => null,
        ])->assertSessionHasErrors('phone');

        $this->assertSame(1, Guardian::query()->where('phone', $existing->phone)->count());
        $this->assertDatabaseMissing('guardians', ['full_name' => 'Duplicate Phone Guardian']);

        $createResponse = $this->actingAs($registrar)->post(route('guardians.store'), [
            'full_name' => '  Newly Created Guardian  ',
            'phone' => '+251 (911) 000-111',
            'alt_phone' => '+251 922 000 222',
            'email' => 'created@example.test',
            'address' => '  Bole Road  ',
            'language' => ' en ',
            'phone_verified' => '1',
            'student_id' => $student->id,
            'relationship' => 'mother',
            'is_emergency' => '1',
        ]);

        $guardian = Guardian::query()->where('phone', '+251911000111')->firstOrFail();
        $createResponse->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');

        $this->assertSame('Newly Created Guardian', $guardian->full_name);
        $this->assertSame('+251922000222', $guardian->alt_phone);
        $this->assertSame('created@example.test', $guardian->email);
        $this->assertSame('Bole Road', $guardian->address);
        $this->assertSame('en', $guardian->language);
        $this->assertSame('sms', $guardian->preferred_channel);
        $this->assertNotNull($guardian->phone_verified_at);

        $firstPivot = DB::table('student_guardians')
            ->where('student_id', $student->id)
            ->where('guardian_id', $guardian->id)
            ->first();

        $this->assertNotNull($firstPivot);
        $this->assertSame('mother', $firstPivot->relationship);
        $this->assertTrue((bool) $firstPivot->is_primary);
        $this->assertTrue((bool) $firstPivot->is_emergency);

        $createdAudit = AuditLog::query()->where('action', 'guardian.created')->where('model_id', $guardian->id)->firstOrFail();
        $this->assertSame($school->id, $createdAudit->school_id);
        $this->assertSame($school->id, (int) ($createdAudit->new_values['school_id'] ?? 0));
        $this->assertTrue((bool) ($createdAudit->new_values['phone_verified'] ?? false));

        $linkedAudit = AuditLog::query()->where('action', 'guardian.linked')->where('model_id', $student->id)->latest('id')->firstOrFail();
        $this->assertSame($guardian->id, (int) ($linkedAudit->new_values['guardian_id'] ?? 0));
        $this->assertSame($school->id, $linkedAudit->school_id);

        $this->actingAs($registrar)->post(route('guardians.store'), [
            'full_name' => 'Second Guardian',
            'phone' => '+251 911 000 333',
            'preferred_channel' => 'both',
            'student_id' => $student->id,
            'relationship' => 'father',
            'is_primary' => '1',
        ])->assertRedirect();

        $second = Guardian::query()->where('phone', '+251911000333')->firstOrFail();
        $this->assertTrue((bool) DB::table('student_guardians')
            ->where('student_id', $student->id)
            ->where('guardian_id', $second->id)
            ->value('is_primary'));
        $this->assertFalse((bool) DB::table('student_guardians')
            ->where('student_id', $student->id)
            ->where('guardian_id', $guardian->id)
            ->value('is_primary'));

        $this->actingAs($registrar)->get(route('guardians.edit', $guardian))
            ->assertOk()
            ->assertSee('Newly Created Guardian')
            ->assertSee('+251911000111')
            ->assertSee('Bole Road');

        $samePhoneUpdate = $this->actingAs($registrar)->put(route('guardians.update', $guardian), [
            'full_name' => 'Updated Guardian',
            'phone' => '+251 (911) 000-111',
            'alt_phone' => '   ',
            'email' => '',
            'address' => '',
            'language' => '',
            'preferred_channel' => 'both',
        ]);

        $samePhoneUpdate->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');
        $this->assertSame('Guardian contact details updated.', session('success'));

        $guardian->refresh();
        $this->assertSame('Updated Guardian', $guardian->full_name);
        $this->assertSame('+251911000111', $guardian->phone);
        $this->assertNull($guardian->alt_phone);
        $this->assertNull($guardian->email);
        $this->assertNull($guardian->address);
        $this->assertNull($guardian->language);
        $this->assertSame('both', $guardian->preferred_channel);
        $this->assertNotNull($guardian->phone_verified_at);

        $samePhoneAudit = AuditLog::query()->where('action', 'guardian.updated')->latest('id')->firstOrFail();
        $this->assertFalse((bool) ($samePhoneAudit->new_values['phone_changed'] ?? true));
        $this->assertSame('Newly Created Guardian', $samePhoneAudit->old_values['full_name']);
        $this->assertSame('Updated Guardian', $samePhoneAudit->new_values['full_name']);
        $this->assertSame($school->id, $samePhoneAudit->school_id);

        $phoneChangeUpdate = $this->actingAs($registrar)->put(route('guardians.update', $guardian), [
            'full_name' => 'Updated Guardian',
            'phone' => '+251 (911) 000-444',
            'preferred_channel' => 'both',
        ]);

        $phoneChangeUpdate->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');
        $this->assertStringContainsString('verification was reset', (string) session('success'));

        $guardian->refresh();
        $this->assertSame('+251911000444', $guardian->phone);
        $this->assertNull($guardian->phone_verified_at);

        $phoneChangeAudit = AuditLog::query()->where('action', 'guardian.updated')->latest('id')->firstOrFail();
        $this->assertTrue((bool) ($phoneChangeAudit->new_values['phone_changed'] ?? false));
        $this->assertSame('+251911000111', $phoneChangeAudit->old_values['phone']);
        $this->assertSame('+251911000444', $phoneChangeAudit->new_values['phone']);
        $this->assertTrue((bool) ($phoneChangeAudit->old_values['phone_verified'] ?? false));
        $this->assertFalse((bool) ($phoneChangeAudit->new_values['phone_verified'] ?? true));
        $this->assertStringContainsString('verification reset', (string) $phoneChangeAudit->description);

        $this->actingAs($registrar)->put(route('guardians.update', $second), [
            'full_name' => 'Second Guardian',
            'phone' => '+251 (911) 000-444',
            'preferred_channel' => 'both',
        ])->assertSessionHasErrors('phone');
        $this->assertSame('+251911000333', $second->fresh()->phone);

        $this->actingAs($registrar)->put(route('guardians.update', $guardian), [
            'full_name' => 'Updated Guardian',
            'phone' => '123',
            'preferred_channel' => 'both',
        ])->assertSessionHasErrors('phone');
        $this->assertSame('+251911000444', $guardian->fresh()->phone);
    }

    public function test_guardian_phone_verification_can_be_set_removed_and_repeated_safely(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $guardian = Guardian::factory()->create(['phone' => '+251911200001']);
        $this->attachGuardian($student, $guardian);

        $this->actingAs($registrar)->post(route('guardians.verify', $guardian))
            ->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');
        $this->assertNotNull($guardian->fresh()->phone_verified_at);
        $verifiedAt = $guardian->fresh()->phone_verified_at->toDateTimeString();
        $this->assertSame(1, AuditLog::query()->where('action', 'guardian.phone_verified')->where('model_id', $guardian->id)->count());

        $this->actingAs($registrar)->post(route('guardians.verify', $guardian))
            ->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');
        $this->assertSame($verifiedAt, $guardian->fresh()->phone_verified_at->toDateTimeString());
        $this->assertSame(1, AuditLog::query()->where('action', 'guardian.phone_verified')->where('model_id', $guardian->id)->count());

        $this->actingAs($registrar)->get(route('guardians.show', $guardian))
            ->assertOk()
            ->assertSee('Remove verification')
            ->assertDontSee('Verify phone');

        $this->actingAs($registrar)->post(route('guardians.unverify', $guardian))
            ->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');
        $this->assertNull($guardian->fresh()->phone_verified_at);
        $this->assertSame(1, AuditLog::query()->where('action', 'guardian.phone_unverified')->where('model_id', $guardian->id)->count());

        $this->actingAs($registrar)->post(route('guardians.unverify', $guardian))
            ->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');
        $this->assertSame(1, AuditLog::query()->where('action', 'guardian.phone_unverified')->where('model_id', $guardian->id)->count());

        $this->actingAs($registrar)->get(route('guardians.show', $guardian))
            ->assertOk()
            ->assertSee('Verify phone')
            ->assertDontSee('Remove verification');
    }

    public function test_parent_portal_account_creation_is_unique_idempotent_and_blocked_for_archived_links(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $guardian = Guardian::factory()->verified()->create([
            'full_name' => 'Portal Parent',
            'phone' => '+251911300001',
            'email' => 'portal.parent@example.test',
        ]);
        $this->attachGuardian($student, $guardian);

        $digits = (string) preg_replace('/[^\d]/', '', $guardian->phone);
        User::factory()->forSchool($school)->create([
            'name' => 'Existing Username Collision',
            'username' => $digits,
            'email' => 'collision@example.test',
        ]);

        $userCount = User::query()->count();

        $response = $this->actingAs($registrar)->post(route('guardians.account', $guardian));
        $response->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');

        $this->assertSame($userCount + 1, User::query()->count());
        $guardian->refresh();
        $this->assertNotNull($guardian->user_id);

        $user = User::query()->findOrFail($guardian->user_id);
        $this->assertSame($school->id, $user->school_id);
        $this->assertSame($digits.'2', $user->username);
        $this->assertSame('portal.parent@example.test', $user->email);
        $this->assertSame('+251911300001', $user->phone);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasRole('parent'));
        $this->assertSame(
            $school->id,
            (int) $user->roles()->where('slug', 'parent')->firstOrFail()->pivot->school_id
        );

        $this->assertStringContainsString('Username: '.$digits.'2', (string) session('success'));
        $this->assertStringContainsString('Temporary password: Iems@', (string) session('success'));

        $audit = AuditLog::query()->where('action', 'guardian.account_created')->latest('id')->firstOrFail();
        $this->assertSame($guardian->id, $audit->model_id);
        $this->assertSame($school->id, $audit->school_id);
        $this->assertSame($user->id, (int) ($audit->new_values['user_id'] ?? 0));
        $this->assertSame($school->id, (int) ($audit->new_values['school_id'] ?? 0));

        $this->actingAs($registrar)->get(route('guardians.show', $guardian))
            ->assertOk()
            ->assertSee($user->username)
            ->assertDontSee('Create parent account');

        $this->actingAs($registrar)->post(route('guardians.account', $guardian))
            ->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('error', 'This guardian already has a portal account.');

        $this->assertSame($userCount + 1, User::query()->count());
        $this->assertSame($user->id, $guardian->fresh()->user_id);
        $this->assertSame(1, AuditLog::query()->where('action', 'guardian.account_created')->where('model_id', $guardian->id)->count());

        $archived = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $archived->delete();
        $archivedGuardian = Guardian::factory()->verified()->create([
            'full_name' => 'Archived Parent',
            'phone' => '+251911300002',
        ]);
        $this->attachGuardian($archived, $archivedGuardian);

        $this->actingAs($registrar)->get(route('guardians.show', $archivedGuardian))
            ->assertOk()
            ->assertSee('cannot be created while this guardian is only linked to archived or merged student records')
            ->assertDontSee('Create parent account');

        $this->actingAs($registrar)->post(route('guardians.account', $archivedGuardian))
            ->assertRedirect(route('guardians.show', $archivedGuardian))
            ->assertSessionHas('error', 'A portal account cannot be created while this guardian is only linked to archived or merged student records.');

        $this->assertNull($archivedGuardian->fresh()->user_id);
        $this->assertSame($userCount + 1, User::query()->count());
    }

    public function test_guardian_student_links_and_unlinks_enforce_active_student_rules_and_audit(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);
        $registrar = $this->userWithRole($school, 'registrar');

        $first = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'FirstLinked',
            'middle_name' => null,
            'last_name' => 'Student',
        ]);
        $second = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'SecondLinked',
            'middle_name' => null,
            'last_name' => 'Student',
        ]);
        $archived = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'ArchivedLinked',
            'middle_name' => null,
            'last_name' => 'Student',
        ]);
        $archived->delete();
        $merged = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'MergedLinked',
            'middle_name' => null,
            'last_name' => 'Student',
        ]);
        $merged->update(['status' => 'archived', 'merged_into_student_id' => $first->id]);
        $merged->delete();
        $remote = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);

        $guardian = Guardian::factory()->create([
            'full_name' => 'Linkable Guardian',
            'phone' => '+251911400001',
        ]);
        $otherGuardian = Guardian::factory()->create([
            'full_name' => 'Existing Primary Guardian',
            'phone' => '+251911400002',
        ]);
        $this->attachGuardian($first, $guardian, 'father');
        $this->attachGuardian($second, $otherGuardian, 'mother');

        $this->actingAs($registrar)->get(route('guardians.show', $guardian))
            ->assertOk()
            ->assertSee('FirstLinked Student')
            ->assertSee($second->student_number)
            ->assertDontSee($archived->student_number)
            ->assertDontSee($merged->student_number)
            ->assertDontSee($remote->student_number);

        $this->actingAs($registrar)->post(route('guardians.students.store', $guardian), [
            'student_id' => $second->id,
            'relationship' => 'aunt',
            'is_primary' => '1',
            'is_emergency' => '1',
        ])->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');

        $secondPivot = DB::table('student_guardians')
            ->where('student_id', $second->id)
            ->where('guardian_id', $guardian->id)
            ->first();

        $this->assertNotNull($secondPivot);
        $this->assertSame('aunt', $secondPivot->relationship);
        $this->assertTrue((bool) $secondPivot->is_primary);
        $this->assertTrue((bool) $secondPivot->is_emergency);
        $this->assertFalse((bool) DB::table('student_guardians')
            ->where('student_id', $second->id)
            ->where('guardian_id', $otherGuardian->id)
            ->value('is_primary'));

        $this->actingAs($registrar)->post(route('guardians.students.store', $guardian), [
            'student_id' => $second->id,
            'relationship' => 'aunt',
        ])->assertSessionHasErrors('student_id');
        $this->assertSame(1, DB::table('student_guardians')
            ->where('student_id', $second->id)
            ->where('guardian_id', $guardian->id)
            ->count());

        foreach ([$archived->id, $merged->id, $remote->id] as $ineligibleStudentId) {
            $this->actingAs($registrar)->post(route('guardians.students.store', $guardian), [
                'student_id' => $ineligibleStudentId,
                'relationship' => 'guardian',
            ])->assertSessionHasErrors('student_id');
        }

        $this->actingAs($registrar)->delete(route('guardians.students.destroy', [$guardian, $remote]))
            ->assertNotFound();
        $this->actingAs($registrar)->delete(route('guardians.students.destroy', [$guardian, $archived]))
            ->assertNotFound();
        $this->actingAs($registrar)->delete(route('guardians.students.destroy', [$guardian, $merged]))
            ->assertNotFound();

        $this->actingAs($registrar)->delete(route('guardians.students.destroy', [$guardian, $first]))
            ->assertRedirect(route('guardians.show', $guardian))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('student_guardians', [
            'student_id' => $first->id,
            'guardian_id' => $guardian->id,
        ]);
        $this->assertSame(1, AuditLog::query()->where('action', 'guardian.unlinked')->where('model_id', $first->id)->count());

        $this->actingAs($registrar)->delete(route('guardians.students.destroy', [$guardian, $first]))
            ->assertNotFound();

        $this->actingAs($registrar)->delete(route('guardians.students.destroy', [$guardian, $second]))
            ->assertRedirect(route('guardians.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('student_guardians', [
            'student_id' => $second->id,
            'guardian_id' => $guardian->id,
        ]);
        $this->assertSame(2, AuditLog::query()->where('action', 'guardian.unlinked')->where('model_id', $second->id)->count() + AuditLog::query()->where('action', 'guardian.unlinked')->where('model_id', $first->id)->count());
        $this->assertNotNull(Guardian::query()->find($guardian->id));

        $this->actingAs($registrar)->get(route('guardians.show', $guardian))->assertNotFound();
    }

    public function test_archived_and_merged_student_links_are_review_only_on_guardian_profiles(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');
        $target = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'MergeTarget',
            'middle_name' => null,
            'last_name' => 'Review',
        ]);
        $archived = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'ArchivedReview',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $archived->delete();
        $merged = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'MergedReview',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $merged->update(['status' => 'archived', 'merged_into_student_id' => $target->id]);
        $merged->delete();

        $archivedGuardian = Guardian::factory()->verified()->create([
            'full_name' => 'Archived Review Guardian',
            'phone' => '+251911500001',
        ]);
        $mergedGuardian = Guardian::factory()->create([
            'full_name' => 'Merged Review Guardian',
            'phone' => '+251911500002',
        ]);
        $this->attachGuardian($archived, $archivedGuardian);
        $this->attachGuardian($merged, $mergedGuardian);

        $this->actingAs($registrar)->get(route('guardians.index', ['link_state' => 'archived']))
            ->assertOk()
            ->assertSee('Archived Review Guardian')
            ->assertSee('Merged Review Guardian')
            ->assertSee('Archived / merged links only');

        $archivedPage = $this->actingAs($registrar)->get(route('guardians.show', $archivedGuardian));
        $archivedPage->assertOk()
            ->assertSee('ArchivedReview Learner')
            ->assertSee('Archived')
            ->assertSee('Historical link')
            ->assertSee('cannot be created while this guardian is only linked to archived or merged student records')
            ->assertDontSee('Create parent account')
            ->assertDontSee('Unlink</button>', false);

        $this->actingAs($registrar)->post(route('guardians.account', $archivedGuardian))
            ->assertRedirect(route('guardians.show', $archivedGuardian))
            ->assertSessionHas('error');
        $this->assertNull($archivedGuardian->fresh()->user_id);

        $this->actingAs($registrar)->delete(route('guardians.students.destroy', [$archivedGuardian, $archived]))
            ->assertNotFound();
        $this->assertDatabaseHas('student_guardians', [
            'student_id' => $archived->id,
            'guardian_id' => $archivedGuardian->id,
        ]);

        $mergedPage = $this->actingAs($registrar)->get(route('guardians.show', $mergedGuardian));
        $mergedPage->assertOk()
            ->assertSee('MergedReview Learner')
            ->assertSee('Merged')
            ->assertSee('Into '.$target->student_number)
            ->assertSee('Historical link')
            ->assertDontSee('Create parent account')
            ->assertDontSee('Unlink</button>', false);

        $this->actingAs($registrar)->post(route('guardians.account', $mergedGuardian))
            ->assertRedirect(route('guardians.show', $mergedGuardian))
            ->assertSessionHas('error');
        $this->assertNull($mergedGuardian->fresh()->user_id);

        $this->actingAs($registrar)->delete(route('guardians.students.destroy', [$mergedGuardian, $merged]))
            ->assertNotFound();
        $this->assertDatabaseHas('student_guardians', [
            'student_id' => $merged->id,
            'guardian_id' => $mergedGuardian->id,
        ]);
    }

    private function attachGuardian(
        Student $student,
        Guardian $guardian,
        string $relationship = 'guardian',
        bool $isPrimary = true,
        bool $isEmergency = false,
    ): void {
        $student->guardians()->attach($guardian->id, [
            'relationship' => $relationship,
            'is_primary' => $isPrimary,
            'is_emergency' => $isEmergency,
        ]);
    }
}
