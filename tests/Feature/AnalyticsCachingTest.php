<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\School;
use App\Services\Analytics\AnalyticsSummaryService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AnalyticsCachingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_analytics_dashboard_caches_aggregates_and_refresh_recomputes(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');

        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'CACHE-001']);
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'CACHE-002']);

        $first = $this->actingAs($admin)->get(route('analytics.index'))->assertOk();
        $first->assertViewHas('cached', false)
            ->assertViewHas('cacheTtl', 300)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 2)
            ->assertSee('Computed live at')
            ->assertSee('Refresh now');

        $service = app(AnalyticsSummaryService::class);
        $versionBefore = $service->version($school->id);

        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'CACHE-003']);

        $this->assertNotSame($versionBefore, $service->version($school->id), 'A write should bump the analytics cache version.');

        $second = $this->actingAs($admin)->get(route('analytics.index'))->assertOk();
        $second->assertViewHas('cached', false)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 3)
            ->assertSee('Computed live at');

        $third = $this->actingAs($admin)->get(route('analytics.index'))->assertOk();
        $third->assertViewHas('cached', true)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 3)
            ->assertSee('Cached result computed');

        $fourth = $this->actingAs($admin)->get(route('analytics.index', ['refresh' => 1]))->assertOk();
        $fourth->assertViewHas('cached', false)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 3)
            ->assertSee('Computed live at');

        $key = $service->cacheKey($school->id, $structure['year']->fresh());
        $this->assertTrue(Cache::has($key));
        $this->assertSame(300, config('analytics.cache_ttl'));
    }

    public function test_analytics_cache_ttl_zero_disables_caching(): void
    {
        config(['analytics.cache_ttl' => 0]);

        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');

        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'NOCACHE-001']);

        $first = $this->actingAs($admin)->get(route('analytics.index'))->assertOk();
        $first->assertViewHas('cached', false)
            ->assertViewHas('cacheTtl', 0)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 1)
            ->assertSee('analytics caching is disabled')
            ->assertDontSee('Refresh now');

        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'NOCACHE-002']);

        $second = $this->actingAs($admin)->get(route('analytics.index'))->assertOk();
        $second->assertViewHas('cached', false)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 2);

        $key = app(AnalyticsSummaryService::class)->cacheKey($school->id, $structure['year']->fresh());
        $this->assertFalse(Cache::has($key));
    }

    public function test_analytics_cache_is_scoped_per_school_and_year(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create();
        $dataA = $this->academicSetup($schoolA);
        $adminA = $this->userWithRole($schoolA, 'school_admin');
        $this->enrolledStudent($schoolA, $dataA['year'], $dataA['grade'], $dataA['section'], ['student_number' => 'SCOPE-A1']);
        $this->enrolledStudent($schoolA, $dataA['year'], $dataA['grade'], $dataA['section'], ['student_number' => 'SCOPE-A2']);

        $schoolB = School::factory()->create();
        $dataB = $this->academicSetup($schoolB);
        $adminB = $this->userWithRole($schoolB, 'school_admin');
        $this->enrolledStudent($schoolB, $dataB['year'], $dataB['grade'], $dataB['section'], ['student_number' => 'SCOPE-B1']);

        $responseA = $this->actingAs($adminA)->get(route('analytics.index'))->assertOk();
        $responseA->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 2);

        $responseB = $this->actingAs($adminB)->get(route('analytics.index'))->assertOk();
        $responseB->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 1);

        $oldYear = AcademicYear::factory()->create([
            'school_id' => $schoolA->id,
            'name' => 'Historical 2030/2031',
            'start_date' => '2030-09-01',
            'end_date' => '2031-06-30',
            'is_current' => false,
            'status' => 'active',
        ]);

        $responseOld = $this->actingAs($adminA)->get(route('analytics.index', ['academic_year_id' => $oldYear->id]))->assertOk();
        $responseOld->assertViewHas('cached', false)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 0);

        $service = app(AnalyticsSummaryService::class);
        $this->assertNotSame(
            $service->cacheKey($schoolA->id, $dataA['year']->fresh()),
            $service->cacheKey($schoolB->id, $dataB['year']->fresh()),
        );
        $this->assertNotSame(
            $service->cacheKey($schoolA->id, $dataA['year']->fresh()),
            $service->cacheKey($schoolA->id, $oldYear->fresh()),
        );
    }

    public function test_analytics_cache_invalidation_is_scoped_to_the_written_school(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create();
        $dataA = $this->academicSetup($schoolA);
        $adminA = $this->userWithRole($schoolA, 'school_admin');
        $this->enrolledStudent($schoolA, $dataA['year'], $dataA['grade'], $dataA['section'], ['student_number' => 'SCOPE-W1']);

        $schoolB = School::factory()->create();
        $dataB = $this->academicSetup($schoolB);
        $adminB = $this->userWithRole($schoolB, 'school_admin');
        $this->enrolledStudent($schoolB, $dataB['year'], $dataB['grade'], $dataB['section'], ['student_number' => 'SCOPE-W2']);

        $this->actingAs($adminA)->get(route('analytics.index'))
            ->assertOk()
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 1);

        $this->actingAs($adminB)->get(route('analytics.index'))
            ->assertOk()
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 1);

        $this->actingAs($adminB)->get(route('analytics.index'))
            ->assertOk()
            ->assertViewHas('cached', true);

        $this->enrolledStudent($schoolA, $dataA['year'], $dataA['grade'], $dataA['section'], ['student_number' => 'SCOPE-W3']);

        $this->actingAs($adminA)->get(route('analytics.index'))
            ->assertOk()
            ->assertViewHas('cached', false)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 2);

        $this->actingAs($adminB)->get(route('analytics.index'))
            ->assertOk()
            ->assertViewHas('cached', true)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 1);
    }

    public function test_analytics_permission_denial_does_not_populate_cache(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $teacher = $this->userWithRole($school, 'teacher');
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'DENY-001']);

        $this->actingAs($teacher)->get(route('analytics.index'))->assertForbidden();

        $key = app(AnalyticsSummaryService::class)->cacheKey($school->id, $structure['year']->fresh());
        $this->assertFalse(Cache::has($key));
    }
}
