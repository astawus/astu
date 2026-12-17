<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_administrator_only_sees_students_of_their_own_school(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create(['name' => 'Alpha School']);
        $schoolB = School::factory()->create(['name' => 'Beta School']);

        $adminA = $this->userWithRole($schoolA, 'school_admin');
        $studentA = Student::factory()->forSchool($schoolA)->create(['first_name' => 'Alem', 'last_name' => 'Tesfaye']);
        $studentB = Student::factory()->forSchool($schoolB)->create(['first_name' => 'Bontu', 'last_name' => 'Girma']);

        $this->actingAs($adminA)
            ->get(route('students.index'))
            ->assertOk()
            ->assertSee($studentA->student_number)
            ->assertDontSee($studentB->student_number);
    }

    public function test_a_school_administrator_cannot_open_a_student_from_another_school(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create();
        $schoolB = School::factory()->create();

        $adminA = $this->userWithRole($schoolA, 'school_admin');
        $studentB = Student::factory()->forSchool($schoolB)->create();

        $this->actingAs($adminA)
            ->get(route('students.show', $studentB))
            ->assertNotFound();
    }

    public function test_platform_administrator_can_scope_dashboard_context_to_one_school(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create();
        $schoolB = School::factory()->create();

        $platformAdmin = $this->platformAdmin();
        $studentA = Student::factory()->forSchool($schoolA)->create();
        $studentB = Student::factory()->forSchool($schoolB)->create();

        $this->actingAs($platformAdmin)
            ->withSession(['active_school_id' => $schoolB->id])
            ->get(route('students.index'))
            ->assertOk()
            ->assertSee($studentB->student_number)
            ->assertDontSee($studentA->student_number);
    }

    public function test_finance_records_are_not_visible_across_schools(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create();
        $schoolB = School::factory()->create();

        $adminA = $this->userWithRole($schoolA, 'school_admin');
        $studentB = Student::factory()->forSchool($schoolB)->create();
        $invoiceB = Invoice::factory()->create([
            'school_id' => $schoolB->id,
            'student_id' => $studentB->id,
            'invoice_number' => 'INV-BETA-001',
        ]);

        $this->actingAs($adminA)->get(route('finance.invoices.index'))
            ->assertOk()
            ->assertDontSee('INV-BETA-001');

        $this->actingAs($adminA)->get(route('finance.invoices.show', $invoiceB))
            ->assertNotFound();
    }
}
