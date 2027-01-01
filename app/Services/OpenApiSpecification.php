<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Payment;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use LogicException;

class OpenApiSpecification
{
    public function __construct(protected Router $router) {}

    /**
     * Build the OpenAPI 3.1 document from the registered API v1 routes and
     * the operation metadata declared below.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $paths = [];

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if (! is_string($name) || ! str_starts_with($name, 'api.v1.')) {
                continue;
            }

            $metadata = $this->operations()[$name] ?? null;

            if ($metadata === null) {
                throw new LogicException("OpenAPI metadata is missing for route [{$name}].");
            }

            $path = $this->pathFor($route);

            foreach ($this->methodsFor($route) as $method) {
                $paths[$path][strtolower($method)] = $this->operation($route, $method, $metadata);
            }
        }

        ksort($paths);

        foreach ($paths as &$operations) {
            ksort($operations);
        }
        unset($operations);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'IEMS REST API',
                'version' => '1.0.0',
                'description' => 'Machine-readable contract for the IEMS REST/JSON API v1. '
                    .'Authenticated routes require a Sanctum bearer token carrying the "api" ability, '
                    .'a resolved school context and any permission listed in x-permission. Platform '
                    .'administrators select a school with the X-School-Id header. Validation failures '
                    .'return 422 JSON with message and errors; authorization, ownership and tenant '
                    .'failures return 403 or 404. The default API rate limit is 60 requests per minute.',
            ],
            'servers' => [
                [
                    'url' => '/api/v1',
                    'description' => 'REST/JSON API v1',
                ],
            ],
            'tags' => $this->tags(),
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'Laravel Sanctum personal access token with the "api" ability.',
                    ],
                ],
                'schemas' => $this->schemas(),
                'responses' => $this->reusableResponses(),
            ],
        ];
    }

    /**
     * @return array<int, array{name: string, description: string}>
     */
    private function tags(): array
    {
        return [
            ['name' => 'Academics', 'description' => 'Academic years, terms, grade levels and subjects.'],
            ['name' => 'Analytics', 'description' => 'School analytics and indicator summaries.'],
            ['name' => 'Attendance', 'description' => 'Attendance sessions, conflict-safe offline capture sync and student attendance history.'],
            ['name' => 'Authentication', 'description' => 'Bearer-token login, current user and token management.'],
            ['name' => 'Exams', 'description' => 'Examination listings and published exam details.'],
            ['name' => 'Finance', 'description' => 'Invoices, payment submission and finance verification.'],
            ['name' => 'LMS', 'description' => 'Published learning-management courses and lessons.'],
            ['name' => 'Library', 'description' => 'Physical library catalogue and circulation records.'],
            ['name' => 'Portal', 'description' => 'Student and parent/guardian self-service endpoints.'],
            ['name' => 'School', 'description' => 'Active school profile and settings.'],
            ['name' => 'SMS', 'description' => 'Notification outbox and SMS delivery logs.'],
            ['name' => 'Staff', 'description' => 'Teachers and non-teaching staff directories.'],
            ['name' => 'Students', 'description' => 'Student directory, profiles and published results.'],
            ['name' => 'System', 'description' => 'Public health, contract discovery and service metadata.'],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function operations(): array
    {
        return [
            'api.v1.openapi' => [
                'tag' => 'System',
                'summary' => 'Fetch the OpenAPI 3.1 contract',
                'description' => 'Public machine-readable description of every API v1 route, payload and response.',
                'response' => 'OpenApiDocument',
                'response_description' => 'OpenAPI 3.1 JSON document.',
            ],
            'api.v1.health' => [
                'tag' => 'System',
                'summary' => 'Check API and database health',
                'description' => 'Public liveness/readiness check; reports degraded with 503 when the database is unavailable.',
                'response' => 'HealthResponse',
                'response_description' => 'API and database status.',
                'errors' => [503],
            ],
            'api.v1.auth.login' => [
                'tag' => 'Authentication',
                'summary' => 'Sign in and issue an API token',
                'description' => 'Exchange credentials (and a TOTP/recovery code when 2FA is enabled) for an expiring Sanctum token with the api ability.',
                'request' => 'LoginRequest',
                'response' => 'LoginResponse',
                'status' => 201,
                'response_description' => 'Bearer token issued.',
                'errors' => [403, 422],
            ],
            'api.v1.auth.me' => [
                'tag' => 'Authentication',
                'summary' => 'Get the authenticated user',
                'response' => 'UserResponse',
                'response_description' => 'Current user with roles, permissions and school.',
            ],
            'api.v1.auth.logout' => [
                'tag' => 'Authentication',
                'summary' => 'Revoke the current API token',
                'response' => 'MessageResponse',
                'response_description' => 'Current token revoked.',
            ],
            'api.v1.auth.logout-all' => [
                'tag' => 'Authentication',
                'summary' => 'Revoke all API tokens for the current user',
                'response' => 'LogoutAllResponse',
                'response_description' => 'All tokens revoked with a count.',
            ],
            'api.v1.auth.tokens.index' => [
                'tag' => 'Authentication',
                'summary' => 'List the current user\'s API tokens',
                'response' => 'TokenListResponse',
                'response_description' => 'Token metadata without plaintext values.',
            ],
            'api.v1.auth.tokens.destroy' => [
                'tag' => 'Authentication',
                'summary' => 'Revoke one owned API token',
                'response' => 'MessageResponse',
                'response_description' => 'Owned token revoked.',
            ],
            'api.v1.school.show' => [
                'tag' => 'School',
                'summary' => 'Get the active school',
                'response' => 'SchoolResponse',
                'response_description' => 'School profile and settings for the active tenant.',
            ],
            'api.v1.academic.years' => [
                'tag' => 'Academics',
                'summary' => 'List academic years and terms',
                'response' => 'AcademicYearsResponse',
                'response_description' => 'Academic years ordered by start date.',
            ],
            'api.v1.academic.grade-levels' => [
                'tag' => 'Academics',
                'summary' => 'List grade levels and sections',
                'response' => 'GradeLevelsResponse',
                'response_description' => 'Grade levels ordered by level.',
            ],
            'api.v1.academic.subjects' => [
                'tag' => 'Academics',
                'summary' => 'List subjects',
                'response' => 'SubjectsResponse',
                'response_description' => 'Subjects with their grade level.',
            ],
            'api.v1.students.index' => [
                'tag' => 'Students',
                'summary' => 'List school students',
                'parameters' => [
                    $this->stringQuery('q', 'Search name fields or student number.'),
                    $this->stringQuery('status', 'Filter by student status.'),
                    $this->integerQuery('grade_level_id', 'Filter by active enrollment grade level.'),
                    $this->integerQuery('section_id', 'Filter by active enrollment section.'),
                    $this->perPage(25),
                ],
                'response' => 'StudentCollection',
                'response_description' => 'Paginated student directory.',
            ],
            'api.v1.students.show' => [
                'tag' => 'Students',
                'summary' => 'Get a student profile',
                'response' => 'StudentResponse',
                'response_description' => 'Student with active enrollment and guardians.',
            ],
            'api.v1.students.results' => [
                'tag' => 'Students',
                'summary' => 'Get published results for a student',
                'parameters' => [
                    $this->integerQuery('academic_year_id', 'Academic year ID; current/any when omitted.'),
                    $this->integerQuery('academic_term_id', 'Academic term ID.'),
                ],
                'response' => 'StudentResultsResponse',
                'response_description' => 'Published results summary by subject and attendance rate.',
            ],
            'api.v1.teachers.index' => [
                'tag' => 'Staff',
                'summary' => 'List teachers',
                'parameters' => [
                    $this->stringQuery('q', 'Search name fields or employee number.'),
                    $this->stringQuery('status', 'Filter by teacher status.'),
                    $this->perPage(25),
                ],
                'response' => 'TeacherCollection',
                'response_description' => 'Paginated teacher directory.',
            ],
            'api.v1.staff.index' => [
                'tag' => 'Staff',
                'summary' => 'List staff',
                'parameters' => [
                    $this->stringQuery('q', 'Search name fields or employee number.'),
                    $this->stringQuery('status', 'Filter by staff status.'),
                    $this->stringQuery('department', 'Filter by department.'),
                    $this->perPage(25),
                ],
                'response' => 'StaffCollection',
                'response_description' => 'Paginated staff directory.',
            ],
            'api.v1.attendance.sessions.show' => [
                'tag' => 'Attendance',
                'summary' => 'Get an attendance session register',
                'response' => 'AttendanceSessionResponse',
                'response_description' => 'Attendance session with student register records.',
            ],
            'api.v1.attendance.sync' => [
                'tag' => 'Attendance',
                'summary' => 'Synchronize offline attendance capture',
                'description' => 'Applies one client-queued attendance register idempotently with idempotency_key and optimistic concurrency through base_revision/base_session_id. Locked registers, changed revisions, roster changes and idempotency-key reuse return 409 with the current server session when available.',
                'request' => 'AttendanceSyncRequest',
                'response' => 'AttendanceSyncResponse',
                'response_description' => 'Applied or replayed attendance register with absence alert queue counts.',
                'errors' => [409, 422],
                'error_schemas' => [409 => 'AttendanceSyncConflictResponse'],
            ],
            'api.v1.attendance.students.show' => [
                'tag' => 'Attendance',
                'summary' => 'Get a student\'s attendance history',
                'parameters' => [
                    $this->stringQuery('status', 'Filter by attendance status.'),
                    $this->perPage(30),
                ],
                'response' => 'AttendanceStudentResponse',
                'response_description' => 'Paginated records with totals and percentage.',
            ],
            'api.v1.exams.index' => [
                'tag' => 'Exams',
                'summary' => 'List examinations',
                'parameters' => [
                    $this->stringQuery('status', 'Filter by exam workflow status.'),
                    $this->stringQuery('type', 'Filter by exam type.'),
                    $this->integerQuery('section_id', 'Filter by section.'),
                    $this->integerQuery('subject_id', 'Filter by subject.'),
                    $this->stringQuery('q', 'Search exam title.'),
                    $this->perPage(15),
                ],
                'response' => 'ExamCollection',
                'response_description' => 'Paginated exams visible to the caller.',
            ],
            'api.v1.exams.show' => [
                'tag' => 'Exams',
                'summary' => 'Get an examination',
                'response' => 'ExamResponse',
                'response_description' => 'Exam detail with marks when permitted.',
            ],
            'api.v1.lms.courses.index' => [
                'tag' => 'LMS',
                'summary' => 'List courses',
                'parameters' => [
                    $this->integerQuery('category_id', 'Filter by LMS category.'),
                    $this->stringQuery('type', 'Filter by course type.'),
                    $this->stringQuery('status', 'Filter by course status (non-managers are limited to published).'),
                    $this->stringQuery('q', 'Search title, code or description.'),
                    $this->perPage(15),
                ],
                'response' => 'CourseCollection',
                'response_description' => 'Paginated courses visible to the caller.',
            ],
            'api.v1.lms.courses.show' => [
                'tag' => 'LMS',
                'summary' => 'Get a course with modules and lessons',
                'response' => 'CourseResponse',
                'response_description' => 'Course detail; unpublished lessons are hidden unless the caller manages the course.',
            ],
            'api.v1.library.titles.index' => [
                'tag' => 'Library',
                'summary' => 'List library titles',
                'parameters' => [
                    $this->stringQuery('q', 'Search title, author, ISBN, publisher or category.'),
                    $this->stringQuery('category', 'Filter by category.'),
                    $this->booleanQuery('available_only', 'Only return titles with an available copy.'),
                    $this->perPage(15),
                ],
                'response' => 'LibraryTitleCollection',
                'response_description' => 'Paginated library catalogue.',
            ],
            'api.v1.library.titles.show' => [
                'tag' => 'Library',
                'summary' => 'Get a library title with copies',
                'response' => 'LibraryTitleResponse',
                'response_description' => 'Title detail with copy list and counts.',
            ],
            'api.v1.library.loans.index' => [
                'tag' => 'Library',
                'summary' => 'List circulation loans',
                'parameters' => [
                    $this->stringQuery('status', 'Filter by loan status.'),
                    $this->integerQuery('student_id', 'Filter by borrower student.'),
                    $this->booleanQuery('overdue', 'Only return overdue borrowed loans.'),
                    $this->stringQuery('q', 'Search barcode, title, author or borrower.'),
                    $this->perPage(15),
                ],
                'response' => 'LibraryLoanCollection',
                'response_description' => 'Paginated loan records.',
            ],
            'api.v1.library.loans.show' => [
                'tag' => 'Library',
                'summary' => 'Get a circulation loan',
                'response' => 'LibraryLoanResponse',
                'response_description' => 'Loan detail with copy, borrower and fine fields.',
            ],
            'api.v1.finance.invoices.index' => [
                'tag' => 'Finance',
                'summary' => 'List invoices',
                'parameters' => [
                    $this->integerQuery('student_id', 'Filter by student.'),
                    $this->stringQuery('status', 'Filter by invoice status.'),
                    $this->stringQuery('category', 'Filter by invoice category.'),
                    $this->stringQuery('q', 'Search invoice number, description or student.'),
                    $this->perPage(25),
                ],
                'response' => 'InvoiceCollection',
                'response_description' => 'Paginated invoices with student and payments.',
            ],
            'api.v1.finance.invoices.show' => [
                'tag' => 'Finance',
                'summary' => 'Get an invoice',
                'response' => 'InvoiceResponse',
                'response_description' => 'Invoice detail with ordered payments.',
            ],
            'api.v1.finance.payments.store' => [
                'tag' => 'Finance',
                'summary' => 'Submit a pending payment for an invoice',
                'description' => 'Records a pending payment only; the invoice balance changes after finance verification.',
                'request' => 'SubmitPaymentRequest',
                'response' => 'PaymentActionResponse',
                'status' => 201,
                'response_description' => 'Pending payment submitted.',
                'errors' => [409, 422],
            ],
            'api.v1.finance.payments.index' => [
                'tag' => 'Finance',
                'summary' => 'List payments',
                'parameters' => [
                    $this->stringQuery('status', 'Filter by payment status.'),
                    $this->stringQuery('method', 'Filter by payment method.'),
                    $this->integerQuery('student_id', 'Filter by student.'),
                    $this->stringQuery('q', 'Search reference, provider transaction or receipt.'),
                    $this->perPage(25),
                ],
                'response' => 'PaymentCollection',
                'response_description' => 'Paginated payment records.',
            ],
            'api.v1.finance.payments.verify' => [
                'tag' => 'Finance',
                'summary' => 'Verify a pending payment',
                'response' => 'PaymentActionResponse',
                'response_description' => 'Verified payment; invoice balance recalculated atomically.',
                'errors' => [422],
            ],
            'api.v1.finance.payments.reject' => [
                'tag' => 'Finance',
                'summary' => 'Reject a pending payment',
                'request' => 'RejectPaymentRequest',
                'response' => 'PaymentActionResponse',
                'response_description' => 'Rejected payment; invoice totals unchanged.',
                'errors' => [422],
            ],
            'api.v1.finance.payments.release-reference' => [
                'tag' => 'Finance',
                'summary' => 'Release a rejected payment\'s provider reference',
                'response' => 'PaymentActionResponse',
                'response_description' => 'Provider transaction reference cleared for reuse.',
                'errors' => [422],
            ],
            'api.v1.sms.outbox.index' => [
                'tag' => 'SMS',
                'summary' => 'List notification outbox messages',
                'parameters' => [
                    $this->stringQuery('status', 'Filter by outbox status.'),
                    $this->stringQuery('event', 'Filter by event type.'),
                    $this->stringQuery('q', 'Search recipient or body.'),
                    $this->perPage(25),
                ],
                'response' => 'OutboxCollection',
                'response_description' => 'Paginated notification outbox.',
            ],
            'api.v1.sms.outbox.show' => [
                'tag' => 'SMS',
                'summary' => 'Get an outbox message with SMS logs',
                'response' => 'OutboxResponse',
                'response_description' => 'Outbox message with delivery attempts.',
            ],
            'api.v1.sms.logs.index' => [
                'tag' => 'SMS',
                'summary' => 'List SMS logs',
                'parameters' => [
                    $this->stringQuery('provider', 'Filter by provider.'),
                    $this->stringQuery('status', 'Filter by SMS status.'),
                    $this->stringQuery('direction', 'Filter by direction.'),
                    $this->perPage(25),
                ],
                'response' => 'SmsLogCollection',
                'response_description' => 'Paginated SMS logs.',
            ],
            'api.v1.analytics.overview' => [
                'tag' => 'Analytics',
                'summary' => 'Get the school analytics overview',
                'parameters' => [
                    $this->booleanQuery('refresh', 'Force recomputation and re-cache the overview.'),
                ],
                'response' => 'AnalyticsOverviewResponse',
                'response_description' => 'Cached or fresh school indicators with freshness metadata.',
            ],
            'api.v1.portal.student.profile' => [
                'tag' => 'Portal',
                'summary' => 'Get the linked student profile',
                'response' => 'PortalStudentProfileResponse',
                'response_description' => 'Linked student profile and school.',
            ],
            'api.v1.portal.student.results' => [
                'tag' => 'Portal',
                'summary' => 'Get the linked student\'s published results',
                'parameters' => [
                    $this->integerQuery('academic_year_id', 'Academic year ID; current year when omitted.'),
                ],
                'response' => 'PortalResultsResponse',
                'response_description' => 'Annual and per-term published results.',
            ],
            'api.v1.portal.student.attendance' => [
                'tag' => 'Portal',
                'summary' => 'Get the linked student\'s attendance',
                'parameters' => [
                    $this->perPage(30),
                ],
                'response' => 'PortalAttendanceResponse',
                'response_description' => 'Attendance records with totals and percentage.',
            ],
            'api.v1.portal.student.courses' => [
                'tag' => 'Portal',
                'summary' => 'Get the linked student\'s LMS enrollments',
                'response' => 'PortalCoursesResponse',
                'response_description' => 'Enrollments and honest LMS fee status.',
            ],
            'api.v1.portal.student.library-loans' => [
                'tag' => 'Portal',
                'summary' => 'Get the linked student\'s library loans',
                'parameters' => [
                    $this->stringQuery('status', 'Filter by loan status.'),
                    $this->perPage(20),
                ],
                'response' => 'PortalLibraryLoansResponse',
                'response_description' => 'Loan history and active/overdue summary.',
            ],
            'api.v1.portal.student.invoices.index' => [
                'tag' => 'Portal',
                'summary' => 'Get the linked student\'s invoices',
                'response' => 'PortalInvoicesResponse',
                'response_description' => 'Own invoices with payments.',
            ],
            'api.v1.portal.student.invoices.show' => [
                'tag' => 'Portal',
                'summary' => 'Get one of the linked student\'s invoices',
                'response' => 'PortalInvoiceResponse',
                'response_description' => 'Own invoice detail.',
            ],
            'api.v1.portal.student.invoices.pay' => [
                'tag' => 'Portal',
                'summary' => 'Submit a pending payment for the linked student',
                'request' => 'SubmitPaymentRequest',
                'response' => 'PaymentActionResponse',
                'status' => 201,
                'response_description' => 'Pending payment submitted for finance verification.',
                'errors' => [409, 422],
            ],
            'api.v1.portal.student.invoices.initiate' => [
                'tag' => 'Portal',
                'summary' => 'Initiate an online payment for the linked student',
                'description' => 'Creates a pending payment in live or sandbox mode; never verifies the payment or moves the balance.',
                'request' => 'InitiatePaymentRequest',
                'response' => 'PaymentInitiateResponse',
                'status' => 201,
                'response_description' => 'Pending payment and gateway initiation metadata.',
                'errors' => [409, 422],
            ],
            'api.v1.portal.parent.children' => [
                'tag' => 'Portal',
                'summary' => 'List children linked to the guardian account',
                'response' => 'ParentChildrenResponse',
                'response_description' => 'Guardian summary and linked children.',
            ],
            'api.v1.portal.parent.results' => [
                'tag' => 'Portal',
                'summary' => 'Get a linked child\'s published results',
                'parameters' => [
                    $this->integerQuery('academic_year_id', 'Academic year ID; current year when omitted.'),
                ],
                'response' => 'PortalResultsResponse',
                'response_description' => 'Annual and per-term published results for a linked child.',
            ],
            'api.v1.portal.parent.attendance' => [
                'tag' => 'Portal',
                'summary' => 'Get a linked child\'s attendance',
                'parameters' => [
                    $this->perPage(30),
                ],
                'response' => 'PortalAttendanceResponse',
                'response_description' => 'Attendance records for a linked child.',
            ],
            'api.v1.portal.parent.library-loans' => [
                'tag' => 'Portal',
                'summary' => 'Get a linked child\'s library loans',
                'parameters' => [
                    $this->stringQuery('status', 'Filter by loan status.'),
                    $this->perPage(20),
                ],
                'response' => 'PortalLibraryLoansResponse',
                'response_description' => 'Loan history for a linked child.',
            ],
            'api.v1.portal.parent.invoices.index' => [
                'tag' => 'Portal',
                'summary' => 'Get a linked child\'s invoices',
                'response' => 'PortalInvoicesResponse',
                'response_description' => 'Invoices belonging to a linked child.',
            ],
            'api.v1.portal.parent.invoices.pay' => [
                'tag' => 'Portal',
                'summary' => 'Submit a pending payment for a linked child',
                'request' => 'SubmitPaymentRequest',
                'response' => 'PaymentActionResponse',
                'status' => 201,
                'response_description' => 'Pending payment submitted for finance verification.',
                'errors' => [409, 422],
            ],
            'api.v1.portal.parent.invoices.initiate' => [
                'tag' => 'Portal',
                'summary' => 'Initiate an online payment for a linked child',
                'description' => 'Creates a pending payment in live or sandbox mode; never verifies the payment or moves the balance.',
                'request' => 'InitiatePaymentRequest',
                'response' => 'PaymentInitiateResponse',
                'status' => 201,
                'response_description' => 'Pending payment and gateway initiation metadata.',
                'errors' => [409, 422],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function operation(Route $route, string $method, array $metadata): array
    {
        $name = (string) $route->getName();
        $middleware = $route->gatherMiddleware();
        $secured = $this->hasMiddleware($middleware, 'Authenticate:sanctum')
            || $this->hasMiddleware($middleware, 'auth:sanctum');
        $permission = $this->permissionFrom($middleware);
        $tenantScoped = $this->hasMiddleware($middleware, 'ResolveTenant');

        $parameters = [];

        foreach ($route->parameterNames() as $parameter) {
            $parameters[] = [
                'name' => $parameter,
                'in' => 'path',
                'required' => true,
                'description' => 'Route-bound resource identifier.',
                'schema' => ['type' => 'integer'],
            ];
        }

        foreach ($metadata['parameters'] ?? [] as $parameter) {
            $parameters[] = $parameter;
        }

        $responseStatus = (string) ($metadata['status'] ?? 200);
        $responses = [
            $responseStatus => [
                'description' => (string) ($metadata['response_description'] ?? 'Successful response.'),
                'content' => [
                    'application/json' => [
                        'schema' => $this->ref((string) $metadata['response']),
                    ],
                ],
            ],
        ];

        if ($secured) {
            $responses['401'] = $this->responseRef('Unauthorized');
            $responses['403'] = $this->responseRef('Forbidden');
        }

        if ($route->parameterNames() !== []) {
            $responses['404'] = $this->responseRef('NotFound');
        }

        $errorResponseNames = [
            403 => 'Forbidden',
            404 => 'NotFound',
            409 => 'Conflict',
            422 => 'ValidationFailed',
            503 => 'ServiceUnavailable',
        ];

        foreach ($metadata['errors'] ?? [] as $status) {
            if (isset($metadata['error_schemas'][$status])) {
                $responses[(string) $status] = [
                    'description' => $errorResponseNames[$status],
                    'content' => [
                        'application/json' => [
                            'schema' => $this->ref((string) $metadata['error_schemas'][$status]),
                        ],
                    ],
                ];

                continue;
            }

            $responses[(string) $status] = $this->responseRef($errorResponseNames[$status]);
        }

        $responses['429'] = $this->responseRef('TooManyRequests');
        ksort($responses);

        $operation = [
            'operationId' => Str::camel(str_replace(['.', '-'], ' ', substr($name, strlen('api.v1.')))),
            'tags' => [(string) $metadata['tag']],
            'summary' => (string) $metadata['summary'],
            'description' => (string) ($metadata['description'] ?? $metadata['summary']),
            'x-route-name' => $name,
            'x-tenant-scoped' => $tenantScoped,
            'security' => $secured ? [['bearerAuth' => []]] : [],
        ];

        if ($permission !== null) {
            $operation['x-permission'] = $permission;
        }

        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }

        if (isset($metadata['request'])) {
            $operation['requestBody'] = [
                'required' => true,
                'content' => [
                    'application/json' => [
                        'schema' => $this->ref((string) $metadata['request']),
                    ],
                ],
            ];
        }

        $operation['responses'] = $responses;

        return $operation;
    }

    /**
     * @return array<string, string>
     */
    private function reusableResponses(): array
    {
        $json = fn (string $schema): array => [
            'content' => [
                'application/json' => [
                    'schema' => $this->ref($schema),
                ],
            ],
        ];

        return [
            'Unauthorized' => [
                'description' => 'Bearer token missing, invalid, expired, suspended or lacking the api ability.',
                ...$json('MessageResponse'),
            ],
            'Forbidden' => [
                'description' => 'Request forbidden; the message explains the permission, ownership or account reason.',
                ...$json('MessageResponse'),
            ],
            'NotFound' => [
                'description' => 'Resource does not exist or belongs to another school.',
                ...$json('MessageResponse'),
            ],
            'Conflict' => [
                'description' => 'Request conflicts with current resource state, such as an already paid invoice.',
                ...$json('MessageResponse'),
            ],
            'ValidationFailed' => [
                'description' => 'Validation failed; the message summarises the errors object.',
                ...$json('ValidationErrorResponse'),
            ],
            'TooManyRequests' => [
                'description' => 'Rate limit exceeded.',
                ...$json('MessageResponse'),
            ],
            'ServiceUnavailable' => [
                'description' => 'API dependency unavailable; health reports degraded when the database is down.',
                ...$json('HealthResponse'),
            ],
        ];
    }

    /**
     * @param  array<int, mixed>  $middleware
     */
    private function hasMiddleware(array $middleware, string $needle): bool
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
    private function permissionFrom(array $middleware): ?string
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

    private function pathFor(Route $route): string
    {
        $path = Str::after($route->uri(), 'api/v1');

        return $path === '' ? '/' : '/'.ltrim($path, '/');
    }

    /**
     * @return array<int, string>
     */
    private function methodsFor(Route $route): array
    {
        return array_values(array_filter(
            $route->methods(),
            fn (string $method): bool => $method !== 'HEAD',
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function responseRef(string $name): array
    {
        return ['$ref' => '#/components/responses/'.$name];
    }

    /**
     * @return array<string, mixed>
     */
    private function ref(string $schema): array
    {
        return ['$ref' => '#/components/schemas/'.$schema];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function nullable(string $type, array $extra = []): array
    {
        return array_merge(['type' => [$type, 'null']], $extra);
    }

    /**
     * @return array<string, mixed>
     */
    private function nullableRef(string $schema): array
    {
        return ['anyOf' => [$this->ref($schema), ['type' => 'null']]];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  array<int, string>  $required
     * @return array<string, mixed>
     */
    private function object(array $properties, array $required = []): array
    {
        $schema = [
            'type' => 'object',
            'properties' => $properties,
        ];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  array<int, string>  $required
     * @return array<string, mixed>
     */
    private function nullableObject(array $properties, array $required = []): array
    {
        $schema = $this->object($properties, $required);
        $schema['type'] = ['object', 'null'];

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private function paginated(string $itemSchema): array
    {
        return $this->object([
            'data' => ['type' => 'array', 'items' => $this->ref($itemSchema)],
            'links' => $this->ref('PaginationLinks'),
            'meta' => $this->ref('PaginationMeta'),
        ], ['data', 'links', 'meta']);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function stringQuery(string $name, string $description, array $extra = []): array
    {
        return [
            'name' => $name,
            'in' => 'query',
            'required' => false,
            'description' => $description,
            'schema' => array_merge(['type' => 'string'], $extra),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function integerQuery(string $name, string $description): array
    {
        return [
            'name' => $name,
            'in' => 'query',
            'required' => false,
            'description' => $description,
            'schema' => ['type' => 'integer', 'minimum' => 1],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function booleanQuery(string $name, string $description): array
    {
        return [
            'name' => $name,
            'in' => 'query',
            'required' => false,
            'description' => $description,
            'schema' => ['type' => 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function perPage(int $default): array
    {
        return [
            'name' => 'per_page',
            'in' => 'query',
            'required' => false,
            'description' => 'Page size (1-100).',
            'schema' => [
                'type' => 'integer',
                'minimum' => 1,
                'maximum' => 100,
                'default' => $default,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function schemas(): array
    {
        return array_merge(
            $this->coreSchemas(),
            $this->academicSchemas(),
            $this->studentStaffSchemas(),
            $this->attendanceExamSchemas(),
            $this->lmsLibrarySchemas(),
            $this->financeSmsSchemas(),
            $this->portalSchemas(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function coreSchemas(): array
    {
        $nullableDateTime = $this->nullable('string', ['format' => 'date-time']);

        return [
            'MessageResponse' => $this->object([
                'message' => ['type' => 'string'],
            ], ['message']),
            'ValidationErrorResponse' => $this->object([
                'message' => ['type' => 'string'],
                'errors' => [
                    'type' => 'object',
                    'additionalProperties' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                    ],
                ],
            ], ['message', 'errors']),
            'HealthResponse' => $this->object([
                'status' => ['type' => 'string', 'enum' => ['ok', 'degraded']],
                'api_version' => ['type' => 'string', 'enum' => ['v1']],
                'database' => ['type' => 'string', 'enum' => ['connected', 'unavailable']],
                'timestamp' => ['type' => 'string', 'format' => 'date-time'],
            ], ['status', 'api_version', 'database', 'timestamp']),
            'OpenApiDocument' => [
                'type' => 'object',
                'description' => 'OpenAPI 3.1 document; see the root object keys for the full contract.',
                'additionalProperties' => true,
            ],
            'PaginationLink' => $this->object([
                'url' => $this->nullable('string'),
                'label' => ['type' => 'string'],
                'active' => ['type' => 'boolean'],
            ], ['url', 'label', 'active']),
            'PaginationLinks' => $this->object([
                'first' => $this->nullable('string'),
                'last' => $this->nullable('string'),
                'prev' => $this->nullable('string'),
                'next' => $this->nullable('string'),
            ], ['first', 'last', 'prev', 'next']),
            'PaginationMeta' => $this->object([
                'current_page' => ['type' => 'integer'],
                'from' => $this->nullable('integer'),
                'last_page' => ['type' => 'integer'],
                'links' => [
                    'type' => 'array',
                    'items' => $this->ref('PaginationLink'),
                ],
                'path' => ['type' => 'string'],
                'per_page' => ['type' => 'integer'],
                'to' => $this->nullable('integer'),
                'total' => ['type' => 'integer'],
            ], ['current_page', 'from', 'last_page', 'links', 'path', 'per_page', 'to', 'total']),
            'SimplePaginationMeta' => $this->object([
                'current_page' => ['type' => 'integer'],
                'per_page' => ['type' => 'integer'],
                'total' => ['type' => 'integer'],
                'last_page' => ['type' => 'integer'],
            ], ['current_page', 'per_page', 'total', 'last_page']),
            'LoginRequest' => $this->object([
                'login' => ['type' => 'string', 'maxLength' => 255],
                'password' => ['type' => 'string', 'format' => 'password'],
                'device_name' => $this->nullable('string', ['maxLength' => 100]),
                'two_factor_code' => $this->nullable('string', ['maxLength' => 30]),
            ], ['login', 'password']),
            'SubmitPaymentRequest' => $this->object([
                'amount' => ['type' => 'number', 'minimum' => 0.01],
                'method' => ['type' => 'string', 'enum' => Payment::METHODS],
                'provider_transaction_id' => $this->nullable('string', ['maxLength' => 120]),
                'reference' => $this->nullable('string', ['maxLength' => 120]),
                'payer_phone' => $this->nullable('string', ['maxLength' => 30]),
                'paid_at' => $this->nullable('string', ['format' => 'date-time']),
                'notes' => $this->nullable('string', ['maxLength' => 500]),
            ], ['amount', 'method']),
            'RejectPaymentRequest' => $this->object([
                'rejection_reason' => ['type' => 'string', 'maxLength' => 500],
            ], ['rejection_reason']),
            'InitiatePaymentRequest' => $this->object([
                'amount' => ['type' => 'number', 'minimum' => 0.01],
                'payer_phone' => $this->nullable('string', ['maxLength' => 30]),
            ], ['amount']),
            'Token' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'abilities' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
                'current' => ['type' => 'boolean'],
                'last_used_at' => $nullableDateTime,
                'expires_at' => $nullableDateTime,
                'created_at' => $nullableDateTime,
            ], ['id', 'name', 'abilities', 'current', 'last_used_at', 'expires_at', 'created_at']),
            'TokenListResponse' => $this->object([
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('Token'),
                ],
            ], ['data']),
            'LogoutAllResponse' => $this->object([
                'message' => ['type' => 'string'],
                'revoked' => ['type' => 'integer'],
            ], ['message', 'revoked']),
            'RoleSummary' => $this->object([
                'slug' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'scope' => ['type' => 'string'],
                'school_id' => $this->nullable('integer'),
            ], ['slug', 'name', 'scope', 'school_id']),
            'User' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'username' => ['type' => 'string'],
                'email' => ['type' => 'string'],
                'phone' => $this->nullable('string'),
                'status' => ['type' => 'string'],
                'locale' => ['type' => 'string'],
                'school_id' => $this->nullable('integer'),
                'must_change_password' => ['type' => 'boolean'],
                'two_factor_enabled' => ['type' => 'boolean'],
                'two_factor_enrollment_required' => ['type' => 'boolean'],
                'last_login_at' => $nullableDateTime,
                'primary_role' => $this->nullable('string'),
                'roles' => [
                    'type' => 'array',
                    'items' => $this->ref('RoleSummary'),
                ],
                'permissions' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
                'school' => $this->nullableRef('School'),
                'created_at' => $nullableDateTime,
            ], [
                'id', 'name', 'username', 'email', 'phone', 'status', 'locale', 'school_id',
                'must_change_password', 'two_factor_enabled', 'two_factor_enrollment_required',
                'last_login_at', 'primary_role', 'permissions', 'created_at',
            ]),
            'LoginResponse' => $this->object([
                'token_type' => ['type' => 'string', 'enum' => ['Bearer']],
                'token' => ['type' => 'string'],
                'expires_at' => $nullableDateTime,
                'user' => $this->ref('User'),
            ], ['token_type', 'token', 'expires_at', 'user']),
            'UserResponse' => $this->object([
                'data' => $this->ref('User'),
            ], ['data']),
            'SchoolSettings' => $this->object([
                'currency' => ['type' => 'string'],
                'lms_access_fee' => ['type' => 'number'],
                'lms_fee_required_for_paid_courses' => ['type' => 'boolean'],
                'promotion_min_average' => ['type' => 'number'],
                'promotion_min_attendance' => ['type' => 'number'],
                'attendance_absence_alert' => ['type' => 'boolean'],
            ], [
                'currency', 'lms_access_fee', 'lms_fee_required_for_paid_courses',
                'promotion_min_average', 'promotion_min_attendance', 'attendance_absence_alert',
            ]),
            'School' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'code' => ['type' => 'string'],
                'slug' => ['type' => 'string'],
                'registration_number' => $this->nullable('string'),
                'type' => $this->nullable('string'),
                'description' => $this->nullable('string'),
                'region' => $this->nullable('string'),
                'zone' => $this->nullable('string'),
                'woreda' => $this->nullable('string'),
                'city' => $this->nullable('string'),
                'address' => $this->nullable('string'),
                'telephone' => $this->nullable('string'),
                'official_email' => $this->nullable('string'),
                'website' => $this->nullable('string'),
                'principal_name' => $this->nullable('string'),
                'established_year' => $this->nullable('integer'),
                'status' => ['type' => 'string'],
                'settings' => $this->ref('SchoolSettings'),
            ], [
                'id', 'name', 'code', 'slug', 'registration_number', 'type', 'description',
                'region', 'zone', 'woreda', 'city', 'address', 'telephone', 'official_email',
                'website', 'principal_name', 'established_year', 'status', 'settings',
            ]),
            'SchoolResponse' => $this->object([
                'data' => $this->ref('School'),
            ], ['data']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function academicSchemas(): array
    {
        return [
            'Term' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'sequence' => ['type' => 'integer'],
                'start_date' => $this->nullable('string', ['format' => 'date']),
                'end_date' => $this->nullable('string', ['format' => 'date']),
                'is_current' => ['type' => 'boolean'],
            ], ['id', 'name', 'sequence', 'start_date', 'end_date', 'is_current']),
            'AcademicYear' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'start_date' => $this->nullable('string', ['format' => 'date']),
                'end_date' => $this->nullable('string', ['format' => 'date']),
                'is_current' => ['type' => 'boolean'],
                'status' => ['type' => 'string'],
                'terms' => [
                    'type' => 'array',
                    'items' => $this->ref('Term'),
                ],
            ], ['id', 'name', 'start_date', 'end_date', 'is_current', 'status', 'terms']),
            'AcademicYearsResponse' => $this->object([
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('AcademicYear'),
                ],
            ], ['data']),
            'Section' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'capacity' => $this->nullable('integer'),
            ], ['id', 'name']),
            'GradeLevelSummary' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'level' => ['type' => 'integer'],
            ], ['id', 'name', 'level']),
            'GradeLevel' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'level' => ['type' => 'integer'],
                'status' => ['type' => 'string'],
                'sections' => [
                    'type' => 'array',
                    'items' => $this->ref('Section'),
                ],
            ], ['id', 'name', 'level', 'status', 'sections']),
            'GradeLevelsResponse' => $this->object([
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('GradeLevel'),
                ],
            ], ['data']),
            'SubjectSummary' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'code' => ['type' => 'string'],
            ], ['id', 'name', 'code']),
            'Subject' => $this->object([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'code' => ['type' => 'string'],
                'category' => $this->nullable('string'),
                'credit' => $this->nullable('number'),
                'grade_level_id' => $this->nullable('integer'),
                'grade_level' => $this->nullableRef('GradeLevelSummary'),
                'status' => ['type' => 'string'],
            ], ['id', 'name', 'code', 'category', 'credit', 'grade_level_id', 'grade_level', 'status']),
            'SubjectsResponse' => $this->object([
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('Subject'),
                ],
            ], ['data']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function studentStaffSchemas(): array
    {
        $nullableDateTime = $this->nullable('string', ['format' => 'date-time']);

        return [
            'Enrollment' => $this->object([
                'id' => ['type' => 'integer'],
                'academic_year_id' => ['type' => 'integer'],
                'grade_level_id' => ['type' => 'integer'],
                'section_id' => $this->nullable('integer'),
                'roll_number' => $this->nullable('string'),
                'status' => ['type' => 'string'],
                'enrolled_on' => $this->nullable('string', ['format' => 'date']),
                'grade_level' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'level' => ['type' => 'integer'],
                ], ['id', 'name', 'level']),
                'section' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ], ['id', 'name']),
            ], [
                'id', 'academic_year_id', 'grade_level_id', 'section_id', 'roll_number',
                'status', 'enrolled_on', 'grade_level', 'section',
            ]),
            'GuardianSummary' => $this->object([
                'id' => ['type' => 'integer'],
                'full_name' => ['type' => 'string'],
                'phone' => $this->nullable('string'),
                'email' => $this->nullable('string'),
                'relationship' => $this->nullable('string'),
                'is_primary' => ['type' => 'boolean'],
                'is_emergency' => ['type' => 'boolean'],
                'phone_verified' => ['type' => 'boolean'],
            ], [
                'id', 'full_name', 'phone', 'email', 'relationship', 'is_primary',
                'is_emergency', 'phone_verified',
            ]),
            'Student' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'user_id' => $this->nullable('integer'),
                'student_number' => ['type' => 'string'],
                'registration_number' => $this->nullable('string'),
                'first_name' => ['type' => 'string'],
                'middle_name' => $this->nullable('string'),
                'last_name' => ['type' => 'string'],
                'full_name' => ['type' => 'string'],
                'gender' => $this->nullable('string'),
                'date_of_birth' => $this->nullable('string', ['format' => 'date']),
                'nationality' => $this->nullable('string'),
                'region' => $this->nullable('string'),
                'city' => $this->nullable('string'),
                'address' => $this->nullable('string'),
                'admission_date' => $this->nullable('string', ['format' => 'date']),
                'status' => ['type' => 'string'],
                'active_enrollment' => $this->nullableRef('Enrollment'),
                'guardians' => [
                    'type' => 'array',
                    'items' => $this->ref('GuardianSummary'),
                ],
                'created_at' => $nullableDateTime,
                'updated_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'user_id', 'student_number', 'registration_number', 'first_name', 'middle_name',
                'last_name', 'full_name', 'gender', 'date_of_birth', 'nationality', 'region',
                'city', 'address', 'admission_date', 'status', 'created_at', 'updated_at',
            ]),
            'StudentResponse' => $this->object([
                'data' => $this->ref('Student'),
            ], ['data']),
            'StudentCollection' => $this->paginated('Student'),
            'StudentSummary' => $this->object([
                'id' => ['type' => 'integer'],
                'student_number' => ['type' => 'string'],
                'full_name' => ['type' => 'string'],
                'grade_level' => $this->nullable('string'),
                'section' => $this->nullable('string'),
            ], ['id', 'student_number', 'full_name', 'grade_level', 'section']),
            'GradeDescriptor' => $this->object([
                'grade' => ['type' => 'string'],
                'remark' => $this->nullable('string'),
                'grade_point' => $this->nullable('number'),
            ], ['grade', 'remark', 'grade_point']),
            'ResultsSummary' => $this->object([
                'rows' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => true,
                    ],
                ],
                'average' => $this->nullable('number'),
                'grade' => $this->nullableRef('GradeDescriptor'),
                'total_obtained' => ['type' => 'number'],
                'total_maximum' => ['type' => 'number'],
            ], ['rows', 'average', 'grade', 'total_obtained', 'total_maximum']),
            'StudentResultsResponse' => $this->object([
                'data' => $this->object([
                    'student' => $this->ref('Student'),
                    'academic_year_id' => $this->nullable('integer'),
                    'academic_term_id' => $this->nullable('integer'),
                    'summary' => $this->ref('ResultsSummary'),
                    'attendance_rate' => $this->nullable('number'),
                ], [
                    'student', 'academic_year_id', 'academic_term_id', 'summary', 'attendance_rate',
                ]),
            ], ['data']),
            'Teacher' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'user_id' => $this->nullable('integer'),
                'employee_no' => ['type' => 'string'],
                'first_name' => ['type' => 'string'],
                'middle_name' => $this->nullable('string'),
                'last_name' => ['type' => 'string'],
                'full_name' => ['type' => 'string'],
                'gender' => $this->nullable('string'),
                'phone' => $this->nullable('string'),
                'email' => $this->nullable('string'),
                'qualification' => $this->nullable('string'),
                'specialization' => $this->nullable('string'),
                'employment_date' => $this->nullable('string', ['format' => 'date']),
                'status' => ['type' => 'string'],
                'assignments' => [
                    'type' => 'array',
                    'items' => $this->object([
                        'id' => ['type' => 'integer'],
                        'subject_id' => ['type' => 'integer'],
                        'grade_level_id' => ['type' => 'integer'],
                        'section_id' => ['type' => 'integer'],
                        'academic_year_id' => ['type' => 'integer'],
                    ], ['id', 'subject_id', 'grade_level_id', 'section_id', 'academic_year_id']),
                ],
                'created_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'user_id', 'employee_no', 'first_name', 'middle_name',
                'last_name', 'full_name', 'gender', 'phone', 'email', 'qualification',
                'specialization', 'employment_date', 'status', 'created_at',
            ]),
            'TeacherCollection' => $this->paginated('Teacher'),
            'Staff' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'user_id' => $this->nullable('integer'),
                'employee_no' => ['type' => 'string'],
                'first_name' => ['type' => 'string'],
                'middle_name' => $this->nullable('string'),
                'last_name' => ['type' => 'string'],
                'full_name' => ['type' => 'string'],
                'gender' => $this->nullable('string'),
                'phone' => $this->nullable('string'),
                'email' => $this->nullable('string'),
                'department' => $this->nullable('string'),
                'position' => $this->nullable('string'),
                'employment_type' => $this->nullable('string'),
                'employment_date' => $this->nullable('string', ['format' => 'date']),
                'status' => ['type' => 'string'],
                'created_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'user_id', 'employee_no', 'first_name', 'middle_name',
                'last_name', 'full_name', 'gender', 'phone', 'email', 'department', 'position',
                'employment_type', 'employment_date', 'status', 'created_at',
            ]),
            'StaffCollection' => $this->paginated('Staff'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceExamSchemas(): array
    {
        $nullableDateTime = $this->nullable('string', ['format' => 'date-time']);

        return [
            'AttendanceSessionSummary' => $this->object([
                'id' => ['type' => 'integer'],
                'date' => $this->nullable('string', ['format' => 'date']),
                'session_label' => $this->nullable('string'),
                'status' => ['type' => 'string'],
                'subject' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ], ['id', 'name']),
            ], ['id', 'date', 'session_label', 'status', 'subject']),
            'AttendanceRecord' => $this->object([
                'id' => ['type' => 'integer'],
                'attendance_session_id' => ['type' => 'integer'],
                'student_id' => ['type' => 'integer'],
                'status' => ['type' => 'string'],
                'remarks' => $this->nullable('string'),
                'student' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'student_number' => ['type' => 'string'],
                    'full_name' => ['type' => 'string'],
                ], ['id', 'student_number', 'full_name']),
                'session' => $this->nullableRef('AttendanceSessionSummary'),
                'created_at' => $nullableDateTime,
            ], ['id', 'attendance_session_id', 'student_id', 'status', 'remarks', 'created_at']),
            'AttendanceSessionDetail' => $this->object([
                'id' => ['type' => 'integer'],
                'date' => $this->nullable('string', ['format' => 'date']),
                'session_label' => $this->nullable('string'),
                'status' => ['type' => 'string'],
                'revision' => ['type' => 'integer'],
                'submitted_at' => $nullableDateTime,
                'locked_at' => $nullableDateTime,
                'subject' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'code' => ['type' => 'string'],
                ], ['id', 'name', 'code']),
                'section' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'grade_level' => $this->nullableObject([
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                    ], ['id', 'name']),
                ], ['id', 'name', 'grade_level']),
                'teacher' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'full_name' => ['type' => 'string'],
                ], ['id', 'full_name']),
                'records' => [
                    'type' => 'array',
                    'items' => $this->ref('AttendanceRecord'),
                ],
            ], [
                'id', 'date', 'session_label', 'status', 'revision', 'submitted_at', 'locked_at',
                'subject', 'section', 'teacher', 'records',
            ]),
            'AttendanceSessionResponse' => $this->object([
                'data' => $this->ref('AttendanceSessionDetail'),
            ], ['data']),
            'AttendanceSyncRequest' => $this->object([
                'idempotency_key' => ['type' => 'string', 'maxLength' => 100, 'pattern' => '^[A-Za-z0-9._:-]+$'],
                'base_revision' => ['type' => 'integer', 'minimum' => 0],
                'base_session_id' => $this->nullable('integer', ['minimum' => 1]),
                'section_id' => ['type' => 'integer', 'minimum' => 1],
                'subject_id' => $this->nullable('integer', ['minimum' => 1]),
                'date' => ['type' => 'string', 'format' => 'date'],
                'session_label' => $this->nullable('string', ['maxLength' => 40]),
                'remarks' => $this->nullable('object', [
                    'additionalProperties' => ['type' => ['string', 'null'], 'maxLength' => 255],
                ]),
                'statuses' => [
                    'type' => 'object',
                    'minProperties' => 1,
                    'additionalProperties' => ['type' => 'string', 'enum' => AttendanceRecord::STATUSES],
                ],
            ], ['idempotency_key', 'base_revision', 'section_id', 'date', 'statuses']),
            'AttendanceSyncAlerts' => $this->object([
                'queued' => ['type' => 'integer'],
                'skipped' => ['type' => 'integer'],
                'in_app' => ['type' => 'integer'],
            ], ['queued', 'skipped', 'in_app']),
            'AttendanceSyncResponse' => $this->object([
                'message' => ['type' => 'string'],
                'data' => $this->object([
                    'status' => ['type' => 'string', 'enum' => ['applied', 'replayed']],
                    'replayed' => ['type' => 'boolean'],
                    'created' => ['type' => 'boolean'],
                    'idempotency_key' => ['type' => 'string'],
                    'alerts' => $this->ref('AttendanceSyncAlerts'),
                    'session' => $this->ref('AttendanceSessionDetail'),
                ], ['status', 'replayed', 'created', 'idempotency_key', 'alerts', 'session']),
            ], ['message', 'data']),
            'AttendanceSyncConflictResponse' => $this->object([
                'message' => ['type' => 'string'],
                'code' => [
                    'type' => 'string',
                    'enum' => [
                        AttendanceSyncService::CONFLICT_SESSION_LOCKED,
                        AttendanceSyncService::CONFLICT_SESSION_CHANGED,
                        AttendanceSyncService::CONFLICT_ROSTER_CHANGED,
                        AttendanceSyncService::CONFLICT_IDEMPOTENCY,
                    ],
                ],
                'base_revision' => ['type' => 'integer'],
                'server_revision' => $this->nullable('integer'),
                'server_session' => $this->nullableRef('AttendanceSessionDetail'),
            ], ['message', 'code', 'base_revision', 'server_revision', 'server_session']),
            'AttendanceTotals' => $this->object([
                'present' => ['type' => 'integer'],
                'late' => ['type' => 'integer'],
                'absent' => ['type' => 'integer'],
                'excused' => ['type' => 'integer'],
                'total' => ['type' => 'integer'],
            ], ['present', 'late', 'absent', 'excused', 'total']),
            'AttendanceStudentResponse' => $this->object([
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('AttendanceRecord'),
                ],
                'meta' => $this->object([
                    'current_page' => ['type' => 'integer'],
                    'per_page' => ['type' => 'integer'],
                    'total' => ['type' => 'integer'],
                    'last_page' => ['type' => 'integer'],
                    'student' => $this->object([
                        'id' => ['type' => 'integer'],
                        'student_number' => ['type' => 'string'],
                        'full_name' => ['type' => 'string'],
                    ], ['id', 'student_number', 'full_name']),
                    'totals' => $this->ref('AttendanceTotals'),
                    'percentage' => $this->nullable('number'),
                ], [
                    'current_page', 'per_page', 'total', 'last_page', 'student', 'totals', 'percentage',
                ]),
            ], ['data', 'meta']),
            'ExamMark' => $this->object([
                'id' => ['type' => 'integer'],
                'student_id' => ['type' => 'integer'],
                'marks_obtained' => $this->nullable('number'),
                'is_absent' => ['type' => 'boolean'],
                'remarks' => $this->nullable('string'),
            ], ['id', 'student_id', 'marks_obtained', 'is_absent', 'remarks']),
            'Exam' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'academic_year_id' => ['type' => 'integer'],
                'academic_term_id' => $this->nullable('integer'),
                'grade_level_id' => ['type' => 'integer'],
                'section_id' => ['type' => 'integer'],
                'subject_id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'type' => ['type' => 'string'],
                'exam_date' => $this->nullable('string', ['format' => 'date']),
                'max_marks' => ['type' => 'number'],
                'pass_marks' => ['type' => 'number'],
                'weight' => ['type' => 'number'],
                'duration_minutes' => $this->nullable('integer'),
                'instructions' => $this->nullable('string'),
                'status' => ['type' => 'string'],
                'published_at' => $nullableDateTime,
                'locked_at' => $nullableDateTime,
                'subject' => $this->nullableRef('SubjectSummary'),
                'section' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ], ['id', 'name']),
                'grade_level' => $this->nullableRef('GradeLevelSummary'),
                'academic_term' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ], ['id', 'name']),
                'marks_count' => ['type' => 'integer'],
                'marks' => [
                    'type' => 'array',
                    'items' => $this->ref('ExamMark'),
                ],
                'created_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'academic_year_id', 'academic_term_id', 'grade_level_id',
                'section_id', 'subject_id', 'title', 'type', 'exam_date', 'max_marks',
                'pass_marks', 'weight', 'duration_minutes', 'instructions', 'status',
                'published_at', 'locked_at', 'created_at',
            ]),
            'ExamResponse' => $this->object([
                'data' => $this->ref('Exam'),
            ], ['data']),
            'ExamCollection' => $this->paginated('Exam'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lmsLibrarySchemas(): array
    {
        $nullableDateTime = $this->nullable('string', ['format' => 'date-time']);

        return [
            'CourseLesson' => $this->object([
                'id' => ['type' => 'integer'],
                'course_module_id' => $this->nullable('integer'),
                'title' => ['type' => 'string'],
                'lesson_type' => ['type' => 'string'],
                'content' => $this->nullable('string'),
                'video_url' => $this->nullable('string'),
                'position' => ['type' => 'integer'],
                'duration_minutes' => $this->nullable('integer'),
                'is_published' => ['type' => 'boolean'],
            ], [
                'id', 'course_module_id', 'title', 'lesson_type', 'content', 'video_url',
                'position', 'duration_minutes', 'is_published',
            ]),
            'CourseModule' => $this->object([
                'id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'description' => $this->nullable('string'),
                'position' => ['type' => 'integer'],
            ], ['id', 'title', 'description', 'position']),
            'Course' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'code' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'description' => $this->nullable('string'),
                'objectives' => $this->nullable('string'),
                'prerequisites' => $this->nullable('string'),
                'is_free' => ['type' => 'boolean'],
                'price' => ['type' => 'number'],
                'currency' => ['type' => 'string'],
                'requires_payment' => ['type' => 'boolean'],
                'course_type' => ['type' => 'string'],
                'duration_hours' => $this->nullable('integer'),
                'status' => ['type' => 'string'],
                'published_at' => $nullableDateTime,
                'category' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'title' => ['type' => 'string'],
                ], ['id', 'title']),
                'subject' => $this->nullableRef('SubjectSummary'),
                'grade_level' => $this->nullableRef('GradeLevelSummary'),
                'instructor' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'full_name' => ['type' => 'string'],
                ], ['id', 'full_name']),
                'lessons_count' => ['type' => 'integer'],
                'enrollments_count' => ['type' => 'integer'],
                'lessons' => [
                    'type' => 'array',
                    'items' => $this->ref('CourseLesson'),
                ],
                'modules' => [
                    'type' => 'array',
                    'items' => $this->ref('CourseModule'),
                ],
                'created_at' => $nullableDateTime,
                'updated_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'code', 'title', 'description', 'objectives',
                'prerequisites', 'is_free', 'price', 'currency', 'requires_payment',
                'course_type', 'duration_hours', 'status', 'published_at', 'created_at', 'updated_at',
            ]),
            'CourseResponse' => $this->object([
                'data' => $this->ref('Course'),
            ], ['data']),
            'CourseCollection' => $this->paginated('Course'),
            'LibraryCopy' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'library_title_id' => ['type' => 'integer'],
                'barcode' => ['type' => 'string'],
                'status' => ['type' => 'string'],
                'status_label' => ['type' => 'string'],
                'shelf_location' => $this->nullable('string'),
                'title' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'title' => ['type' => 'string'],
                    'author' => $this->nullable('string'),
                    'isbn' => $this->nullable('string'),
                    'category' => $this->nullable('string'),
                    'loan_days' => ['type' => 'integer'],
                    'max_renews' => ['type' => 'integer'],
                    'fine_per_day' => ['type' => 'number'],
                ], [
                    'id', 'title', 'author', 'isbn', 'category', 'loan_days', 'max_renews', 'fine_per_day',
                ]),
                'created_at' => $nullableDateTime,
                'updated_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'library_title_id', 'barcode', 'status', 'status_label',
                'shelf_location', 'created_at', 'updated_at',
            ]),
            'LibraryTitle' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'author' => $this->nullable('string'),
                'publisher' => $this->nullable('string'),
                'isbn' => $this->nullable('string'),
                'category' => $this->nullable('string'),
                'description' => $this->nullable('string'),
                'loan_days' => ['type' => 'integer'],
                'max_renews' => ['type' => 'integer'],
                'fine_per_day' => ['type' => 'number'],
                'replacement_fee' => ['type' => 'number'],
                'accrue_fines_daily' => ['type' => 'boolean'],
                'copies_count' => ['type' => 'integer'],
                'available_copies_count' => ['type' => 'integer'],
                'copies' => [
                    'type' => 'array',
                    'items' => $this->ref('LibraryCopy'),
                ],
                'created_at' => $nullableDateTime,
                'updated_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'title', 'author', 'publisher', 'isbn', 'category',
                'description', 'loan_days', 'max_renews', 'fine_per_day', 'replacement_fee',
                'accrue_fines_daily', 'created_at', 'updated_at',
            ]),
            'LibraryTitleResponse' => $this->object([
                'data' => $this->ref('LibraryTitle'),
            ], ['data']),
            'LibraryTitleCollection' => $this->paginated('LibraryTitle'),
            'LibraryLoan' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'library_copy_id' => ['type' => 'integer'],
                'student_id' => ['type' => 'integer'],
                'status' => ['type' => 'string'],
                'status_label' => ['type' => 'string'],
                'borrowed_at' => $nullableDateTime,
                'due_date' => $this->nullable('string', ['format' => 'date']),
                'returned_at' => $nullableDateTime,
                'lost_at' => $nullableDateTime,
                'renewal_count' => ['type' => 'integer'],
                'max_renews' => $this->nullable('integer'),
                'last_renewed_at' => $nullableDateTime,
                'fine_amount' => ['type' => 'number'],
                'fine_invoice_id' => $this->nullable('integer'),
                'accrued_fine_days' => ['type' => 'integer'],
                'notes' => $this->nullable('string'),
                'is_overdue' => ['type' => 'boolean'],
                'days_overdue' => ['type' => 'integer'],
                'estimated_fine' => ['type' => 'number'],
                'can_renew' => ['type' => 'boolean'],
                'copy' => $this->nullableRef('LibraryCopy'),
                'student' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'student_number' => ['type' => 'string'],
                    'full_name' => ['type' => 'string'],
                ], ['id', 'student_number', 'full_name']),
                'issuer' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ], ['id', 'name']),
                'returner' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ], ['id', 'name']),
                'lost_reporter' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ], ['id', 'name']),
                'fine_invoice' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'invoice_number' => ['type' => 'string'],
                    'category' => $this->nullable('string'),
                    'amount' => ['type' => 'number'],
                    'amount_paid' => ['type' => 'number'],
                    'balance' => ['type' => 'number'],
                    'status' => ['type' => 'string'],
                ], [
                    'id', 'invoice_number', 'category', 'amount', 'amount_paid', 'balance', 'status',
                ]),
                'created_at' => $nullableDateTime,
                'updated_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'library_copy_id', 'student_id', 'status', 'status_label',
                'borrowed_at', 'due_date', 'returned_at', 'lost_at', 'renewal_count',
                'last_renewed_at', 'fine_amount', 'fine_invoice_id', 'accrued_fine_days',
                'notes', 'is_overdue', 'days_overdue', 'estimated_fine', 'can_renew',
                'created_at', 'updated_at',
            ]),
            'LibraryLoanResponse' => $this->object([
                'data' => $this->ref('LibraryLoan'),
            ], ['data']),
            'LibraryLoanCollection' => $this->paginated('LibraryLoan'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function financeSmsSchemas(): array
    {
        $nullableDateTime = $this->nullable('string', ['format' => 'date-time']);

        return [
            'Payment' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'invoice_id' => ['type' => 'integer'],
                'student_id' => ['type' => 'integer'],
                'amount' => ['type' => 'number'],
                'method' => ['type' => 'string', 'enum' => Payment::METHODS],
                'provider_transaction_id' => $this->nullable('string'),
                'reference' => $this->nullable('string'),
                'payer_phone' => $this->nullable('string'),
                'paid_at' => $nullableDateTime,
                'status' => ['type' => 'string'],
                'receipt_number' => $this->nullable('string'),
                'rejection_reason' => $this->nullable('string'),
                'notes' => $this->nullable('string'),
                'submitted_by' => $this->nullable('integer'),
                'verified_by' => $this->nullable('integer'),
                'verified_at' => $nullableDateTime,
                'invoice' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'invoice_number' => ['type' => 'string'],
                    'category' => $this->nullable('string'),
                    'amount' => ['type' => 'number'],
                    'balance' => ['type' => 'number'],
                    'status' => ['type' => 'string'],
                ], ['id', 'invoice_number', 'category', 'amount', 'balance', 'status']),
                'student' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'student_number' => ['type' => 'string'],
                    'full_name' => ['type' => 'string'],
                ], ['id', 'student_number', 'full_name']),
                'verifier' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ], ['id', 'name']),
                'created_at' => $nullableDateTime,
                'updated_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'invoice_id', 'student_id', 'amount', 'method',
                'provider_transaction_id', 'reference', 'payer_phone', 'paid_at', 'status',
                'receipt_number', 'rejection_reason', 'notes', 'submitted_by', 'verified_by',
                'verified_at', 'created_at', 'updated_at',
            ]),
            'Invoice' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'student_id' => ['type' => 'integer'],
                'academic_year_id' => $this->nullable('integer'),
                'fee_structure_id' => $this->nullable('integer'),
                'category' => $this->nullable('string'),
                'invoice_number' => ['type' => 'string'],
                'description' => $this->nullable('string'),
                'amount' => ['type' => 'number'],
                'amount_paid' => ['type' => 'number'],
                'balance' => ['type' => 'number'],
                'currency' => ['type' => 'string'],
                'due_date' => $this->nullable('string', ['format' => 'date']),
                'period_start' => $this->nullable('string', ['format' => 'date']),
                'period_end' => $this->nullable('string', ['format' => 'date']),
                'status' => ['type' => 'string'],
                'student' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'student_number' => ['type' => 'string'],
                    'full_name' => ['type' => 'string'],
                ], ['id', 'student_number', 'full_name']),
                'payments' => [
                    'type' => 'array',
                    'items' => $this->ref('Payment'),
                ],
                'created_at' => $nullableDateTime,
                'updated_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'student_id', 'academic_year_id', 'fee_structure_id',
                'category', 'invoice_number', 'description', 'amount', 'amount_paid',
                'balance', 'currency', 'due_date', 'period_start', 'period_end', 'status',
                'created_at', 'updated_at',
            ]),
            'InvoiceResponse' => $this->object([
                'data' => $this->ref('Invoice'),
            ], ['data']),
            'InvoiceCollection' => $this->paginated('Invoice'),
            'PaymentCollection' => $this->paginated('Payment'),
            'PaymentActionResponse' => $this->object([
                'message' => ['type' => 'string'],
                'data' => $this->ref('Payment'),
            ], ['message', 'data']),
            'PaymentInitiateResponse' => $this->object([
                'message' => ['type' => 'string'],
                'gateway' => $this->object([
                    'name' => ['type' => 'string'],
                    'mode' => ['type' => 'string'],
                    'status' => ['type' => 'string'],
                ], ['name', 'mode', 'status']),
                'redirect_url' => $this->nullable('string'),
                'provider_reference' => $this->nullable('string'),
                'data' => $this->ref('Payment'),
            ], ['message', 'gateway', 'redirect_url', 'provider_reference', 'data']),
            'SmsLog' => $this->object([
                'id' => ['type' => 'integer'],
                'notification_outbox_id' => $this->nullable('integer'),
                'provider' => ['type' => 'string'],
                'direction' => ['type' => 'string'],
                'phone' => $this->nullable('string'),
                'status' => ['type' => 'string'],
                'http_status' => $this->nullable('integer'),
                'error' => $this->nullable('string'),
                'created_at' => $nullableDateTime,
            ], [
                'id', 'notification_outbox_id', 'provider', 'direction', 'phone', 'status',
                'http_status', 'error', 'created_at',
            ]),
            'NotificationOutbox' => $this->object([
                'id' => ['type' => 'integer'],
                'school_id' => ['type' => 'integer'],
                'event_type' => ['type' => 'string'],
                'channel' => ['type' => 'string'],
                'recipient_name' => $this->nullable('string'),
                'recipient_phone' => ['type' => 'string'],
                'body' => ['type' => 'string'],
                'status' => ['type' => 'string'],
                'provider' => $this->nullable('string'),
                'provider_message_id' => $this->nullable('string'),
                'attempts' => ['type' => 'integer'],
                'max_attempts' => ['type' => 'integer'],
                'last_error' => $this->nullable('string'),
                'submitted_at' => $nullableDateTime,
                'delivered_at' => $nullableDateTime,
                'logs' => [
                    'type' => 'array',
                    'items' => $this->ref('SmsLog'),
                ],
                'created_at' => $nullableDateTime,
                'updated_at' => $nullableDateTime,
            ], [
                'id', 'school_id', 'event_type', 'channel', 'recipient_name', 'recipient_phone',
                'body', 'status', 'provider', 'provider_message_id', 'attempts', 'max_attempts',
                'last_error', 'submitted_at', 'delivered_at', 'created_at', 'updated_at',
            ]),
            'OutboxResponse' => $this->object([
                'data' => $this->ref('NotificationOutbox'),
            ], ['data']),
            'OutboxCollection' => $this->paginated('NotificationOutbox'),
            'SmsLogCollection' => $this->paginated('SmsLog'),
            'AnalyticsOverviewResponse' => $this->object([
                'data' => $this->object([
                    'generated_at' => ['type' => 'string', 'format' => 'date-time'],
                    'cached' => ['type' => 'boolean'],
                    'school_id' => ['type' => 'integer'],
                    'academic_year' => $this->nullableObject([
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                    ], ['id', 'name']),
                    'students' => $this->object([
                        'active' => ['type' => 'integer'],
                        'total' => ['type' => 'integer'],
                    ], ['active', 'total']),
                    'teachers' => $this->object([
                        'active' => ['type' => 'integer'],
                    ], ['active']),
                    'attendance' => $this->object([
                        'records' => ['type' => 'integer'],
                        'present_or_late' => ['type' => 'integer'],
                        'rate' => $this->nullable('number'),
                    ], ['records', 'present_or_late', 'rate']),
                    'finance' => $this->object([
                        'by_category' => [
                            'type' => 'array',
                            'items' => $this->object([
                                'category' => $this->nullable('string'),
                                'billed' => ['type' => 'number'],
                                'collected' => ['type' => 'number'],
                                'outstanding' => ['type' => 'number'],
                            ], ['category', 'billed', 'collected', 'outstanding']),
                        ],
                        'pending_payments' => $this->object([
                            'count' => ['type' => 'integer'],
                            'amount' => ['type' => 'number'],
                        ], ['count', 'amount']),
                        'verified_payments' => $this->object([
                            'count' => ['type' => 'integer'],
                            'amount' => ['type' => 'number'],
                        ], ['count', 'amount']),
                    ], ['by_category', 'pending_payments', 'verified_payments']),
                    'lms' => $this->object([
                        'published_courses' => ['type' => 'integer'],
                        'enrollments' => ['type' => 'integer'],
                    ], ['published_courses', 'enrollments']),
                    'exams' => $this->object([
                        'total' => ['type' => 'integer'],
                        'published' => ['type' => 'integer'],
                    ], ['total', 'published']),
                ], [
                    'generated_at', 'cached', 'school_id', 'academic_year', 'students',
                    'teachers', 'attendance', 'finance', 'lms', 'exams',
                ]),
            ], ['data']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function portalSchemas(): array
    {
        $nullableDateTime = $this->nullable('string', ['format' => 'date-time']);

        return [
            'PortalStudentProfileResponse' => $this->object([
                'data' => $this->object([
                    'student' => $this->ref('Student'),
                    'school' => $this->ref('School'),
                ], ['student', 'school']),
            ], ['data']),
            'PortalResultsResponse' => $this->object([
                'student' => $this->ref('StudentSummary'),
                'academic_year' => $this->nullableObject([
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'is_current' => ['type' => 'boolean'],
                ], ['id', 'name', 'is_current']),
                'annual' => $this->ref('ResultsSummary'),
                'terms' => [
                    'type' => 'array',
                    'items' => $this->object([
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'sequence' => ['type' => 'integer'],
                        'is_current' => ['type' => 'boolean'],
                        'summary' => $this->ref('ResultsSummary'),
                    ], ['id', 'name', 'sequence', 'is_current', 'summary']),
                ],
                'attendance_rate' => $this->nullable('number'),
            ], ['student', 'academic_year', 'annual', 'terms', 'attendance_rate']),
            'PortalAttendanceResponse' => $this->object([
                'student' => $this->ref('StudentSummary'),
                'totals' => $this->ref('AttendanceTotals'),
                'percentage' => $this->nullable('number'),
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('AttendanceRecord'),
                ],
                'meta' => $this->ref('SimplePaginationMeta'),
            ], ['student', 'totals', 'percentage', 'data', 'meta']),
            'CourseEnrollmentSummary' => $this->object([
                'id' => ['type' => 'integer'],
                'status' => ['type' => 'string'],
                'enrolled_at' => $nullableDateTime,
                'completed_at' => $nullableDateTime,
                'course' => $this->nullableRef('Course'),
            ], ['id', 'status', 'enrolled_at', 'completed_at', 'course']),
            'PortalCoursesResponse' => $this->object([
                'student' => $this->ref('StudentSummary'),
                'has_paid_lms_fee' => ['type' => 'boolean'],
                'lms_fee' => ['type' => 'number'],
                'outstanding_lms_invoice' => $this->nullableRef('Invoice'),
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('CourseEnrollmentSummary'),
                ],
            ], [
                'student', 'has_paid_lms_fee', 'lms_fee', 'outstanding_lms_invoice', 'data',
            ]),
            'PortalLibraryLoansResponse' => $this->object([
                'student' => $this->ref('StudentSummary'),
                'summary' => $this->object([
                    'active' => ['type' => 'integer'],
                    'overdue' => ['type' => 'integer'],
                    'estimated_fine_total' => ['type' => 'number'],
                ], ['active', 'overdue', 'estimated_fine_total']),
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('LibraryLoan'),
                ],
                'meta' => $this->ref('SimplePaginationMeta'),
            ], ['student', 'summary', 'data', 'meta']),
            'PortalInvoicesResponse' => $this->object([
                'student' => $this->ref('StudentSummary'),
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('Invoice'),
                ],
            ], ['student', 'data']),
            'PortalInvoiceResponse' => $this->object([
                'data' => $this->ref('Invoice'),
            ], ['data']),
            'ParentGuardianSummary' => $this->object([
                'id' => ['type' => 'integer'],
                'full_name' => ['type' => 'string'],
                'phone' => $this->nullable('string'),
                'phone_verified' => ['type' => 'boolean'],
            ], ['id', 'full_name', 'phone', 'phone_verified']),
            'ParentChildrenResponse' => $this->object([
                'guardian' => $this->ref('ParentGuardianSummary'),
                'data' => [
                    'type' => 'array',
                    'items' => $this->ref('Student'),
                ],
            ], ['guardian', 'data']),
        ];
    }
}
