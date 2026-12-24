<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LmsPackage;
use App\Models\LmsPackageAttempt;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\LmsPackageService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class LmsPackagesTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    protected function zipBytes(array $entries): string
    {
        $data = '';
        $central = '';

        foreach ($entries as $name => $contents) {
            $offset = strlen($data);
            $size = strlen($contents);
            $crc = crc32($contents);
            $nameLength = strlen($name);

            $data .= pack(
                'VvvvvvVVVvv',
                0x04034B50,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $size,
                $size,
                $nameLength,
                0
            ).$name.$contents;

            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,
                20,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $size,
                $size,
                $nameLength,
                0,
                0,
                0,
                0,
                0,
                $offset
            ).$name;
        }

        $count = count($entries);

        return $data.$central.pack(
            'VvvvvVVv',
            0x06054B50,
            0,
            0,
            $count,
            $count,
            strlen($central),
            strlen($data),
            0
        );
    }

    protected function scormManifest(array $options = []): string
    {
        $version = (string) ($options['version'] ?? '1.2');
        $schema = (string) ($options['schema'] ?? 'ADL SCORM');
        $title = (string) ($options['title'] ?? 'SCORM Sample');
        $href = (string) ($options['href'] ?? 'index.html');
        $includeResource = (bool) ($options['include_resource'] ?? true);

        $resource = $includeResource
            ? '<resource identifier="RES-1" type="webcontent" href="'.htmlspecialchars($href, ENT_QUOTES).'"><file href="'.htmlspecialchars($href, ENT_QUOTES).'"/></resource>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<manifest identifier="MANIFEST-1" version="'.$version.'" xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2">'
            .'<metadata><schema>'.$schema.'</schema><schemaversion>1.2</schemaversion></metadata>'
            .'<organizations default="ORG-1"><organization identifier="ORG-1"><title>'.$title.'</title>'
            .'<item identifier="ITEM-1" identifierref="RES-1"><title>Lesson One</title></item>'
            .'</organization></organizations>'
            .'<resources>'.$resource.'</resources>'
            .'</manifest>';
    }

    /**
     * @param  array<string, string|null>  $overrides
     * @return array<string, string>
     */
    protected function scormEntries(array $overrides = []): array
    {
        $entries = [
            'imsmanifest.xml' => $this->scormManifest(),
            'index.html' => '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>SCORM lesson</title></head><body><h1>SCORM lesson</h1><script src="assets/app.js"></script></body></html>',
            'assets/app.js' => "window.IEMS_SCORM_LOADED = true;\n",
        ];

        foreach ($overrides as $name => $contents) {
            if ($contents === null) {
                unset($entries[$name]);
            } else {
                $entries[$name] = $contents;
            }
        }

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function h5pManifest(array $overrides = []): array
    {
        return array_merge([
            'title' => 'H5P Sample',
            'mainLibrary' => 'H5P.Main',
            'preloadedDependencies' => [
                ['machineName' => 'H5P.Main', 'majorVersion' => 1, 'minorVersion' => 0],
            ],
            'license' => 'U',
        ], $overrides);
    }

    /**
     * @param  array<string, string|null>  $overrides
     * @return array<string, string>
     */
    protected function h5pEntries(array $overrides = []): array
    {
        $entries = [
            'h5p.json' => json_encode($this->h5pManifest(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'content/content.json' => json_encode(['text' => 'Hello H5P'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'H5P.Main-1.0/library.json' => json_encode([
                'machineName' => 'H5P.Main',
                'majorVersion' => 1,
                'minorVersion' => 0,
                'preloadedJs' => [['path' => 'main.js']],
                'preloadedCss' => [['path' => 'main.css']],
                'preloadedDependencies' => [
                    ['machineName' => 'H5P.Base', 'majorVersion' => 1, 'minorVersion' => 0],
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'H5P.Main-1.0/main.js' => "window.H5P = window.H5P || {};\n",
            'H5P.Main-1.0/main.css' => ".h5p-main { color: #123; }\n",
            'H5P.Base-1.0/library.json' => json_encode([
                'machineName' => 'H5P.Base',
                'majorVersion' => 1,
                'minorVersion' => 0,
                'preloadedJs' => [['path' => 'base.js']],
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'H5P.Base-1.0/base.js' => "window.H5PBaseLoaded = true;\n",
        ];

        foreach ($overrides as $name => $contents) {
            if ($contents === null) {
                unset($entries[$name]);
            } else {
                $entries[$name] = $contents;
            }
        }

        return $entries;
    }

    /**
     * @param  array<string, string|null>  $overrides
     */
    protected function scormFile(string $name = 'package.zip', array $overrides = []): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->zipBytes($this->scormEntries($overrides)));
    }

    /**
     * @param  array<string, string|null>  $overrides
     */
    protected function h5pFile(string $name = 'package.h5p', array $overrides = []): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->zipBytes($this->h5pEntries($overrides)));
    }

    protected function makeCourse(School $school, ?int $instructorId = null, array $attributes = []): Course
    {
        return Course::factory()->published()->create(array_merge([
            'school_id' => $school->id,
            'instructor_id' => $instructorId,
            'title' => 'Algebra Course '.Str::upper(Str::random(4)),
            'code' => 'ALG-'.Str::upper(Str::random(6)),
        ], $attributes));
    }

    protected function makeLesson(Course $course, array $attributes = []): Lesson
    {
        return Lesson::factory()->create(array_merge([
            'school_id' => $course->school_id,
            'course_id' => $course->id,
            'title' => 'Algebra Lesson',
            'is_published' => true,
        ], $attributes));
    }

    protected function enroll(Course $course, Student $student): CourseEnrollment
    {
        return CourseEnrollment::factory()->create([
            'course_id' => $course->id,
            'school_id' => $course->school_id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);
    }

    protected function installPackage(Lesson $lesson, string $type = 'scorm', ?int $uploadedBy = null): LmsPackage
    {
        $file = $type === 'h5p' ? $this->h5pFile() : $this->scormFile();

        return app(LmsPackageService::class)->install($lesson, $file, $type, $uploadedBy);
    }

    protected function guestGet(string $url): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->flush();

        return $this->get($url);
    }

    protected function assertPackageRejected(Lesson $lesson, string $filename, string $contents, string $messagePart, string $type = 'h5p'): void
    {
        try {
            app(LmsPackageService::class)->install(
                $lesson,
                UploadedFile::fake()->createWithContent($filename, $contents),
                $type,
            );
            $this->fail("Expected package rejection containing [{$messagePart}].");
        } catch (ValidationException $exception) {
            $message = implode(' ', array_merge(...array_values($exception->errors())));
            $this->assertStringContainsString($messagePart, $message);
        }
    }

    protected function assertBaselineHeaders(TestResponse $response): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    }

    protected function assertPackageRuntimeHeaders(TestResponse $response): string
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $origin = $this->currentOrigin();

        $this->assertStringContainsString("default-src 'self' {$origin} data: blob:", $policy);
        $this->assertStringContainsString("script-src 'self' {$origin} 'nonce-", $policy);
        $this->assertStringContainsString("'unsafe-inline' 'unsafe-eval' blob: data:", $policy);
        $this->assertStringContainsString("style-src 'self' {$origin} 'unsafe-inline' blob:", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("form-action 'none'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self' {$origin}", $policy);
        $this->assertStringNotContainsString("frame-ancestors 'none'", $policy);

        return $policy;
    }

    protected function currentOrigin(): string
    {
        $parts = parse_url(url('/'));
        $origin = ($parts['scheme'] ?? 'http').'://'.($parts['host'] ?? 'localhost');

        return isset($parts['port']) ? $origin.':'.$parts['port'] : $origin;
    }

    protected function nonceFromPolicy(string $policy): string
    {
        $this->assertMatchesRegularExpression("/script-src[^;]*'nonce-([^']+)'/", $policy);
        preg_match("/script-src[^;]*'nonce-([^']+)'/", $policy, $matches);

        return $matches[1];
    }

    protected function extractRuntimeUrl(TestResponse $launchResponse): string
    {
        $html = (string) $launchResponse->getContent();
        $this->assertMatchesRegularExpression('/<iframe[^>]+src="([^"]+)"/i', $html);
        preg_match('/<iframe[^>]+src="([^"]+)"/i', $html, $matches);

        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractScormState(string $html): array
    {
        $this->assertMatchesRegularExpression('/window\.IEMS_SCORM_STATE = (\{.*?\});<\/script>/s', $html);
        preg_match('/window\.IEMS_SCORM_STATE = (\{.*?\});<\/script>/s', $html, $matches);

        $decoded = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded['state'] ?? null);

        return $decoded['state'];
    }

    protected function binaryResponseContents(TestResponse $response): string
    {
        $base = $response->baseResponse;

        if ($base instanceof BinaryFileResponse) {
            return (string) file_get_contents($base->getFile()->getPathname());
        }

        return (string) $response->getContent();
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractH5pIntegration(string $html): array
    {
        $this->assertMatchesRegularExpression('/<script id="iems-h5p-config"[^>]*>(.*?)<\/script>/s', $html);
        preg_match('/<script id="iems-h5p-config"[^>]*>(.*?)<\/script>/s', $html, $matches);

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_scorm_package_upload_launch_runtime_asset_delivery_and_lifecycle(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $course = $this->makeCourse($school);
        $lesson = $this->makeLesson($course);

        $showBefore = $this->actingAs($admin)->get(route('lms.courses.show', $course))->assertOk();
        $showBefore->assertSee('Upload package');
        $showBefore->assertSee(route('lms.packages.store', $lesson), false);
        $showBefore->assertSee('name="package_type"', false);
        $showBefore->assertSee('name="package_file"', false);

        $this->actingAs($admin)
            ->post(route('lms.packages.store', $lesson), [
                'package_type' => 'scorm',
                'package_file' => $this->scormFile('algebra-scorm.zip'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'SCORM 1.2 package installed on Algebra Lesson.');

        $package = LmsPackage::withoutGlobalScopes()->firstOrFail();

        $this->assertSame($school->id, $package->school_id);
        $this->assertSame($course->id, $package->course_id);
        $this->assertSame($lesson->id, $package->lesson_id);
        $this->assertSame('scorm', $package->package_type);
        $this->assertSame('SCORM 1.2', $package->typeLabel());
        $this->assertSame('algebra-scorm.zip', $package->original_name);
        $this->assertSame('index.html', $package->entry_point);
        $this->assertSame('1.2', $package->manifest_version);
        $this->assertSame('SCORM Sample', $package->metadata['title']);
        $this->assertSame('RES-1', $package->metadata['resource_identifier']);
        $this->assertSame($admin->id, $package->uploaded_by);
        $this->assertGreaterThan(0, $package->size_bytes);
        $this->assertStringStartsWith('lms/packages/originals/', $package->file_path);
        $this->assertStringStartsWith('lms/packages/extracted/', $package->extract_path);
        Storage::disk('local')->assertExists($package->file_path);
        Storage::disk('local')->assertExists($package->extract_path.'/index.html');
        Storage::disk('local')->assertExists($package->extract_path.'/assets/app.js');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'lms.package_installed',
            'model_type' => LmsPackage::class,
            'model_id' => $package->id,
        ]);

        $show = $this->actingAs($admin)->get(route('lms.courses.show', $course))->assertOk();
        $show->assertSee('Preview package');
        $show->assertSee('Replace package');
        $show->assertSee('algebra-scorm.zip');
        $show->assertSee('data-confirm="Remove this learning package?"', false);
        $show->assertSee(route('lms.packages.destroy', $package), false);

        $launch = $this->actingAs($admin)->get(route('lms.packages.launch', $package))->assertOk();
        $this->assertBaselineHeaders($launch);
        $launchPolicy = (string) $launch->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $launchPolicy);
        $this->assertStringNotContainsString("'unsafe-inline'", $launchPolicy);
        $launch->assertSee('href="#main-content"', false);
        $launch->assertSee('id="main-content"', false);
        $launch->assertSee('sandbox="allow-scripts"', false);
        $launch->assertDontSee('allow-same-origin', false);
        $launch->assertSee('referrerpolicy="no-referrer"', false);
        $launch->assertSee('data-package-player', false);
        $launch->assertSee('data-package-type="scorm"', false);
        $launch->assertSee('assets/lms-package-player.js', false);
        $launch->assertSee('Preview mode. Progress is recorded only for enrolled students.');
        $this->assertSame(0, LmsPackageAttempt::withoutGlobalScopes()->count());

        $runtimeUrl = $this->extractRuntimeUrl($launch);
        $runtime = $this->guestGet($runtimeUrl)->assertOk();
        $runtimePolicy = $this->assertPackageRuntimeHeaders($runtime);
        $runtimeNonce = $this->nonceFromPolicy($runtimePolicy);
        $runtimeHtml = (string) $runtime->getContent();

        $this->assertStringContainsString('private', strtolower((string) $runtime->headers->get('Cache-Control')));
        $this->assertStringContainsString('no-store', strtolower((string) $runtime->headers->get('Cache-Control')));
        $this->assertStringContainsString('<script nonce="'.$runtimeNonce.'">window.IEMS_SCORM_STATE = ', $runtimeHtml);
        $this->assertStringContainsString('assets/scorm-api.js', $runtimeHtml);
        $this->assertStringContainsString('assets/app.js', $runtimeHtml);
        $this->assertStringNotContainsString('<?php', $runtimeHtml);

        $state = $this->extractScormState($runtimeHtml);
        $this->assertSame('', $state['student_id']);
        $this->assertSame('', $state['lesson_location']);
        $this->assertSame('not_attempted', $state['completion_status']);
        $this->assertSame('unknown', $state['success_status']);

        $service = app(LmsPackageService::class);
        $assetToken = $service->issueAccessToken($package, $admin->id);
        $assetResponse = $this->guestGet($service->runtimeUrl($package, $assetToken, 'assets/app.js'))->assertOk();
        $this->assertPackageRuntimeHeaders($assetResponse);
        $this->assertStringStartsWith('text/javascript', (string) $assetResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('IEMS_SCORM_LOADED', $this->binaryResponseContents($assetResponse));

        $redirectResponse = $this->guestGet($service->runtimeUrl($package, $assetToken))->assertRedirect();
        $redirectResponse->assertRedirect($service->runtimeUrl($package, $assetToken, 'index.html'));
        $this->assertBaselineHeaders($redirectResponse);

        $oldFilePath = $package->file_path;
        $oldExtractPath = $package->extract_path;

        $this->actingAs($admin)
            ->post(route('lms.packages.store', $lesson), [
                'package_type' => 'scorm',
                'package_file' => $this->scormFile('algebra-scorm-v2.zip', [
                    'imsmanifest.xml' => $this->scormManifest(['title' => 'SCORM Updated']),
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'SCORM 1.2 package installed on Algebra Lesson.');

        $replacement = LmsPackage::withoutGlobalScopes()->where('lesson_id', $lesson->id)->firstOrFail();

        $this->assertNotSame($package->id, $replacement->id);
        $this->assertSame('algebra-scorm-v2.zip', $replacement->original_name);
        $this->assertSame('SCORM Updated', $replacement->metadata['title']);
        $this->assertSame(1, LmsPackage::withoutGlobalScopes()->where('lesson_id', $lesson->id)->count());
        Storage::disk('local')->assertMissing($oldFilePath);
        Storage::disk('local')->assertMissing($oldExtractPath.'/index.html');
        Storage::disk('local')->assertExists($replacement->file_path);
        Storage::disk('local')->assertExists($replacement->extract_path.'/index.html');
        $this->assertSame(2, AuditLog::query()->where('action', 'lms.package_installed')->count());

        $this->actingAs($admin)
            ->delete(route('lms.packages.destroy', $replacement))
            ->assertRedirect()
            ->assertSessionHas('success', 'Learning package algebra-scorm-v2.zip removed.');

        $this->assertDatabaseMissing('lms_packages', ['id' => $replacement->id]);
        Storage::disk('local')->assertMissing($replacement->file_path);
        Storage::disk('local')->assertMissing($replacement->extract_path.'/index.html');
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'lms.package_deleted',
            'model_id' => $replacement->id,
        ]);
    }

    public function test_scorm_and_h5p_uploads_reject_invalid_archives_without_leaving_files(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $course = $this->makeCourse($school);
        $lesson = $this->makeLesson($course);
        $eicar = 'X5O!P%@AP[4\\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

        $cases = [
            'not a zip' => ['bad.zip', 'not a zip', 'not a valid ZIP archive'],
            'missing manifest' => ['missing-manifest.zip', $this->zipBytes($this->scormEntries(['imsmanifest.xml' => null])), 'missing imsmanifest.xml at its root'],
            'doctype manifest' => ['doctype.zip', $this->zipBytes($this->scormEntries([
                'imsmanifest.xml' => '<!DOCTYPE manifest [<!ENTITY x "y">]><manifest version="1.2"></manifest>',
            ])), 'unsupported XML declarations'],
            'invalid xml' => ['invalid-xml.zip', $this->zipBytes($this->scormEntries([
                'imsmanifest.xml' => '<manifest><unclosed>',
            ])), 'not valid XML'],
            'scorm 2004' => ['scorm2004.zip', $this->zipBytes($this->scormEntries([
                'imsmanifest.xml' => $this->scormManifest(['version' => '1.0', 'schema' => 'ADL SCORM 2004 3rd Edition']),
            ])), 'Only SCORM 1.2 packages are supported'],
            'no launch resource' => ['no-resource.zip', $this->zipBytes($this->scormEntries([
                'imsmanifest.xml' => $this->scormManifest(['include_resource' => false]),
            ])), 'does not contain a launchable resource'],
            'missing launch file' => ['missing-launch.zip', $this->zipBytes($this->scormEntries([
                'imsmanifest.xml' => $this->scormManifest(['href' => 'missing.html']),
            ])), 'launch file referenced by imsmanifest.xml is missing'],
            'traversal entry' => ['traversal.zip', $this->zipBytes($this->scormEntries([
                '../evil.txt' => 'evil',
            ])), 'unsafe path'],
            'nested archive' => ['nested.zip', $this->zipBytes($this->scormEntries([
                'assets/nested.zip' => $this->zipBytes(['inner.txt' => 'inner']),
            ])), 'Nested archives are not allowed'],
            'blocked php entry' => ['php-entry.zip', $this->zipBytes($this->scormEntries([
                'assets/shell.php' => 'echo 1;',
            ])), 'blocked script or executable extension'],
            'server tag in js' => ['server-tag.zip', $this->zipBytes($this->scormEntries([
                'assets/app.js' => '<?php echo 1;',
            ])), 'executable server script tags'],
            'eicar entry' => ['eicar.zip', $this->zipBytes($this->scormEntries([
                'assets/eicar.txt' => $eicar,
            ])), 'test signature detected'],
        ];

        foreach ($cases as $label => [$filename, $contents, $fragment]) {
            $response = $this->actingAs($admin)->from(route('lms.courses.show', $course))->post(route('lms.packages.store', $lesson), [
                'package_type' => 'scorm',
                'package_file' => UploadedFile::fake()->createWithContent($filename, $contents),
            ]);

            $response->assertRedirect();
            $response->assertSessionHasErrors('package_file');
            $messages = implode(' ', (array) session('errors')->get('package_file'));
            $this->assertStringContainsString($fragment, $messages, $label);
        }

        $this->actingAs($admin)
            ->post(route('lms.packages.store', $lesson), [
                'package_type' => 'xapi',
                'package_file' => $this->scormFile(),
            ])
            ->assertSessionHasErrors('package_type');

        $this->actingAs($admin)
            ->post(route('lms.packages.store', $lesson), ['package_type' => 'scorm'])
            ->assertSessionHasErrors('package_file');

        $this->actingAs($admin)
            ->post(route('lms.packages.store', $lesson), [
                'package_type' => 'scorm',
                'package_file' => UploadedFile::fake()->createWithContent('package.rar', $this->zipBytes($this->scormEntries())),
            ])
            ->assertSessionHasErrors('package_file');

        $this->actingAs($admin)
            ->post(route('lms.packages.store', $lesson), [
                'package_type' => 'h5p',
                'package_file' => $this->scormFile('scorm-as-h5p.h5p'),
            ])
            ->assertSessionHasErrors('package_file');

        $this->assertSame(0, LmsPackage::withoutGlobalScopes()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('lms/packages'));
    }

    public function test_h5p_package_orders_transitive_libraries_and_runs_with_resumable_state(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $owner = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $course = $this->makeCourse($school);
        $lesson = $this->makeLesson($course, ['title' => 'H5P Lesson']);
        $this->enroll($course, $student);

        $this->actingAs($owner)
            ->post(route('lms.packages.store', $lesson), [
                'package_type' => 'h5p',
                'package_file' => $this->h5pFile('interactive.h5p'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'H5P package installed on H5P Lesson.');

        $package = LmsPackage::withoutGlobalScopes()->firstOrFail();

        $this->assertSame('h5p', $package->package_type);
        $this->assertSame('H5P', $package->typeLabel());
        $this->assertSame('interactive.h5p', $package->original_name);
        $this->assertSame('h5p.json', $package->entry_point);
        $this->assertNull($package->manifest_version);
        $this->assertSame('H5P Sample', $package->metadata['title']);
        $this->assertSame('H5P.Main', $package->metadata['mainLibrary']);
        $this->assertSame('1.0', $package->metadata['mainLibraryVersion']);
        $this->assertCount(2, $package->metadata['libraries']);
        $this->assertSame(
            ['H5P.Base-1.0/base.js', 'H5P.Main-1.0/main.js'],
            $package->metadata['scripts'],
        );
        $this->assertSame(['H5P.Main-1.0/main.css'], $package->metadata['styles']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'lms.package_installed',
            'model_id' => $package->id,
        ]);

        $launch = $this->actingAs($studentUser)->get(route('lms.packages.launch', $package))->assertOk();
        $this->assertBaselineHeaders($launch);
        $launch->assertSee('data-package-type="h5p"', false);
        $launch->assertDontSee('Preview mode');

        $attempt = LmsPackageAttempt::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($student->id, $attempt->student_id);
        $this->assertSame(1, $attempt->attempt_count);
        $this->assertSame('not_attempted', $attempt->completion_status);

        $runtime = $this->guestGet($this->extractRuntimeUrl($launch))->assertOk();
        $policy = $this->assertPackageRuntimeHeaders($runtime);
        $nonce = $this->nonceFromPolicy($policy);
        $html = (string) $runtime->getContent();

        $this->assertStringContainsString('private', strtolower((string) $runtime->headers->get('Cache-Control')));
        $this->assertStringContainsString('no-store', strtolower((string) $runtime->headers->get('Cache-Control')));
        $this->assertStringContainsString('href="#main-content"', $html);
        $this->assertStringContainsString('id="main-content"', $html);
        $this->assertStringContainsString('tabindex="-1"', $html);
        $this->assertStringContainsString('assets/h5p-player.js', $html);
        $this->assertStringContainsString('vendor/h5p-standalone/frame.bundle.js', $html);
        $this->assertStringContainsString('assets/h5p-bridge.js', $html);
        $this->assertStringContainsString('vendor/h5p-standalone/styles/h5p.css', $html);
        $this->assertStringContainsString('assets/h5p-runtime.css', $html);
        $this->assertStringContainsString('H5P.Base-1.0/base.js', $html);
        $this->assertStringContainsString('H5P.Main-1.0/main.js', $html);
        $this->assertStringNotContainsString('<style', $html);
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/i', $html);

        $this->assertMatchesRegularExpression('/<script id="iems-h5p-config"[^>]*\bnonce="'.preg_quote($nonce, '/').'"/', $html);
        $integration = $this->extractH5pIntegration($html);
        $content = $integration['contents']['cid-0'];

        $this->assertSame('H5P.Main 1.0', $content['library']);
        $this->assertSame('H5P Sample', $content['title']);
        $this->assertSame(['text' => 'Hello H5P'], json_decode($content['jsonContent'], true, 512, JSON_THROW_ON_ERROR));
        $this->assertFalse($integration['saveFreq']);
        $this->assertFalse($integration['postUserStatistics']);
        $this->assertNull($content['contentUserData']);
        $this->assertCount(2, $content['scripts']);
        $this->assertStringEndsWith('/H5P.Base-1.0/base.js', $content['scripts'][0]);
        $this->assertStringEndsWith('/H5P.Main-1.0/main.js', $content['scripts'][1]);
        $this->assertCount(1, $content['styles']);
        $this->assertStringEndsWith('/H5P.Main-1.0/main.css', $content['styles'][0]);

        $service = app(LmsPackageService::class);
        $token = $service->issueAccessToken($package, $studentUser->id);
        $scriptResponse = $this->guestGet($service->runtimeUrl($package, $token, 'H5P.Base-1.0/base.js'))->assertOk();
        $this->assertPackageRuntimeHeaders($scriptResponse);
        $this->assertStringStartsWith('text/javascript', (string) $scriptResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('H5PBaseLoaded', $this->binaryResponseContents($scriptResponse));

        $styleResponse = $this->guestGet($service->runtimeUrl($package, $token, 'H5P.Main-1.0/main.css'))->assertOk();
        $this->assertPackageRuntimeHeaders($styleResponse);
        $this->assertStringStartsWith('text/css', (string) $styleResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('.h5p-main', $this->binaryResponseContents($styleResponse));

        $this->actingAs($studentUser)
            ->postJson(route('lms.packages.progress', $package), [
                'source' => 'h5p',
                'completion_status' => 'incomplete',
                'score_raw' => 5,
                'score_min' => 0,
                'score_max' => 10,
                'suspend_data' => '{"progress":42}',
                'session_time' => '00:01:00',
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'completion_status' => 'incomplete',
                'completed' => false,
            ]);

        $attempt->refresh();
        $this->assertSame('{"progress":42}', $attempt->suspend_data);
        $this->assertSame('5.00', (string) $attempt->score_raw);
        $this->assertNull($attempt->completed_at);

        $secondLaunch = $this->actingAs($studentUser)->get(route('lms.packages.launch', $package))->assertOk();
        $this->assertSame(2, $attempt->fresh()->attempt_count);

        $resumed = $this->guestGet($this->extractRuntimeUrl($secondLaunch))->assertOk();
        $this->assertPackageRuntimeHeaders($resumed);
        $resumedIntegration = $this->extractH5pIntegration((string) $resumed->getContent());
        $this->assertSame(
            '{"progress":42}',
            $resumedIntegration['contents']['cid-0']['contentUserData'][0]['state'],
        );

        $completed = $this->actingAs($studentUser)
            ->postJson(route('lms.packages.progress', $package), [
                'source' => 'h5p',
                'completion_status' => 'completed',
                'success_status' => 'passed',
                'score_raw' => 8,
                'score_min' => 0,
                'score_max' => 10,
                'suspend_data' => '{"progress":100}',
                'session_time' => '00:02:30',
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'completion_status' => 'completed',
                'success_status' => 'passed',
                'completed' => true,
            ]);

        $this->assertTrue($completed->json('completed'));
        $attempt->refresh();
        $this->assertTrue($attempt->isCompleted());
        $this->assertNotNull($attempt->completed_at);

        $progress = LessonProgress::query()
            ->where('lesson_id', $lesson->id)
            ->where('student_id', $student->id)
            ->firstOrFail();
        $this->assertTrue($progress->is_completed);
        $this->assertNotNull($progress->completed_at);

        $learn = $this->actingAs($studentUser)->get(route('lms.courses.learn', $course))->assertOk();
        $learn->assertSee('H5P');
        $learn->assertSee('interactive.h5p');
        $learn->assertSee('Completed');
        $learn->assertSee('Passed');
        $learn->assertSee('score 8 / 10');
        $learn->assertSee('Launch package');
    }

    public function test_h5p_validation_rejects_malformed_manifests_missing_dependencies_assets_and_cycles(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $course = $this->makeCourse($school);
        $lesson = $this->makeLesson($course);

        $base = $this->h5pEntries();

        $missingFiles = $base;
        unset($missingFiles['h5p.json']);
        $this->assertPackageRejected($lesson, 'missing-manifest.h5p', $this->zipBytes($missingFiles), 'must contain h5p.json and content/content.json');

        $invalidJson = $this->h5pEntries(['h5p.json' => '{invalid']);
        $this->assertPackageRejected($lesson, 'invalid-json.h5p', $this->zipBytes($invalidJson), 'contains invalid JSON');

        $missingTitle = $this->h5pEntries([
            'h5p.json' => json_encode([
                'title' => '',
                'mainLibrary' => 'H5P.Main',
                'preloadedDependencies' => [['machineName' => 'H5P.Main', 'majorVersion' => 1, 'minorVersion' => 0]],
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->assertPackageRejected($lesson, 'missing-title.h5p', $this->zipBytes($missingTitle), 'must define a title, mainLibrary and preloadedDependencies');

        $badDependency = $this->h5pEntries([
            'h5p.json' => json_encode($this->h5pManifest([
                'preloadedDependencies' => [['machineName' => 'H5P.Main']],
            ]), JSON_THROW_ON_ERROR),
        ]);
        $this->assertPackageRejected($lesson, 'bad-dependency.h5p', $this->zipBytes($badDependency), 'incomplete dependency entry');

        $mainNotListed = $this->h5pEntries([
            'h5p.json' => json_encode($this->h5pManifest([
                'mainLibrary' => 'H5P.Other',
                'preloadedDependencies' => [['machineName' => 'H5P.Main', 'majorVersion' => 1, 'minorVersion' => 0]],
            ]), JSON_THROW_ON_ERROR),
        ]);
        $this->assertPackageRejected($lesson, 'main-not-listed.h5p', $this->zipBytes($mainNotListed), 'mainLibrary is not listed in preloadedDependencies');

        $missingLibrary = $this->h5pEntries(['H5P.Base-1.0/library.json' => null]);
        $this->assertPackageRejected($lesson, 'missing-library.h5p', $this->zipBytes($missingLibrary), 'missing library folder H5P.Base-1.0');

        $mismatchedLibrary = $this->h5pEntries([
            'H5P.Main-1.0/library.json' => json_encode([
                'machineName' => 'H5P.Other',
                'majorVersion' => 1,
                'minorVersion' => 0,
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->assertPackageRejected($lesson, 'mismatched-library.h5p', $this->zipBytes($mismatchedLibrary), 'does not match its machine name');

        $missingAsset = $this->h5pEntries(['H5P.Main-1.0/main.js' => null]);
        $this->assertPackageRejected($lesson, 'missing-asset.h5p', $this->zipBytes($missingAsset), 'references a missing file: main.js');

        $cycle = $this->h5pEntries([
            'H5P.Base-1.0/library.json' => json_encode([
                'machineName' => 'H5P.Base',
                'majorVersion' => 1,
                'minorVersion' => 0,
                'preloadedJs' => [['path' => 'base.js']],
                'preloadedDependencies' => [
                    ['machineName' => 'H5P.Main', 'majorVersion' => 1, 'minorVersion' => 0],
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
        $this->assertPackageRejected($lesson, 'cycle.h5p', $this->zipBytes($cycle), 'cyclic library dependency');

        $this->assertSame(0, LmsPackage::withoutGlobalScopes()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('lms/packages'));
    }

    public function test_runtime_tokens_are_bound_expire_and_revalidate_active_users_tenants_and_access(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $course = $this->makeCourse($school);
        $lesson = $this->makeLesson($course);
        $package = $this->installPackage($lesson, 'scorm', $admin->id);
        $service = app(LmsPackageService::class);

        $token = $service->issueAccessToken($package, $admin->id, 7200);
        $verified = $service->verifyAccessToken($package, $token);

        $this->assertNotNull($verified);
        $this->assertSame($admin->id, $verified['user_id']);
        $this->assertGreaterThan(now()->timestamp, $verified['expires']);
        $this->assertNull($service->verifyAccessToken($package, $token.'tampered'));
        $this->assertNull($service->verifyAccessToken($package, 'not-a-token'));

        $otherLesson = $this->makeLesson($course, ['title' => 'Other Lesson']);
        $otherPackage = $this->installPackage($otherLesson, 'scorm', $admin->id);
        $this->assertNull($service->verifyAccessToken($otherPackage, $token));
        $this->assertNull($service->resolveAssetPath($package, '../secret.txt'));
        $this->assertNull($service->resolveAssetPath($package, '%2e%2e/secret.txt'));
        $this->assertNull($service->resolveAssetPath($package, 'assets/../index.html'));
        $this->assertNull($service->resolveAssetPath($package, '.env'));
        $this->assertNull($service->resolveAssetPath($package, 'server.php'));
        $this->assertNull($service->resolveAssetPath($package, 'assets/missing.js'));
        $this->assertNull($service->resolveAssetPath($package, '/index.html'));
        $this->assertNotNull($service->resolveAssetPath($package, 'assets/app.js'));

        $invalidRuntime = $this->guestGet(route('lms.packages.runtime', [
            'package' => $package->id,
            'token' => $token.'tampered',
            'path' => 'index.html',
        ]))->assertForbidden();
        $this->assertBaselineHeaders($invalidRuntime);
        $invalidPolicy = (string) $invalidRuntime->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $invalidPolicy);
        $this->assertStringNotContainsString("'unsafe-inline'", $invalidPolicy);

        $this->guestGet(route('lms.packages.runtime', [
            'package' => $otherPackage->id,
            'token' => $token,
            'path' => 'index.html',
        ]))->assertForbidden();

        $missingAsset = $this->guestGet($service->runtimeUrl($package, $token, 'assets/missing.js'))->assertNotFound();
        $this->assertBaselineHeaders($missingAsset);
        $missingPolicy = (string) $missingAsset->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $missingPolicy);

        $shortToken = $service->issueAccessToken($package, $admin->id, 60);
        $this->travel(2)->minutes();

        try {
            $this->assertNull($service->verifyAccessToken($package, $shortToken));
            $expired = $this->guestGet($service->runtimeUrl($package, $shortToken, 'index.html'))->assertForbidden();
            $this->assertBaselineHeaders($expired);
        } finally {
            $this->travelBack();
        }

        $admin->update(['status' => 'suspended']);
        $this->guestGet($service->runtimeUrl($package, $token, 'index.html'))->assertForbidden();
        $admin->update(['status' => 'active']);

        $otherSchool = School::factory()->create();
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');
        $otherSchoolToken = $service->issueAccessToken($package, $otherAdmin->id);
        $this->guestGet($service->runtimeUrl($package, $otherSchoolToken, 'index.html'))->assertForbidden();

        $platformAdmin = $this->platformAdmin();
        $platformToken = $service->issueAccessToken($package, $platformAdmin->id);
        $platformRuntime = $this->guestGet($service->runtimeUrl($package, $platformToken, 'index.html'))->assertOk();
        $this->assertPackageRuntimeHeaders($platformRuntime);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $this->enroll($course, $student);
        $studentToken = $service->issueAccessToken($package, $studentUser->id);

        $this->guestGet($service->runtimeUrl($package, $studentToken, 'index.html'))->assertOk();

        CourseEnrollment::withoutGlobalScopes()
            ->where('course_id', $course->id)
            ->where('student_id', $student->id)
            ->delete();

        $this->guestGet($service->runtimeUrl($package, $studentToken, 'index.html'))->assertForbidden();
    }

    public function test_enrolled_student_scorm_launch_identity_progress_completion_and_learning_view(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'student_number' => 'STU-54321',
            'first_name' => 'Hana',
            'middle_name' => '',
            'last_name' => 'Tesfaye',
        ]);
        $studentUser = $this->studentUser($school, $student);
        $course = $this->makeCourse($school);
        $lesson = $this->makeLesson($course, ['title' => 'Fractions Lesson']);
        $this->enroll($course, $student);
        $package = $this->installPackage($lesson, 'scorm', $admin->id);

        $launch = $this->actingAs($studentUser)->get(route('lms.packages.launch', $package))->assertOk();
        $launch->assertSee('data-package-type="scorm"', false);
        $launch->assertSee('data-progress-url="'.route('lms.packages.progress', $package).'"', false);
        $launch->assertSee('Status:');
        $launch->assertDontSee('Preview mode');

        $attempt = LmsPackageAttempt::withoutGlobalScopes()->firstOrFail();

        $this->assertSame($student->id, $attempt->student_id);
        $this->assertSame($package->id, $attempt->lms_package_id);
        $this->assertSame(1, $attempt->attempt_count);
        $this->assertSame('not_attempted', $attempt->completion_status);
        $this->assertNotNull($attempt->started_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'lms.package_launched',
            'model_id' => $package->id,
        ]);
        $this->assertSame(1, AuditLog::query()->where('action', 'lms.package_launched')->count());

        $runtimeUrl = $this->extractRuntimeUrl($launch);
        $runtime = $this->guestGet($runtimeUrl)->assertOk();
        $this->assertPackageRuntimeHeaders($runtime);
        $runtimeHtml = (string) $runtime->getContent();
        $initialState = $this->extractScormState($runtimeHtml);

        $this->assertSame('STU-54321', $initialState['student_id']);
        $this->assertSame('Hana Tesfaye', $initialState['student_name']);
        $this->assertSame('not_attempted', $initialState['completion_status']);
        $this->assertSame('', $initialState['suspend_data']);

        $firstProgress = $this->actingAs($studentUser)
            ->postJson(route('lms.packages.progress', $package), [
                'source' => 'scorm',
                'completion_status' => 'incomplete',
                'score_raw' => 4,
                'score_min' => 0,
                'score_max' => 10,
                'lesson_location' => 'page-2',
                'suspend_data' => '{"answers":[1,2]}',
                'session_time' => '00:02:30',
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'completion_status' => 'incomplete',
                'success_status' => null,
                'completed' => false,
            ]);

        $this->assertEquals(4, $firstProgress->json('score_raw'));
        $this->assertEquals(0, $firstProgress->json('score_min'));
        $this->assertEquals(10, $firstProgress->json('score_max'));
        $this->assertNull($firstProgress->json('completed_at'));

        $attempt->refresh();
        $this->assertSame('incomplete', $attempt->completion_status);
        $this->assertNull($attempt->success_status);
        $this->assertSame('4.00', (string) $attempt->score_raw);
        $this->assertSame('0.00', (string) $attempt->score_min);
        $this->assertSame('10.00', (string) $attempt->score_max);
        $this->assertSame('page-2', $attempt->lesson_location);
        $this->assertSame('{"answers":[1,2]}', $attempt->suspend_data);
        $this->assertSame('00:02:30', $attempt->session_time);
        $this->assertNotNull($attempt->last_committed_at);
        $this->assertNull($attempt->completed_at);
        $this->assertFalse(
            LessonProgress::query()->where('lesson_id', $lesson->id)->where('student_id', $student->id)->exists()
        );
        $this->assertSame(1, AuditLog::query()->where('action', 'lms.package_progress')->count());

        $resumed = $this->guestGet($runtimeUrl)->assertOk();
        $resumedState = $this->extractScormState((string) $resumed->getContent());

        $this->assertSame('page-2', $resumedState['lesson_location']);
        $this->assertSame('{"answers":[1,2]}', $resumedState['suspend_data']);
        $this->assertEquals(4, $resumedState['score_raw']);
        $this->assertEquals(10, $resumedState['score_max']);
        $this->assertSame('incomplete', $resumedState['completion_status']);
        $this->assertSame('unknown', $resumedState['success_status']);
        $this->assertSame('00:02:30', $resumedState['session_time']);

        $completed = $this->actingAs($studentUser)
            ->postJson(route('lms.packages.progress', $package), [
                'source' => 'scorm',
                'completion_status' => 'completed',
                'success_status' => 'passed',
                'score_raw' => 9,
                'score_min' => 0,
                'score_max' => 10,
                'lesson_location' => 'finish',
                'suspend_data' => '{"answers":[1,2],"done":true}',
                'session_time' => '00:05:00',
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'completion_status' => 'completed',
                'success_status' => 'passed',
                'completed' => true,
            ]);

        $this->assertNotNull($completed->json('completed_at'));
        $attempt->refresh();
        $this->assertTrue($attempt->isCompleted());
        $this->assertNotNull($attempt->completed_at);
        $this->assertSame('9.00', (string) $attempt->score_raw);
        $this->assertSame('00:05:00', $attempt->session_time);

        $lessonProgress = LessonProgress::query()
            ->where('lesson_id', $lesson->id)
            ->where('student_id', $student->id)
            ->firstOrFail();
        $this->assertTrue($lessonProgress->is_completed);
        $this->assertNotNull($lessonProgress->completed_at);
        $this->assertSame(2, AuditLog::query()->where('action', 'lms.package_progress')->count());

        $startedAt = $attempt->started_at->toDateTimeString();
        $completedAt = $attempt->completed_at->toDateTimeString();

        $relaunch = $this->actingAs($studentUser)->get(route('lms.packages.launch', $package))->assertOk();
        $relaunch->assertSee('Completed');
        $relaunch->assertSee('Passed');
        $attempt->refresh();
        $this->assertSame(2, $attempt->attempt_count);
        $this->assertSame($startedAt, $attempt->started_at->toDateTimeString());
        $this->assertSame($completedAt, $attempt->completed_at->toDateTimeString());
        $this->assertSame(2, AuditLog::query()->where('action', 'lms.package_launched')->count());

        $learn = $this->actingAs($studentUser)->get(route('lms.courses.learn', $course))->assertOk();
        $learn->assertSee('SCORM 1.2');
        $learn->assertSee('package.zip');
        $learn->assertSee('Completed');
        $learn->assertSee('Passed');
        $learn->assertSee('score 9 / 10');
        $learn->assertSee('Launch package');

        $studentShow = $this->actingAs($studentUser)->get(route('lms.courses.show', $course))->assertOk();
        $studentShow->assertSee('Fractions Lesson');
        $studentShow->assertDontSee('Upload package');
        $studentShow->assertDontSee('Preview package');
    }

    public function test_progress_endpoint_validates_source_payload_bounds_and_roles(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $course = $this->makeCourse($school);
        $lesson = $this->makeLesson($course);
        $this->enroll($course, $student);
        $package = $this->installPackage($lesson, 'scorm', $admin->id);

        $this->actingAs($studentUser)
            ->postJson(route('lms.packages.progress', $package), [
                'source' => 'h5p',
                'completion_status' => 'incomplete',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('source');

        $this->actingAs($studentUser)
            ->postJson(route('lms.packages.progress', $package), [
                'source' => 'scorm',
                'completion_status' => 'bogus',
                'success_status' => 'maybe',
                'score_raw' => 'not-a-number',
                'score_min' => -1000000,
                'score_max' => 1000000,
                'lesson_location' => str_repeat('x', 256),
                'suspend_data' => str_repeat('x', 65536),
                'session_time' => str_repeat('x', 61),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'completion_status',
                'success_status',
                'score_raw',
                'score_min',
                'score_max',
                'lesson_location',
                'suspend_data',
                'session_time',
            ]);

        $this->actingAs($studentUser)
            ->postJson(route('lms.packages.progress', $package), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('source');

        $this->assertSame(0, LmsPackageAttempt::withoutGlobalScopes()->count());

        $deletedUser = $this->userWithRole($school, 'student');
        $deletedStudent = Student::factory()->forSchool($school)->create(['user_id' => $deletedUser->id]);
        $deletedStudent->delete();

        $this->actingAs($deletedUser)->get(route('lms.packages.launch', $package))->assertForbidden();
        $this->actingAs($deletedUser)
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm'])
            ->assertForbidden();

        $outsider = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $outsiderUser = $this->studentUser($school, $outsider);

        $this->actingAs($outsiderUser)
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm'])
            ->assertForbidden();

        $this->actingAs($this->userWithRole($school, 'parent'))
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm'])
            ->assertForbidden();

        $otherSchool = School::factory()->create();
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->actingAs($otherAdmin)
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm'])
            ->assertNotFound();

        $this->assertSame(0, LmsPackageAttempt::withoutGlobalScopes()->count());

        $this->actingAs($studentUser)
            ->postJson(route('lms.packages.progress', $package), [
                'source' => 'scorm',
                'success_status' => 'passed',
                'score_raw' => 5,
                'score_max' => 10,
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'completion_status' => 'completed',
                'success_status' => 'passed',
                'completed' => true,
            ]);

        $attempt = LmsPackageAttempt::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('completed', $attempt->completion_status);
        $this->assertSame('passed', $attempt->success_status);
        $this->assertNotNull($attempt->completed_at);
        $this->assertNotNull($attempt->started_at);
        $this->assertTrue(
            LessonProgress::query()->where('lesson_id', $lesson->id)->where('student_id', $student->id)->where('is_completed', true)->exists()
        );
        $this->assertSame(1, AuditLog::query()->where('action', 'lms.package_progress')->count());
    }

    public function test_package_routes_enforce_permissions_instructor_access_and_tenant_isolation(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $instructorUser = $this->userWithRole($school, 'teacher');
        $instructor = Teacher::factory()->forSchool($school)->create(['user_id' => $instructorUser->id]);
        $otherTeacherUser = $this->userWithRole($school, 'teacher');
        Teacher::factory()->forSchool($school)->create(['user_id' => $otherTeacherUser->id]);
        $course = $this->makeCourse($school, $instructor->id);
        $lesson = $this->makeLesson($course);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $this->enroll($course, $student);
        $outsider = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $outsiderUser = $this->studentUser($school, $outsider);
        $parent = $this->userWithRole($school, 'parent');
        $otherSchool = School::factory()->create();
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->actingAs($studentUser)
            ->post(route('lms.packages.store', $lesson), ['package_type' => 'scorm', 'package_file' => $this->scormFile()])
            ->assertForbidden();

        $this->actingAs($otherTeacherUser)
            ->post(route('lms.packages.store', $lesson), ['package_type' => 'scorm', 'package_file' => $this->scormFile()])
            ->assertForbidden();

        $this->actingAs($otherAdmin)
            ->post(route('lms.packages.store', $lesson), ['package_type' => 'scorm', 'package_file' => $this->scormFile()])
            ->assertNotFound();

        $this->assertSame(0, LmsPackage::withoutGlobalScopes()->count());

        $this->actingAs($instructorUser)
            ->post(route('lms.packages.store', $lesson), [
                'package_type' => 'scorm',
                'package_file' => $this->scormFile('instructor.zip'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'SCORM 1.2 package installed on Algebra Lesson.');

        $package = LmsPackage::withoutGlobalScopes()->firstOrFail();

        $this->assertSame(1, AuditLog::query()->where('action', 'lms.package_installed')->count());

        $this->actingAs($outsiderUser)->get(route('lms.packages.launch', $package))->assertForbidden();
        $this->actingAs($parent)->get(route('lms.packages.launch', $package))->assertForbidden();
        $this->actingAs($otherTeacherUser)->get(route('lms.packages.launch', $package))->assertForbidden();
        $this->actingAs($otherAdmin)->get(route('lms.packages.launch', $package))->assertNotFound();
        $this->actingAs($instructorUser)->get(route('lms.packages.launch', $package))->assertOk();
        $this->actingAs($studentUser)->get(route('lms.packages.launch', $package))->assertOk();

        $this->actingAs($instructorUser)
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm'])
            ->assertForbidden();
        $this->actingAs($parent)
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm'])
            ->assertForbidden();
        $this->actingAs($outsiderUser)
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm'])
            ->assertForbidden();
        $this->actingAs($otherAdmin)
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm'])
            ->assertNotFound();
        $this->actingAs($studentUser)
            ->postJson(route('lms.packages.progress', $package), ['source' => 'scorm', 'completion_status' => 'incomplete'])
            ->assertOk();

        $this->actingAs($studentUser)
            ->delete(route('lms.packages.destroy', $package))
            ->assertForbidden();
        $this->actingAs($otherTeacherUser)
            ->delete(route('lms.packages.destroy', $package))
            ->assertForbidden();
        $this->actingAs($otherAdmin)
            ->delete(route('lms.packages.destroy', $package))
            ->assertNotFound();

        $this->assertDatabaseHas('lms_packages', ['id' => $package->id]);

        $this->actingAs($instructorUser)
            ->delete(route('lms.packages.destroy', $package))
            ->assertRedirect()
            ->assertSessionHas('success', 'Learning package instructor.zip removed.');

        $this->assertDatabaseMissing('lms_packages', ['id' => $package->id]);
        Storage::disk('local')->assertMissing($package->file_path);
        Storage::disk('local')->assertMissing($package->extract_path.'/index.html');
        $this->assertSame(1, AuditLog::query()->where('action', 'lms.package_deleted')->count());
    }

    public function test_deleting_lessons_and_courses_removes_installed_package_files_and_records(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $lessonCourse = $this->makeCourse($school, null, ['title' => 'Lesson Delete Course']);
        $lesson = $this->makeLesson($lessonCourse, ['title' => 'Lesson To Remove']);
        $lessonPackage = $this->installPackage($lesson, 'scorm', $admin->id);

        Storage::disk('local')->assertExists($lessonPackage->file_path);
        Storage::disk('local')->assertExists($lessonPackage->extract_path.'/index.html');

        $this->actingAs($admin)
            ->delete(route('lms.lessons.destroy', $lesson))
            ->assertRedirect()
            ->assertSessionHas('success', 'Lesson removed.');

        $this->assertDatabaseMissing('lms_packages', ['id' => $lessonPackage->id]);
        Storage::disk('local')->assertMissing($lessonPackage->file_path);
        Storage::disk('local')->assertMissing($lessonPackage->extract_path.'/index.html');

        $course = $this->makeCourse($school, null, ['title' => 'Course Delete Course']);
        $courseLesson = $this->makeLesson($course, ['title' => 'Course Lesson']);
        $coursePackage = $this->installPackage($courseLesson, 'h5p', $admin->id);

        Storage::disk('local')->assertExists($coursePackage->file_path);
        Storage::disk('local')->assertExists($coursePackage->extract_path.'/content/content.json');

        $this->actingAs($admin)
            ->delete(route('lms.courses.destroy', $course))
            ->assertRedirect()
            ->assertSessionHas('success', 'Course Course Delete Course deleted.');

        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        $this->assertDatabaseMissing('lessons', ['id' => $courseLesson->id]);
        $this->assertDatabaseMissing('lms_packages', ['id' => $coursePackage->id]);
        Storage::disk('local')->assertMissing($coursePackage->file_path);
        Storage::disk('local')->assertMissing($coursePackage->extract_path.'/content/content.json');
        $this->assertSame([], Storage::disk('local')->allFiles('lms/packages'));
    }
}
