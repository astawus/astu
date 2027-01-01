<?php

namespace Tests\Feature;

use App\Models\School;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StudentIdCardPdfTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_student_id_card_and_pdf_respect_permissions_and_tenant_boundaries(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create([
            'name' => 'Bright Future Academy',
            'telephone' => '+251911000222',
        ]);
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Liya',
            'middle_name' => null,
            'last_name' => 'Bekele',
            'student_number' => 'BFA-2026-0042',
            'gender' => 'female',
            'date_of_birth' => '2011-04-08',
        ]);
        $otherStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);

        $registrar = $this->userWithRole($school, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');
        $hrOfficer = $this->userWithRole($school, 'hr_officer');
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');

        $this->actingAs($registrar)
            ->get(route('students.id-card', $student))
            ->assertOk()
            ->assertSee('Liya Bekele')
            ->assertSee('BFA-2026-0042')
            ->assertSee('Download PDF');

        $pdf = $this->actingAs($registrar)->get(route('students.id-card.pdf', $student));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('student-id-BFA-2026-0042.pdf', (string) $pdf->headers->get('content-disposition'));

        $this->actingAs($teacher)
            ->get(route('students.id-card.pdf', $student))
            ->assertOk();

        $this->actingAs($hrOfficer)
            ->get(route('students.id-card', $student))
            ->assertForbidden();

        $this->actingAs($hrOfficer)
            ->get(route('students.id-card.pdf', $student))
            ->assertForbidden();

        $this->actingAs($registrar)
            ->get(route('students.id-card.pdf', $otherStudent))
            ->assertNotFound();

        $this->actingAs($otherRegistrar)
            ->get(route('students.id-card.pdf', $student))
            ->assertNotFound();
    }
}
