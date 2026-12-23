<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\School;
use App\Services\Analytics\AnalyticsSummaryService;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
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

        $this->swappingCache($this->databaseCache('analytics_test_'), function () use ($admin): void {
            $this->actingAs($admin)->get(route('analytics.index'))
                ->assertOk()
                ->assertViewHas('cached', false)
                ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 3);

            $this->actingAs($admin)->get(route('analytics.index'))
                ->assertOk()
                ->assertViewHas('cached', true)
                ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 3);
        });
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

        $reports = $this->actingAs($admin)->get(route('reports.index'))->assertOk();
        $reports->assertViewHas('cached', false)
            ->assertViewHas('cacheTtl', 0)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('total') === 2)
            ->assertSee('report caching is disabled')
            ->assertDontSee('Refresh now');

        $reportKey = app(AnalyticsSummaryService::class)->reportCacheKey($school->id, $structure['year']->fresh());
        $this->assertFalse(Cache::has($reportKey));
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

    public function test_analytics_dashboard_falls_back_to_live_when_cache_store_throws(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'FAIL-001']);

        $this->swappingCache($this->failingCache(['get', 'put', 'forget', 'forever']), function () use ($admin): void {
            $first = $this->actingAs($admin)->get(route('analytics.index'))->assertOk();
            $first->assertViewHas('cached', false)
                ->assertViewHas('cacheTtl', 300)
                ->assertViewHas('cacheFailed', true)
                ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 1)
                ->assertSee('Analytics cache unavailable')
                ->assertDontSee('Refresh now');

            $refresh = $this->actingAs($admin)->get(route('analytics.index', ['refresh' => 1]))->assertOk();
            $refresh->assertViewHas('cached', false)
                ->assertViewHas('cacheFailed', true)
                ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 1)
                ->assertSee('Analytics cache unavailable')
                ->assertDontSee('Refresh now');
        });
    }

    public function test_analytics_cache_invalidation_write_failure_is_ignored(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'FAILINV-001']);

        $this->actingAs($admin)->get(route('analytics.index'))
            ->assertOk()
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 1);

        $service = app(AnalyticsSummaryService::class);
        $versionBefore = $service->version($school->id);

        $this->swappingCache($this->failingCache(['forever']), function () use ($school, $structure, $service, $versionBefore): void {
            $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'FAILINV-002']);

            $this->assertDatabaseHas('students', ['student_number' => 'FAILINV-002']);
            $this->assertSame($versionBefore, $service->version($school->id));
        });

        $this->actingAs($admin)->get(route('analytics.index'))
            ->assertOk()
            ->assertViewHas('cached', true)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 1);
    }

    public function test_api_analytics_overview_caches_and_invalidates_on_writes(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'APICACHE-001']);

        Sanctum::actingAs($admin, ['api']);

        $first = $this->getJson('/api/v1/analytics/overview')->assertOk()
            ->assertJsonPath('data.cached', false)
            ->assertJsonPath('data.school_id', $school->id)
            ->assertJsonPath('data.students.total', 1)
            ->assertJsonPath('data.lms.published_courses', 0);
        $generatedAt = $first->json('data.generated_at');
        $this->assertIsString($generatedAt);
        $this->assertNotSame('', $generatedAt);

        $this->getJson('/api/v1/analytics/overview')->assertOk()
            ->assertJsonPath('data.cached', true)
            ->assertJsonPath('data.generated_at', $generatedAt)
            ->assertJsonPath('data.students.total', 1);

        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'APICACHE-002']);

        $this->getJson('/api/v1/analytics/overview')->assertOk()
            ->assertJsonPath('data.cached', false)
            ->assertJsonPath('data.students.total', 2);

        $this->getJson('/api/v1/analytics/overview')->assertOk()
            ->assertJsonPath('data.cached', true)
            ->assertJsonPath('data.students.total', 2);

        Course::factory()->published()->create(['school_id' => $school->id]);

        $afterCourse = $this->getJson('/api/v1/analytics/overview')->assertOk()
            ->assertJsonPath('data.cached', false)
            ->assertJsonPath('data.lms.published_courses', 1);

        $this->getJson('/api/v1/analytics/overview')->assertOk()
            ->assertJsonPath('data.cached', true)
            ->assertJsonPath('data.generated_at', $afterCourse->json('data.generated_at'));

        $this->getJson('/api/v1/analytics/overview?refresh=1')->assertOk()
            ->assertJsonPath('data.cached', false)
            ->assertJsonPath('data.students.total', 2)
            ->assertJsonPath('data.lms.published_courses', 1);

        $key = app(AnalyticsSummaryService::class)->overviewCacheKey($school->id, $structure['year']->fresh());
        $this->assertTrue(Cache::has($key));

        $this->swappingCache($this->failingCache(['get', 'put', 'forget', 'forever']), function (): void {
            $this->getJson('/api/v1/analytics/overview')->assertOk()
                ->assertJsonPath('data.cached', false)
                ->assertJsonPath('data.students.total', 2)
                ->assertJsonPath('data.lms.published_courses', 1);
        });
    }

    public function test_reports_index_caches_summary_and_refresh_recomputes(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'REPORT-001']);
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'REPORT-002']);

        $first = $this->actingAs($admin)->get(route('reports.index'))->assertOk();
        $first->assertViewHas('cached', false)
            ->assertViewHas('cacheTtl', 300)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('total') === 2)
            ->assertViewHas('statusTotals', fn ($totals) => (int) ($totals['active'] ?? 0) === 2)
            ->assertSee('Computed live at')
            ->assertSee('Refresh now');

        $service = app(AnalyticsSummaryService::class);
        $key = $service->reportCacheKey($school->id, $structure['year']->fresh());
        $this->assertTrue(Cache::has($key));

        $second = $this->actingAs($admin)->get(route('reports.index'))->assertOk();
        $second->assertViewHas('cached', true)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('total') === 2)
            ->assertSee('Cached result computed');

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'REPORT-003']);
        Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'academic_year_id' => $structure['year']->id,
            'category' => 'school_fees',
            'amount' => 500,
            'amount_paid' => 500,
            'balance' => 0,
            'status' => 'paid',
        ]);

        $third = $this->actingAs($admin)->get(route('reports.index'))->assertOk();
        $third->assertViewHas('cached', false)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('total') === 3)
            ->assertViewHas('finance', fn ($rows) => (float) $rows->sum('billed') === 500.0)
            ->assertSee('Computed live at');

        $fourth = $this->actingAs($admin)->get(route('reports.index'))->assertOk();
        $fourth->assertViewHas('cached', true)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('total') === 3);

        $fifth = $this->actingAs($admin)->get(route('reports.index', ['refresh' => 1]))->assertOk();
        $fifth->assertViewHas('cached', false)
            ->assertViewHas('byGrade', fn ($rows) => $rows->sum('total') === 3)
            ->assertSee('Computed live at');

        $this->assertTrue(Cache::has($service->reportCacheKey($school->id, $structure['year']->fresh())));

        $this->swappingCache($this->databaseCache('reports_test_'), function () use ($admin): void {
            $this->actingAs($admin)->get(route('reports.index'))
                ->assertOk()
                ->assertViewHas('cached', false)
                ->assertViewHas('finance', fn ($rows) => (float) $rows->sum('billed') === 500.0)
                ->assertSee('school fees');

            $this->actingAs($admin)->get(route('reports.index'))
                ->assertOk()
                ->assertViewHas('cached', true)
                ->assertViewHas('finance', fn ($rows) => (float) $rows->sum('billed') === 500.0)
                ->assertSee('school fees');
        });
    }

    public function test_reports_index_falls_back_to_live_when_cache_store_throws(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'REPORTFAIL-001']);

        $this->swappingCache($this->failingCache(['get', 'put', 'forget', 'forever']), function () use ($admin): void {
            $first = $this->actingAs($admin)->get(route('reports.index'))->assertOk();
            $first->assertViewHas('cached', false)
                ->assertViewHas('cacheTtl', 300)
                ->assertViewHas('cacheFailed', true)
                ->assertViewHas('byGrade', fn ($rows) => $rows->sum('total') === 1)
                ->assertSee('Reports cache unavailable')
                ->assertDontSee('Refresh now');

            $refresh = $this->actingAs($admin)->get(route('reports.index', ['refresh' => 1]))->assertOk();
            $refresh->assertViewHas('cached', false)
                ->assertViewHas('cacheFailed', true)
                ->assertViewHas('byGrade', fn ($rows) => $rows->sum('total') === 1)
                ->assertSee('Reports cache unavailable')
                ->assertDontSee('Refresh now');
        });
    }

    public function test_reports_permission_denial_does_not_populate_report_cache(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $instructor = $this->userWithRole($school, 'instructor');
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], ['student_number' => 'REPORTDENY-001']);

        $this->actingAs($instructor)->get(route('reports.index'))->assertForbidden();

        $key = app(AnalyticsSummaryService::class)->reportCacheKey($school->id, $structure['year']->fresh());
        $this->assertFalse(Cache::has($key));
    }

    private function databaseCache(string $prefix): Repository
    {
        return new Repository(new DatabaseStore(
            app('db')->connection(),
            'cache',
            $prefix,
            'cache_locks',
            [2, 100],
            86400,
            false,
        ));
    }

    /**
     * @param  array<int, string>  $failingMethods
     */
    private function failingCache(array $failingMethods): Repository
    {
        return new class(Cache::store()->getStore(), $failingMethods) extends Repository
        {
            /**
             * @param  array<int, string>  $failingMethods
             */
            public function __construct(Store $store, private array $failingMethods)
            {
                parent::__construct($store);
            }

            public function get($key, $default = null): mixed
            {
                $this->failOn('get');

                return parent::get($key, $default);
            }

            public function put($key, $value, $ttl = null)
            {
                $this->failOn('put');

                return parent::put($key, $value, $ttl);
            }

            public function forever($key, $value)
            {
                $this->failOn('forever');

                return parent::forever($key, $value);
            }

            public function forget($key)
            {
                $this->failOn('forget');

                return parent::forget($key);
            }

            private function failOn(string $method): void
            {
                if (in_array($method, $this->failingMethods, true)) {
                    throw new RuntimeException('Cache store unavailable: '.$method);
                }
            }
        };
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function swappingCache(Repository $repository, callable $callback): mixed
    {
        $original = Cache::getFacadeRoot();
        Cache::swap($repository);

        try {
            return $callback();
        } finally {
            Cache::swap($original);
        }
    }
}
