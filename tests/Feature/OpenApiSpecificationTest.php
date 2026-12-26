<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseModule;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Guardian;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\LibraryTitle;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Models\SmsLog;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\OpenApiSpecification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class OpenApiSpecificationTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @var array<string, bool> */
    private array $coveredOperations = [];

    public function test_openapi_endpoint_is_public_and_returns_an_openapi_3_1_document(): void
    {
        $route = app('router')->getRoutes()->getByName('api.v1.openapi');

        $this->assertNotNull($route);
        $this->assertSame('api/v1/openapi.json', $route->uri());
        $this->assertContains('GET', $route->methods());

        $middleware = $route->gatherMiddleware();
        $this->assertTrue($this->middlewareContains($middleware, 'throttle:api'));
        $this->assertFalse($this->middlewareContains($middleware, 'auth:sanctum'));
        $this->assertFalse($this->middlewareContains($middleware, 'ResolveTenant'));

        $response = $this->getJson('/api/v1/openapi.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $csp = (string) $response->baseResponse->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);

        $document = $response->json();
        $this->assertIsArray($document);
        $this->assertSame('3.1.0', $document['openapi']);
        $this->assertSame('IEMS REST API', $document['info']['title']);
        $this->assertSame('1.0.0', $document['info']['version']);
        $this->assertNotEmpty($document['info']['description']);
        $this->assertSame('/api/v1', $document['servers'][0]['url']);
        $this->assertNotEmpty($document['tags']);
        $this->assertNotEmpty($document['paths']);
        $this->assertSame('http', $document['components']['securitySchemes']['bearerAuth']['type']);
        $this->assertSame('bearer', $document['components']['securitySchemes']['bearerAuth']['scheme']);
        $this->assertArrayHasKey('schemas', $document['components']);
        $this->assertArrayHasKey('responses', $document['components']);

        $openApiOperation = $document['paths']['/openapi.json']['get'];
        $this->assertSame('api.v1.openapi', $openApiOperation['x-route-name']);
        $this->assertSame([], $openApiOperation['security']);
        $this->assertSame([], $document['paths']['/health']['get']['security']);
        $this->assertSame([], $document['paths']['/auth/login']['post']['security']);
        $this->assertSame([['bearerAuth' => []]], $document['paths']['/school']['get']['security']);
    }

    public function test_spec_covers_every_api_v1_route_with_matching_security_and_permission_metadata(): void
    {
        $document = $this->openApiDocument();
        $tagNames = array_column($document['tags'], 'name');

        $operations = [];
        foreach ($document['paths'] as $path => $pathOperations) {
            $this->assertStringStartsWith('/', $path);

            foreach ($pathOperations as $method => $operation) {
                $routeName = $operation['x-route-name'];
                $key = $routeName.' '.$method;

                $this->assertArrayNotHasKey($key, $operations, "Duplicate operation for {$key}.");
                $operations[$key] = [
                    'path' => $path,
                    'method' => $method,
                    'operation' => $operation,
                ];
            }
        }

        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'api.v1.'));

        $expectedKeys = [];

        foreach ($routes as $route) {
            $name = (string) $route->getName();
            $relative = Str::after($route->uri(), 'api/v1');
            $path = $relative === '' ? '/' : '/'.ltrim($relative, '/');
            $middleware = $route->gatherMiddleware();
            $secured = $this->middlewareContains($middleware, 'auth:sanctum');
            $tenantScoped = $this->middlewareContains($middleware, 'ResolveTenant');
            $permission = $this->permissionFromMiddleware($middleware);

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }

                $httpMethod = strtolower($method);
                $key = $name.' '.$httpMethod;
                $expectedKeys[] = $key;

                $this->assertArrayHasKey($key, $operations, "Spec is missing route [{$key}].");
                $operation = $operations[$key]['operation'];

                $this->assertSame($path, $operations[$key]['path']);
                $this->assertSame($httpMethod, $operations[$key]['method']);
                $this->assertSame($name, $operation['x-route-name']);
                $this->assertSame($secured ? [['bearerAuth' => []]] : [], $operation['security'], $key);
                $this->assertSame($tenantScoped, $operation['x-tenant-scoped'], $key);
                $this->assertSame($permission, $operation['x-permission'] ?? null, $key);
                $this->assertContains($operation['tags'][0], $tagNames, $key);
                $this->assertIsString($operation['summary']);
                $this->assertNotSame('', $operation['summary']);
                $this->assertIsString($operation['description']);
                $this->assertNotSame('', $operation['description']);
                $this->assertArrayHasKey('429', $operation['responses'], $key);

                if ($secured) {
                    $this->assertArrayHasKey('401', $operation['responses'], $key);
                    $this->assertArrayHasKey('403', $operation['responses'], $key);
                } else {
                    $this->assertArrayNotHasKey('401', $operation['responses'], $key);
                }

                if (in_array($name, ['api.v1.openapi', 'api.v1.health'], true)) {
                    $this->assertArrayNotHasKey('403', $operation['responses'], $key);
                }

                if ($route->parameterNames() !== []) {
                    $this->assertArrayHasKey('404', $operation['responses'], $key);
                }

                $parameters = collect($operation['parameters'] ?? []);
                $pathParameters = $parameters->where('in', 'path')->pluck('name')->values()->all();
                $this->assertSame($route->parameterNames(), $pathParameters, $key);

                foreach ($parameters->where('in', 'path') as $parameter) {
                    $this->assertTrue($parameter['required'], $key);
                    $this->assertSame('integer', $parameter['schema']['type'], $key);
                }

                $queryNames = $parameters->where('in', 'query')->pluck('name')->all();
                $this->assertSame(array_values(array_unique($queryNames)), $queryNames, $key);
            }
        }

        sort($expectedKeys);
        $actualKeys = array_keys($operations);
        sort($actualKeys);

        $this->assertSame($expectedKeys, $actualKeys, 'Spec operations must match registered api.v1 routes exactly.');
        $this->assertCount(55, $routes);
    }

    public function test_every_reference_resolves_and_operation_ids_and_paths_are_valid(): void
    {
        $document = $this->openApiDocument();

        $references = [];
        $this->collectReferences($document, $references);
        $this->assertNotEmpty($references);

        foreach (array_unique($references) as $reference) {
            $this->assertStringStartsWith('#/components/', $reference);
            $target = $this->resolveReference($document, $reference);
            $this->assertIsArray($target, "Reference [{$reference}] must resolve to an array.");
        }

        $this->assertArrayHasKey('bearerAuth', $document['components']['securitySchemes']);

        $operationIds = [];

        foreach ($document['paths'] as $path => $pathOperations) {
            preg_match_all('/\{([^}]+)\}/', $path, $matches);
            $placeholders = $matches[1];
            sort($placeholders);

            foreach ($pathOperations as $method => $operation) {
                $operationId = $operation['operationId'];
                $this->assertMatchesRegularExpression('/^[a-zA-Z][a-zA-Z0-9]*$/', $operationId);
                $this->assertArrayNotHasKey($operationId, $operationIds, "Duplicate operationId [{$operationId}].");
                $operationIds[$operationId] = true;

                $declaredPathParameters = collect($operation['parameters'] ?? [])
                    ->where('in', 'path')
                    ->pluck('name')
                    ->all();
                sort($declaredPathParameters);

                $this->assertSame($placeholders, $declaredPathParameters, "{$method} {$path}");
            }
        }
    }

    public function test_live_error_responses_match_documented_error_schemas(): void
    {
        $this->seedAccessControl();

        $document = $this->openApiDocument();
        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $parent = $this->userWithRole($school, 'parent');
        $student = Student::factory()->forSchool($school)->create();
        $paidInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 500,
            'amount_paid' => 500,
            'balance' => 0,
            'status' => 'paid',
        ]);

        $attendanceSetup = $this->academicSetup($school);
        $attendanceStudent = $this->enrolledStudent(
            $school,
            $attendanceSetup['year'],
            $attendanceSetup['grade'],
            $attendanceSetup['section'],
        );
        $staleSession = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $attendanceSetup['year']->id,
            'grade_level_id' => $attendanceSetup['grade']->id,
            'section_id' => $attendanceSetup['section']->id,
            'subject_id' => $attendanceSetup['subject']->id,
            'date' => now()->toDateString(),
        ]);

        $unauthorized = $this->getJson('/api/v1/school')->assertUnauthorized();
        $this->assertPayloadMatchesOperation($document, 'api.v1.school.show', 401, $unauthorized->json());

        $validation = $this->postJson('/api/v1/auth/login', [
            'login' => 'missing@example.test',
            'password' => 'wrong-password',
        ])->assertStatus(422);
        $this->assertPayloadMatchesOperation($document, 'api.v1.auth.login', 422, $validation->json());

        Sanctum::actingAs($parent, ['api']);
        $forbidden = $this->getJson('/api/v1/students')->assertForbidden();
        $this->assertPayloadMatchesOperation($document, 'api.v1.students.index', 403, $forbidden->json());

        Auth::forgetGuards();
        Sanctum::actingAs($admin, ['api']);
        $notFound = $this->getJson('/api/v1/students/999999')->assertNotFound();
        $this->assertPayloadMatchesOperation($document, 'api.v1.students.show', 404, $notFound->json());

        $attendanceConflict = $this->postJson('/api/v1/attendance/sync', [
            'idempotency_key' => 'contract-attendance-conflict-1',
            'base_revision' => 0,
            'base_session_id' => $staleSession->id,
            'section_id' => $attendanceSetup['section']->id,
            'subject_id' => $attendanceSetup['subject']->id,
            'date' => now()->toDateString(),
            'statuses' => [$attendanceStudent->id => 'present'],
        ])->assertStatus(409);
        $this->assertPayloadMatchesOperation($document, 'api.v1.attendance.sync', 409, $attendanceConflict->json());

        $conflict = $this->postJson('/api/v1/finance/invoices/'.$paidInvoice->id.'/payments', [
            'amount' => 100,
            'method' => 'cash',
        ])->assertStatus(409);
        $this->assertPayloadMatchesOperation($document, 'api.v1.finance.payments.store', 409, $conflict->json());
    }

    public function test_live_success_payloads_match_documented_schemas_for_every_operation(): void
    {
        $document = $this->openApiDocument();
        $this->coveredOperations = [];

        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'API Contract Academy']);
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $admin = $this->userWithRole($school, 'school_admin');
        $teacherUser = $this->userWithRole($school, 'teacher', [
            'username' => 'contractteacher',
            'email' => 'contractteacher@example.test',
            'password' => 'Password@123',
        ]);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $setup['year']->id,
            'academic_term_id' => $setup['term']->id,
            'grade_level_id' => $setup['grade']->id,
            'section_id' => $setup['section']->id,
            'subject_id' => $setup['subject']->id,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 80,
            'is_absent' => false,
        ]);

        $teacher = Teacher::factory()->forSchool($school)->create();
        $staff = Staff::query()->create([
            'school_id' => $school->id,
            'employee_no' => 'STF-CONTRACT-1',
            'first_name' => 'Contract',
            'last_name' => 'Accountant',
            'position' => 'Accountant',
            'employment_type' => 'full_time',
            'status' => 'active',
            'phone' => '+251922000001',
        ]);

        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $setup['year']->id,
            'grade_level_id' => $setup['grade']->id,
            'section_id' => $setup['section']->id,
            'subject_id' => $setup['subject']->id,
            'teacher_id' => $teacher->id,
            'date' => now()->toDateString(),
        ]);

        AttendanceRecord::factory()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        $course = Course::factory()->published()->create(['school_id' => $school->id]);
        $module = CourseModule::query()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Module One',
            'position' => 1,
        ]);
        Lesson::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'course_module_id' => $module->id,
            'title' => 'Lesson One',
            'position' => 1,
            'is_published' => true,
        ]);
        CourseEnrollment::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
        ]);

        $title = LibraryTitle::factory()->forSchool($school)->create();
        $copy = LibraryCopy::factory()->forTitle($title)->create(['status' => LibraryCopy::STATUS_ON_LOAN]);
        $loan = LibraryLoan::factory()->forSchool($school)->create([
            'library_copy_id' => $copy->id,
            'student_id' => $student->id,
            'status' => LibraryLoan::STATUS_BORROWED,
            'borrowed_at' => now(),
            'due_date' => now()->addDays(14)->toDateString(),
        ]);

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 3000,
            'amount_paid' => 0,
            'balance' => 3000,
            'status' => 'unpaid',
        ]);

        $outbox = NotificationOutbox::withoutGlobalScopes()->create([
            'school_id' => $school->id,
            'event_type' => 'fee_reminder',
            'idempotency_key' => 'contract-outbox-1',
            'channel' => 'sms',
            'recipient_name' => 'Contract Parent',
            'recipient_phone' => '+251911000123',
            'body' => 'Fee reminder',
            'status' => NotificationOutbox::STATUS_QUEUED,
            'attempts' => 0,
            'max_attempts' => 3,
        ]);

        SmsLog::query()->create([
            'notification_outbox_id' => $outbox->id,
            'school_id' => $school->id,
            'provider' => 'generic_http',
            'direction' => 'outbound',
            'phone' => '+251911000123',
            'body' => 'Fee reminder',
            'status' => 'queued',
        ]);

        Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'payment',
            'provider' => 'telebirr',
            'is_enabled' => true,
            'mode' => 'sandbox',
            'config' => [
                'webhook_secret' => 'contract-webhook-secret',
                'merchant_id' => 'SANDBOX-'.$school->id,
                'short_code' => 'SBX',
            ],
        ]);

        $learner = $this->studentUser($school, $student);
        $parentUser = $this->userWithRole($school, 'parent');
        $guardian = Guardian::factory()->verified()->create(['user_id' => $parentUser->id]);
        $guardian->students()->attach($student->id, [
            'relationship' => 'parent',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        $this->assertLiveResponse($document, 'api.v1.openapi', $this->getJson('/api/v1/openapi.json'));
        $this->assertLiveResponse($document, 'api.v1.health', $this->getJson('/api/v1/health'));

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => 'contractteacher@example.test',
            'password' => 'Password@123',
            'device_name' => 'contract-test',
        ]);
        $loginPayload = $this->assertLiveResponse($document, 'api.v1.auth.login', $login, 201);
        $loginToken = $loginPayload['token'];
        $this->assertIsString($loginToken);
        $authHeaders = ['Authorization' => 'Bearer '.$loginToken];

        $this->assertLiveResponse(
            $document,
            'api.v1.auth.me',
            $this->getJson('/api/v1/auth/me', $authHeaders),
        );

        $tokensPayload = $this->assertLiveResponse(
            $document,
            'api.v1.auth.tokens.index',
            $this->getJson('/api/v1/auth/tokens', $authHeaders),
        );
        $currentToken = collect($tokensPayload['data'])->firstWhere('current', true);
        $this->assertIsArray($currentToken);

        $tokenToDestroy = $teacherUser->createToken('destroy-me', ['api']);
        $this->assertLiveResponse(
            $document,
            'api.v1.auth.tokens.destroy',
            $this->deleteJson('/api/v1/auth/tokens/'.$tokenToDestroy->accessToken->id, [], $authHeaders),
        );

        $this->assertLiveResponse(
            $document,
            'api.v1.auth.logout',
            $this->postJson('/api/v1/auth/logout', [], $authHeaders),
        );

        Auth::forgetGuards();
        $logoutAllToken = $teacherUser->fresh()->createToken('logout-all', ['api'])->plainTextToken;
        $this->assertLiveResponse(
            $document,
            'api.v1.auth.logout-all',
            $this->postJson('/api/v1/auth/logout-all', [], ['Authorization' => 'Bearer '.$logoutAllToken]),
        );

        Auth::forgetGuards();
        Sanctum::actingAs($admin, ['api']);

        $this->assertLiveResponse($document, 'api.v1.school.show', $this->getJson('/api/v1/school'));
        $this->assertLiveResponse($document, 'api.v1.academic.years', $this->getJson('/api/v1/academic/years'));
        $this->assertLiveResponse($document, 'api.v1.academic.grade-levels', $this->getJson('/api/v1/academic/grade-levels'));
        $this->assertLiveResponse($document, 'api.v1.academic.subjects', $this->getJson('/api/v1/academic/subjects'));

        $this->assertLiveResponse($document, 'api.v1.students.index', $this->getJson('/api/v1/students?per_page=10'));
        $this->assertLiveResponse($document, 'api.v1.students.show', $this->getJson('/api/v1/students/'.$student->id));
        $this->assertLiveResponse(
            $document,
            'api.v1.students.results',
            $this->getJson('/api/v1/students/'.$student->id.'/results?academic_year_id='.$setup['year']->id),
        );

        $this->assertLiveResponse($document, 'api.v1.teachers.index', $this->getJson('/api/v1/teachers'));
        $this->assertLiveResponse($document, 'api.v1.staff.index', $this->getJson('/api/v1/staff'));
        $this->assertLiveResponse(
            $document,
            'api.v1.attendance.sessions.show',
            $this->getJson('/api/v1/attendance/sessions/'.$session->id),
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.attendance.students.show',
            $this->getJson('/api/v1/attendance/students/'.$student->id),
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.attendance.sync',
            $this->postJson('/api/v1/attendance/sync', [
                'idempotency_key' => 'contract-attendance-sync-1',
                'base_revision' => 1,
                'base_session_id' => $session->id,
                'section_id' => $setup['section']->id,
                'subject_id' => $setup['subject']->id,
                'date' => now()->toDateString(),
                'statuses' => [$student->id => 'present'],
            ]),
        );

        $this->assertLiveResponse($document, 'api.v1.exams.index', $this->getJson('/api/v1/exams'));
        $this->assertLiveResponse($document, 'api.v1.exams.show', $this->getJson('/api/v1/exams/'.$exam->id));

        $this->assertLiveResponse($document, 'api.v1.lms.courses.index', $this->getJson('/api/v1/lms/courses'));
        $this->assertLiveResponse($document, 'api.v1.lms.courses.show', $this->getJson('/api/v1/lms/courses/'.$course->id));

        $this->assertLiveResponse($document, 'api.v1.library.titles.index', $this->getJson('/api/v1/library/titles'));
        $this->assertLiveResponse($document, 'api.v1.library.titles.show', $this->getJson('/api/v1/library/titles/'.$title->id));
        $this->assertLiveResponse($document, 'api.v1.library.loans.index', $this->getJson('/api/v1/library/loans'));
        $this->assertLiveResponse($document, 'api.v1.library.loans.show', $this->getJson('/api/v1/library/loans/'.$loan->id));

        $firstPayment = $this->postJson('/api/v1/finance/invoices/'.$invoice->id.'/payments', [
            'amount' => 500,
            'method' => 'telebirr',
            'provider_transaction_id' => 'CONTRACT-TX-1',
            'reference' => 'CONTRACT-REF-1',
            'payer_phone' => '+251911000111',
        ]);
        $firstPaymentPayload = $this->assertLiveResponse($document, 'api.v1.finance.payments.store', $firstPayment, 201);
        $firstPaymentId = $firstPaymentPayload['data']['id'];

        $this->assertLiveResponse(
            $document,
            'api.v1.finance.payments.verify',
            $this->postJson('/api/v1/finance/payments/'.$firstPaymentId.'/verify'),
        );

        $secondPayment = $this->postJson('/api/v1/finance/invoices/'.$invoice->id.'/payments', [
            'amount' => 500,
            'method' => 'telebirr',
            'provider_transaction_id' => 'CONTRACT-TX-2',
            'reference' => 'CONTRACT-REF-2',
        ]);
        $secondPaymentPayload = $this->assertLiveResponse($document, 'api.v1.finance.payments.store', $secondPayment, 201);
        $secondPaymentId = $secondPaymentPayload['data']['id'];

        $this->assertLiveResponse(
            $document,
            'api.v1.finance.payments.reject',
            $this->postJson('/api/v1/finance/payments/'.$secondPaymentId.'/reject', [
                'rejection_reason' => 'Receipt unreadable',
            ]),
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.finance.payments.release-reference',
            $this->postJson('/api/v1/finance/payments/'.$secondPaymentId.'/release-reference'),
        );
        $this->assertLiveResponse($document, 'api.v1.finance.payments.index', $this->getJson('/api/v1/finance/payments'));
        $this->assertLiveResponse($document, 'api.v1.finance.invoices.index', $this->getJson('/api/v1/finance/invoices'));
        $this->assertLiveResponse($document, 'api.v1.finance.invoices.show', $this->getJson('/api/v1/finance/invoices/'.$invoice->id));

        $this->assertLiveResponse($document, 'api.v1.sms.outbox.index', $this->getJson('/api/v1/sms/outbox'));
        $this->assertLiveResponse($document, 'api.v1.sms.outbox.show', $this->getJson('/api/v1/sms/outbox/'.$outbox->id));
        $this->assertLiveResponse($document, 'api.v1.sms.logs.index', $this->getJson('/api/v1/sms/logs'));
        $this->assertLiveResponse($document, 'api.v1.analytics.overview', $this->getJson('/api/v1/analytics/overview'));

        Auth::forgetGuards();
        Sanctum::actingAs($learner, ['api']);

        $this->assertLiveResponse($document, 'api.v1.portal.student.profile', $this->getJson('/api/v1/portal/student/profile'));
        $this->assertLiveResponse($document, 'api.v1.portal.student.results', $this->getJson('/api/v1/portal/student/results'));
        $this->assertLiveResponse($document, 'api.v1.portal.student.attendance', $this->getJson('/api/v1/portal/student/attendance'));
        $this->assertLiveResponse($document, 'api.v1.portal.student.courses', $this->getJson('/api/v1/portal/student/courses'));
        $this->assertLiveResponse($document, 'api.v1.portal.student.library-loans', $this->getJson('/api/v1/portal/student/library-loans'));
        $this->assertLiveResponse($document, 'api.v1.portal.student.invoices.index', $this->getJson('/api/v1/portal/student/invoices'));
        $this->assertLiveResponse(
            $document,
            'api.v1.portal.student.invoices.show',
            $this->getJson('/api/v1/portal/student/invoices/'.$invoice->id),
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.portal.student.invoices.pay',
            $this->postJson('/api/v1/portal/student/invoices/'.$invoice->id.'/payments', [
                'amount' => 100,
                'method' => 'bank_transfer',
                'reference' => 'PORTAL-STUDENT-REF-1',
            ]),
            201,
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.portal.student.invoices.initiate',
            $this->postJson('/api/v1/portal/student/invoices/'.$invoice->id.'/payments/initiate', [
                'amount' => 100,
                'payer_phone' => '+251911000222',
            ]),
            201,
        );

        Auth::forgetGuards();
        Sanctum::actingAs($parentUser, ['api']);

        $this->assertLiveResponse($document, 'api.v1.portal.parent.children', $this->getJson('/api/v1/portal/parent/children'));
        $this->assertLiveResponse(
            $document,
            'api.v1.portal.parent.results',
            $this->getJson('/api/v1/portal/parent/children/'.$student->id.'/results'),
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.portal.parent.attendance',
            $this->getJson('/api/v1/portal/parent/children/'.$student->id.'/attendance'),
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.portal.parent.library-loans',
            $this->getJson('/api/v1/portal/parent/children/'.$student->id.'/library-loans'),
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.portal.parent.invoices.index',
            $this->getJson('/api/v1/portal/parent/children/'.$student->id.'/invoices'),
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.portal.parent.invoices.pay',
            $this->postJson('/api/v1/portal/parent/children/'.$student->id.'/invoices/'.$invoice->id.'/payments', [
                'amount' => 100,
                'method' => 'bank_transfer',
                'reference' => 'PORTAL-PARENT-REF-1',
            ]),
            201,
        );
        $this->assertLiveResponse(
            $document,
            'api.v1.portal.parent.invoices.initiate',
            $this->postJson('/api/v1/portal/parent/children/'.$student->id.'/invoices/'.$invoice->id.'/payments/initiate', [
                'amount' => 100,
                'payer_phone' => '+251911000333',
            ]),
            201,
        );

        $documentedRouteNames = [];
        foreach ($document['paths'] as $pathOperations) {
            foreach ($pathOperations as $operation) {
                $documentedRouteNames[] = $operation['x-route-name'];
            }
        }
        sort($documentedRouteNames);

        $coveredRouteNames = array_keys($this->coveredOperations);
        sort($coveredRouteNames);

        $this->assertSame($documentedRouteNames, $coveredRouteNames, 'Every documented operation must have a validated payload.');
    }

    /**
     * @return array<string, mixed>
     */
    private function openApiDocument(): array
    {
        return app(OpenApiSpecification::class)->build();
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function assertLiveResponse(
        array $document,
        string $routeName,
        TestResponse $response,
        int $status = 200,
    ): array {
        $response->assertStatus($status);
        $payload = $response->json();
        $this->assertIsArray($payload);

        $this->assertPayloadMatchesOperation($document, $routeName, $status, $payload);
        $this->coveredOperations[$routeName] = true;

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function assertPayloadMatchesOperation(
        array $document,
        string $routeName,
        int $status,
        mixed $payload,
    ): void {
        $operation = null;

        foreach ($document['paths'] as $pathOperations) {
            foreach ($pathOperations as $candidate) {
                if (($candidate['x-route-name'] ?? null) === $routeName) {
                    $operation = $candidate;
                    break 2;
                }
            }
        }

        $this->assertIsArray($operation, "Operation [{$routeName}] was not found in the contract.");

        $response = $operation['responses'][(string) $status] ?? null;
        $this->assertIsArray($response, "Response [{$status}] for [{$routeName}] is not documented.");

        if (isset($response['$ref'])) {
            $response = $this->resolveReference($document, $response['$ref']);
        }

        $schema = $response['content']['application/json']['schema'] ?? null;
        $this->assertIsArray($schema, "Response [{$status}] for [{$routeName}] has no JSON schema.");

        $this->assertMatchesSchema($document, $payload, $schema, $routeName.' response '.$status, $routeName);
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $schema
     */
    private function assertMatchesSchema(
        array $document,
        mixed $value,
        array $schema,
        string $path,
        string $operation,
    ): void {
        if (isset($schema['$ref'])) {
            $resolved = $this->resolveReference($document, (string) $schema['$ref']);
            if (! is_array($resolved)) {
                throw new RuntimeException("{$operation}: {$path} reference did not resolve to a schema.");
            }
            $schema = $resolved;
        }

        if (isset($schema['anyOf'])) {
            $failures = [];

            foreach ($schema['anyOf'] as $branch) {
                try {
                    $this->assertMatchesSchema($document, $value, $branch, $path, $operation);

                    return;
                } catch (RuntimeException $exception) {
                    $failures[] = $exception->getMessage();
                }
            }

            throw new RuntimeException("{$operation}: {$path} did not match anyOf: ".implode(' | ', $failures));
        }

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            throw new RuntimeException(
                "{$operation}: {$path} expected one of ".json_encode($schema['enum']).', got '.json_encode($value)
            );
        }

        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            $matched = false;

            foreach ($types as $type) {
                if ($this->matchesType($value, (string) $type)) {
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                throw new RuntimeException(
                    "{$operation}: {$path} expected type ".implode('|', $types).', got '.get_debug_type($value)
                );
            }
        }

        if ($value === null) {
            return;
        }

        if (is_string($value)) {
            if (isset($schema['maxLength']) && mb_strlen($value) > (int) $schema['maxLength']) {
                throw new RuntimeException("{$operation}: {$path} exceeded maxLength.");
            }

            if (($schema['format'] ?? null) === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
                throw new RuntimeException("{$operation}: {$path} is not a YYYY-MM-DD date.");
            }

            if (($schema['format'] ?? null) === 'date-time'
                && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
                throw new RuntimeException("{$operation}: {$path} is not an ISO-8601 date-time.");
            }

            return;
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                throw new RuntimeException("{$operation}: {$path} is below the minimum.");
            }

            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                throw new RuntimeException("{$operation}: {$path} is above the maximum.");
            }

            return;
        }

        if (is_bool($value)) {
            return;
        }

        if (! is_array($value)) {
            return;
        }

        $expectsObject = $this->schemaAllowsType($schema, 'object')
            || isset($schema['properties'])
            || isset($schema['required']);

        if (! array_is_list($value) || ($value === [] && $expectsObject)) {
            foreach ($schema['required'] ?? [] as $requiredKey) {
                if (! array_key_exists($requiredKey, $value)) {
                    throw new RuntimeException("{$operation}: {$path} is missing required property [{$requiredKey}].");
                }
            }

            $properties = $schema['properties'] ?? [];

            foreach ($value as $key => $child) {
                if (array_key_exists($key, $properties)) {
                    $this->assertMatchesSchema($document, $child, $properties[$key], $path.'.'.$key, $operation);

                    continue;
                }

                $additional = $schema['additionalProperties'] ?? true;

                if ($additional === false) {
                    throw new RuntimeException("{$operation}: {$path} has undocumented property [{$key}].");
                }

                if (is_array($additional)) {
                    $this->assertMatchesSchema($document, $child, $additional, $path.'.'.$key, $operation);
                }
            }

            return;
        }

        if (isset($schema['items']) && is_array($schema['items'])) {
            foreach ($value as $index => $item) {
                $this->assertMatchesSchema($document, $item, $schema['items'], $path.'['.$index.']', $operation);
            }
        }
    }

    private function matchesType(mixed $value, string $type): bool
    {
        return match ($type) {
            'null' => $value === null,
            'boolean' => is_bool($value),
            'integer' => is_int($value) || (is_float($value) && floor($value) === $value),
            'number' => is_int($value) || is_float($value),
            'string' => is_string($value),
            'array' => is_array($value) && array_is_list($value),
            'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function schemaAllowsType(array $schema, string $type): bool
    {
        if (! isset($schema['type'])) {
            return false;
        }

        return in_array($type, (array) $schema['type'], true);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function resolveReference(array $document, string $reference): mixed
    {
        if (! str_starts_with($reference, '#/')) {
            throw new RuntimeException("Unsupported reference [{$reference}].");
        }

        $current = $document;

        foreach (explode('/', substr($reference, 2)) as $segment) {
            $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);

            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                throw new RuntimeException("Unresolvable reference [{$reference}].");
            }

            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * @param  array<int, mixed>  $node
     */
    private function collectReferences(mixed $node, array &$references): void
    {
        if (! is_array($node)) {
            return;
        }

        foreach ($node as $key => $value) {
            if ($key === '$ref' && is_string($value)) {
                $references[] = $value;

                continue;
            }

            $this->collectReferences($value, $references);
        }
    }

    /**
     * @param  array<int, mixed>  $middleware
     */
    private function middlewareContains(array $middleware, string $needle): bool
    {
        foreach ($middleware as $entry) {
            if (is_string($entry) && str_contains($entry, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $middleware
     */
    private function permissionFromMiddleware(array $middleware): ?string
    {
        foreach ($middleware as $entry) {
            if (! is_string($entry)) {
                continue;
            }

            if (preg_match('/(?:Authorize|can):([^,]+)/', $entry, $matches) === 1) {
                return $matches[1];
            }
        }

        return null;
    }
}
