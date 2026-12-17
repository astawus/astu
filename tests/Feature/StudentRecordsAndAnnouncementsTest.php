<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StudentRecordsAndAnnouncementsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_student_archive_soft_deletes_student_and_suspends_portal_account(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Archivable',
            'last_name' => 'Student',
        ]);
        $portalUser = $this->studentUser($school, $student);
        $admin = $this->userWithRole($school, 'school_admin');
        $registrar = $this->userWithRole($school, 'registrar');
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        // Registrar can view students but cannot archive them.
        $this->actingAs($registrar)
            ->delete(route('students.archive', $student))
            ->assertForbidden();
        $this->assertSame('active', $student->fresh()->status);
        $this->assertSame('active', $portalUser->fresh()->status);

        $this->actingAs($admin)
            ->get(route('students.index'))
            ->assertOk()
            ->assertSee('Archivable');

        $this->actingAs($admin)
            ->delete(route('students.archive', $student))
            ->assertRedirect(route('students.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('students', ['id' => $student->id]);
        $archived = Student::withoutGlobalScopes()->withTrashed()->findOrFail($student->id);
        $this->assertSame('archived', $archived->status);
        $this->assertSame('suspended', $portalUser->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'student.archived')->exists());

        // Archived students no longer appear in the active list.
        $this->actingAs($admin)
            ->get(route('students.index'))
            ->assertOk()
            ->assertDontSee('Archivable');

        // Cross-school archive is not reachable.
        $otherStudent = Student::factory()->forSchool($otherSchool)->create(['first_name' => 'OtherSchool']);
        $this->actingAs($admin)
            ->delete(route('students.archive', $otherStudent))
            ->assertNotFound();
        $this->assertSame('active', Student::withoutGlobalScopes()->findOrFail($otherStudent->id)->status);
    }

    public function test_student_csv_import_and_export_with_validation_and_tenant_boundaries(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $year = $structure['year'];
        $grade = $structure['grade'];
        $section = $structure['section'];

        $admin = $this->userWithRole($school, 'school_admin');
        $registrar = $this->userWithRole($school, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');

        $existing = $this->enrolledStudent($school, $year, $grade, $section, [
            'first_name' => 'Existing',
            'last_name' => 'Learner',
            'student_number' => 'EXP-0001',
        ]);
        Student::factory()->forSchool($otherSchool)->create([
            'first_name' => 'OtherSchool',
            'last_name' => 'Hidden',
            'student_number' => 'OTH-0001',
        ]);
        $otherYear = AcademicYear::factory()->create(['school_id' => $otherSchool->id]);

        // Only roles with the export/import permissions may use these endpoints.
        $this->actingAs($teacher)->get(route('students.export'))->assertForbidden();
        $this->actingAs($teacher)
            ->post(route('students.import'), ['academic_year_id' => $year->id])
            ->assertForbidden();

        // Missing file and cross-school academic year fail validation.
        $this->actingAs($registrar)
            ->post(route('students.import'), ['academic_year_id' => $year->id])
            ->assertSessionHasErrors('file');

        $validCsv = "first_name,middle_name,last_name,gender,date_of_birth,grade,section,guardian_name,guardian_phone,guardian_relationship\n"
            ."Imported,Test,Learner,female,2011-04-12,{$grade->name},{$section->name},Guardian Imported,+251911555666,mother\n";

        $this->actingAs($registrar)
            ->post(route('students.import'), [
                'academic_year_id' => $otherYear->id,
                'file' => UploadedFile::fake()->createWithContent('students.csv', $validCsv),
            ])
            ->assertSessionHasErrors('academic_year_id');

        // CSV missing required columns is rejected with an error flash.
        $this->actingAs($registrar)
            ->post(route('students.import'), [
                'academic_year_id' => $year->id,
                'file' => UploadedFile::fake()->createWithContent('students.csv', "first_name,last_name\nOnly,Name\n"),
            ])
            ->assertSessionHas('error');
        $this->assertSame(0, Student::withoutGlobalScopes()->where('first_name', 'Imported')->count());

        // Import one valid row and one row with an unknown grade.
        $mixedCsv = $validCsv
            ."Badrow,Middle,Learner,male,2011-04-12,Grade 99,{$section->name},,,\n";

        $this->actingAs($registrar)
            ->post(route('students.import'), [
                'academic_year_id' => $year->id,
                'file' => UploadedFile::fake()->createWithContent('students.csv', $mixedCsv),
            ])
            ->assertRedirect(route('students.index'))
            ->assertSessionHas('warning');

        $warning = (string) session('warning');
        $this->assertStringContainsString('1 student(s) imported.', $warning);
        $this->assertStringContainsString('1 row(s) failed.', $warning);

        $imported = Student::withoutGlobalScopes()->where('first_name', 'Imported')->firstOrFail();
        $this->assertSame($school->id, $imported->school_id);
        $this->assertSame('active', $imported->status);
        $this->assertNotEmpty($imported->student_number);

        $enrollment = StudentEnrollment::withoutGlobalScopes()
            ->where('student_id', $imported->id)
            ->where('status', 'active')
            ->firstOrFail();
        $this->assertSame($year->id, $enrollment->academic_year_id);
        $this->assertSame($grade->id, $enrollment->grade_level_id);
        $this->assertSame($section->id, $enrollment->section_id);

        $guardian = $imported->guardians()->where('phone', '+251911555666')->firstOrFail();
        $this->assertSame('Guardian Imported', $guardian->full_name);
        $this->assertTrue((bool) $guardian->pivot->is_primary);

        $this->assertTrue(AuditLog::query()
            ->where('action', 'student.admitted')
            ->where('model_id', $imported->id)
            ->exists());
        $this->assertSame(0, Student::withoutGlobalScopes()->where('first_name', 'Badrow')->count());

        // Export returns this school's students as CSV.
        $export = $this->actingAs($registrar)->get(route('students.export'));
        $export->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $export->headers->get('content-type')));
        $csv = $export->streamedContent();

        $this->assertStringContainsString('Student ID', $csv);
        $this->assertStringContainsString('EXP-0001', $csv);
        $this->assertStringContainsString('Existing', $csv);
        $this->assertStringContainsString('Imported', $csv);
        $this->assertStringNotContainsString('OTH-0001', $csv);

        // Grade filter excludes students from other grades.
        $otherGrade = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);
        $filtered = $this->actingAs($registrar)->get(route('students.export', ['grade_level_id' => $otherGrade->id]));
        $filtered->assertOk();
        $filteredCsv = $filtered->streamedContent();
        $this->assertStringContainsString('Student ID', $filteredCsv);
        $this->assertStringNotContainsString('EXP-0001', $filteredCsv);
        $this->assertStringNotContainsString('Imported', $filteredCsv);

        // An admin without the export permission? School admin has wildcard; verify registrar-only is not tenant leak by other school registrar.
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');
        $otherExport = $this->actingAs($otherRegistrar)->get(route('students.export'));
        $otherExport->assertOk();
        $otherCsv = $otherExport->streamedContent();
        $this->assertStringContainsString('OTH-0001', $otherCsv);
        $this->assertStringNotContainsString('EXP-0001', $otherCsv);
    }

    public function test_announcements_crud_audience_visibility_and_public_site_display(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Announcement Academy']);
        $otherSchool = School::factory()->create();

        $admin = $this->userWithRole($school, 'school_admin');
        $teacher = $this->userWithRole($school, 'teacher');
        $student = $this->userWithRole($school, 'student');

        $this->actingAs($student)->get(route('announcements.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('announcements.index'))->assertOk();

        // Validation.
        $this->actingAs($admin)
            ->post(route('announcements.store'), [
                'title' => '',
                'body' => '',
                'audience' => 'aliens',
                'publish_at' => '2026-01-10 10:00:00',
                'expires_at' => '2026-01-01 10:00:00',
            ])
            ->assertSessionHasErrors(['title', 'body', 'audience', 'expires_at']);

        // Public published announcement.
        $this->actingAs($admin)
            ->post(route('announcements.store'), [
                'title' => 'PUBLIC-NOTICE-UNIQUE',
                'body' => 'Annual sports day will be held on Friday.',
                'audience' => 'public',
                'is_published' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $public = Announcement::withoutGlobalScopes()->where('title', 'PUBLIC-NOTICE-UNIQUE')->firstOrFail();
        $this->assertSame($school->id, $public->school_id);
        $this->assertSame($admin->id, $public->created_by);
        $this->assertTrue($public->is_published);
        $this->assertNotNull($public->publish_at);
        $this->assertTrue(AuditLog::query()->where('action', 'announcement.created')->exists());

        // Staff-only notice and a draft are not visible publicly.
        $this->actingAs($teacher)
            ->post(route('announcements.store'), [
                'title' => 'STAFF-ONLY-NOTICE',
                'body' => 'Staff meeting at 4pm.',
                'audience' => 'staff',
                'is_published' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame($teacher->id, Announcement::withoutGlobalScopes()->where('title', 'STAFF-ONLY-NOTICE')->firstOrFail()->created_by);

        $this->actingAs($admin)
            ->post(route('announcements.store'), [
                'title' => 'DRAFT-NOTICE',
                'body' => 'Not published yet.',
                'audience' => 'public',
                'is_published' => 0,
            ])
            ->assertRedirect();
        $this->assertFalse((bool) Announcement::withoutGlobalScopes()->where('title', 'DRAFT-NOTICE')->firstOrFail()->is_published);

        // Expired public announcement is filtered from the public page.
        $this->actingAs($admin)
            ->post(route('announcements.store'), [
                'title' => 'EXPIRED-PUBLIC-NOTICE',
                'body' => 'This event has already passed.',
                'audience' => 'public',
                'publish_at' => now()->subDays(3)->toDateTimeString(),
                'expires_at' => now()->subDay()->toDateTimeString(),
                'is_published' => 1,
            ])
            ->assertRedirect();

        $this->app['auth']->logout();

        $this->get(route('public.school', $school))
            ->assertOk()
            ->assertSee('PUBLIC-NOTICE-UNIQUE')
            ->assertDontSee('STAFF-ONLY-NOTICE')
            ->assertDontSee('DRAFT-NOTICE')
            ->assertDontSee('EXPIRED-PUBLIC-NOTICE');

        // Update the public announcement.
        $this->actingAs($admin)
            ->put(route('announcements.update', $public), [
                'title' => 'PUBLIC-NOTICE-UPDATED',
                'body' => 'Updated sports day details.',
                'audience' => 'public',
                'is_published' => 1,
                'publish_at' => now()->subHour()->toDateTimeString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $public->refresh();
        $this->assertSame('PUBLIC-NOTICE-UPDATED', $public->title);
        $this->assertSame('Updated sports day details.', $public->body);
        $this->assertTrue(AuditLog::query()->where('action', 'announcement.updated')->exists());

        // Index search by audience.
        $this->actingAs($admin)
            ->get(route('announcements.index', ['audience' => 'staff']))
            ->assertOk()
            ->assertSee('STAFF-ONLY-NOTICE')
            ->assertDontSee('PUBLIC-NOTICE-UPDATED');

        // Another school cannot see, update or delete this school's announcements.
        $otherAnnouncement = Announcement::query()->create([
            'school_id' => $otherSchool->id,
            'title' => 'OTHER-SCHOOL-NOTICE',
            'body' => 'Belongs to another school',
            'audience' => 'public',
            'is_published' => true,
            'publish_at' => now(),
        ]);
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->actingAs($admin)->get(route('announcements.index'))->assertOk()->assertDontSee('OTHER-SCHOOL-NOTICE');
        $this->actingAs($admin)
            ->put(route('announcements.update', $otherAnnouncement), [
                'title' => 'Hijacked',
                'body' => 'Hijacked',
                'audience' => 'public',
                'is_published' => 1,
            ])
            ->assertNotFound();
        $this->actingAs($admin)
            ->delete(route('announcements.destroy', $otherAnnouncement))
            ->assertNotFound();
        $this->assertSame('OTHER-SCHOOL-NOTICE', Announcement::withoutGlobalScopes()->findOrFail($otherAnnouncement->id)->title);

        // Public site shows the updated notice and not the other school's.
        $this->app['auth']->logout();
        $this->get(route('public.school', $school))
            ->assertOk()
            ->assertSee('PUBLIC-NOTICE-UPDATED')
            ->assertDontSee('OTHER-SCHOOL-NOTICE');

        // Delete the updated notice.
        $this->actingAs($admin)
            ->delete(route('announcements.destroy', $public))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull(Announcement::withoutGlobalScopes()->find($public->id));
        $this->assertTrue(AuditLog::query()->where('action', 'announcement.deleted')->exists());

        $this->app['auth']->logout();
        $this->get(route('public.school', $school))
            ->assertOk()
            ->assertDontSee('PUBLIC-NOTICE-UPDATED');
    }
}
