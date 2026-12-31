<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\GradingRule;
use App\Models\GradingScale;
use App\Models\PromotionRecord;
use App\Models\School;
use App\Models\Subject;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CertificatePromotionTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    protected function promotionFixture(): array
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Sunrise Academy', 'code' => 'SUN']);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $nextGrade = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Hanna',
            'middle_name' => null,
            'last_name' => 'Tesfaye',
            'student_number' => 'PROM-001',
            'gender' => 'female',
        ]);

        $scale = GradingScale::query()->create([
            'school_id' => $school->id,
            'name' => 'Default scale',
            'is_default' => true,
        ]);
        GradingRule::query()->create([
            'grading_scale_id' => $scale->id,
            'min_score' => 0,
            'max_score' => 100,
            'grade' => 'C',
            'grade_point' => 2,
            'remark' => 'Satisfactory',
        ]);

        $english = Subject::factory()->forGrade($structure['grade'])->create([
            'name' => 'English',
        ]);

        foreach ([[$structure['subject'], 80], [$english, 60]] as [$subject, $marks]) {
            $exam = Exam::factory()->published()->create([
                'school_id' => $school->id,
                'academic_year_id' => $structure['year']->id,
                'academic_term_id' => $structure['term']->id,
                'grade_level_id' => $structure['grade']->id,
                'section_id' => $structure['section']->id,
                'subject_id' => $subject->id,
                'max_marks' => 100,
            ]);

            ExamMark::factory()->create([
                'exam_id' => $exam->id,
                'school_id' => $school->id,
                'student_id' => $student->id,
                'marks_obtained' => $marks,
            ]);
        }

        return ['school' => $school, 'admin' => $admin, 'nextGrade' => $nextGrade, 'student' => $student, ...$structure];
    }

    protected function recordPromotion(array $fixture, string $decision = 'promote'): PromotionRecord
    {
        return PromotionRecord::query()->create([
            'school_id' => $fixture['school']->id,
            'student_id' => $fixture['student']->id,
            'academic_year_id' => $fixture['year']->id,
            'from_grade_level_id' => $fixture['grade']->id,
            'to_grade_level_id' => $decision === 'promote' ? $fixture['nextGrade']->id : $fixture['grade']->id,
            'decision' => $decision,
            'average' => 70,
            'attendance_rate' => 96,
            'criteria_snapshot' => ['min_average' => 50, 'min_attendance' => 75],
            'decided_at' => now(),
        ]);
    }

    public function test_school_can_generate_promotion_certificate_from_recorded_decision_and_published_results(): void
    {
        $fixture = $this->promotionFixture();
        $this->recordPromotion($fixture);

        $this->actingAs($fixture['admin'])
            ->get(route('promotion.index', ['academic_year_id' => $fixture['year']->id]))
            ->assertOk()
            ->assertSee('Promotion certificates')
            ->assertSee(route('certificates.promotion.store', $fixture['student']), false);

        $this->actingAs($fixture['admin'])
            ->post(route('certificates.promotion.store', $fixture['student']), [
                'academic_year_id' => $fixture['year']->id,
            ])
            ->assertRedirect();

        $certificate = Certificate::query()->firstOrFail();

        $this->assertSame($fixture['school']->id, $certificate->school_id);
        $this->assertSame($fixture['student']->id, $certificate->student_id);
        $this->assertSame($fixture['year']->id, $certificate->academic_year_id);
        $this->assertSame('promotion', $certificate->type);
        $this->assertSame('Certificate of Promotion', $certificate->title);
        $this->assertSame('Hanna Tesfaye', $certificate->meta['student_name']);
        $this->assertSame('Grade 9', $certificate->meta['from_grade_name']);
        $this->assertSame('Grade 10', $certificate->meta['to_grade_name']);
        $this->assertSame(70.0, (float) $certificate->meta['average']);
        $this->assertSame('C', $certificate->meta['overall_grade']);
        $this->assertCount(2, $certificate->meta['subjects']);

        $subjects = collect($certificate->meta['subjects'])->keyBy('subject_name');
        $this->assertSame(80.0, (float) $subjects['Mathematics']['obtained']);
        $this->assertSame(60.0, (float) $subjects['English']['obtained']);
        $this->assertSame('English', $certificate->meta['subjects'][0]['subject_name']);

        $this->actingAs($fixture['admin'])
            ->get(route('certificates.show', $certificate))
            ->assertOk()
            ->assertSee('Hanna Tesfaye')
            ->assertSee('promoted from')
            ->assertSee('Grade 9')
            ->assertSee('Grade 10')
            ->assertSee('English')
            ->assertSee('Mathematics')
            ->assertSee('70.00')
            ->assertSee($certificate->verification_number);

        $pdf = $this->actingAs($fixture['admin'])->get(route('certificates.pdf', $certificate));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $this->actingAs($fixture['admin'])
            ->post(route('certificates.promotion.store', $fixture['student']), [
                'academic_year_id' => $fixture['year']->id,
            ])
            ->assertRedirect(route('certificates.show', $certificate))
            ->assertSessionHas('success');

        $this->assertSame(1, Certificate::query()->count());

        auth()->logout();

        $this->get(route('public.verify', $certificate->verification_number))
            ->assertOk()
            ->assertSee('Hanna Tesfaye')
            ->assertSee('Grade 10')
            ->assertSee('70.00');
    }

    public function test_manual_certificate_issue_auto_populates_promotion_and_requires_a_promoted_decision(): void
    {
        $fixture = $this->promotionFixture();

        $this->actingAs($fixture['admin'])
            ->post(route('certificates.store'), [
                'student_id' => $fixture['student']->id,
                'type' => 'promotion',
                'academic_year_id' => $fixture['year']->id,
            ])
            ->assertSessionHasErrors('academic_year_id');

        $this->assertSame(0, Certificate::query()->count());

        $this->recordPromotion($fixture);

        $this->actingAs($fixture['admin'])
            ->post(route('certificates.store'), [
                'student_id' => $fixture['student']->id,
                'type' => 'promotion',
                'remarks' => 'Promoted after the annual examination.',
            ])
            ->assertRedirect();

        $certificate = Certificate::query()->firstOrFail();
        $this->assertSame($fixture['year']->id, $certificate->academic_year_id);
        $this->assertSame('Promoted after the annual examination.', $certificate->meta['remarks']);
        $this->assertSame('Grade 10', $certificate->meta['to_grade_name']);
        $this->assertCount(2, $certificate->meta['subjects']);

        $otherSchool = School::factory()->create();
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->actingAs($otherAdmin)
            ->get(route('certificates.show', $certificate))
            ->assertNotFound();

        $this->actingAs($otherAdmin)
            ->get(route('certificates.pdf', $certificate))
            ->assertNotFound();
    }

    public function test_bulk_promotion_certificates_skip_repeat_and_existing_records(): void
    {
        $fixture = $this->promotionFixture();

        $repeating = $this->enrolledStudent($fixture['school'], $fixture['year'], $fixture['grade'], $fixture['section'], [
            'first_name' => 'Dawit',
            'last_name' => 'Mekonnen',
            'student_number' => 'PROM-002',
        ]);

        $this->recordPromotion($fixture);
        PromotionRecord::query()->create([
            'school_id' => $fixture['school']->id,
            'student_id' => $repeating->id,
            'academic_year_id' => $fixture['year']->id,
            'from_grade_level_id' => $fixture['grade']->id,
            'to_grade_level_id' => $fixture['grade']->id,
            'decision' => 'repeat',
            'average' => 40,
            'attendance_rate' => 100,
            'criteria_snapshot' => ['min_average' => 50, 'min_attendance' => 75],
            'decided_at' => now(),
        ]);

        $this->actingAs($fixture['admin'])
            ->post(route('certificates.promotion.bulk'), [
                'academic_year_id' => $fixture['year']->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, Certificate::query()->count());
        $this->assertDatabaseHas('certificates', [
            'student_id' => $fixture['student']->id,
            'type' => 'promotion',
        ]);
        $this->assertDatabaseMissing('certificates', [
            'student_id' => $repeating->id,
            'type' => 'promotion',
        ]);

        $this->actingAs($fixture['admin'])
            ->post(route('certificates.promotion.bulk'), [
                'academic_year_id' => $fixture['year']->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, Certificate::query()->count());
    }
}
