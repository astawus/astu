<?php

namespace App\Http\Controllers;

use App\Models\GradeLevel;
use App\Models\NotificationOutbox;
use App\Models\Section;
use App\Models\SmsCampaign;
use App\Services\Sms\SmsAudienceResolver;
use App\Services\Sms\SmsCampaignLimits;
use App\Services\Sms\SmsCampaignService;
use App\Services\Sms\SmsManager;
use App\Services\Sms\SmsSegmentCalculator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SmsCampaignController extends Controller
{
    /**
     * @var array<int, string>
     */
    protected const FILTER_KEYS = [
        'grade_level_id', 'section_id', 'guardian_scope', 'verified_only',
        'student_status', 'staff_status',
    ];

    public function index(Request $request): View
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $status = $request->string('status')->toString();
        $audience = $request->string('audience')->toString();

        $query = SmsCampaign::query()
            ->with('creator')
            ->withCount([
                'messages as delivered_count' => fn ($q) => $q->where('status', NotificationOutbox::STATUS_DELIVERED),
                'messages as accepted_count' => fn ($q) => $q->whereIn('status', [
                    NotificationOutbox::STATUS_ACCEPTED,
                    NotificationOutbox::STATUS_SANDBOX_ACCEPTED,
                ]),
                'messages as pending_count' => fn ($q) => $q->whereIn('status', [
                    NotificationOutbox::STATUS_QUEUED,
                    NotificationOutbox::STATUS_PROCESSING,
                    NotificationOutbox::STATUS_PENDING_CONFIGURATION,
                ]),
                'messages as failed_count' => fn ($q) => $q->where('status', NotificationOutbox::STATUS_FAILED),
                'messages as cancelled_count' => fn ($q) => $q->where('status', NotificationOutbox::STATUS_CANCELLED),
            ]);

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($audience !== '') {
            $query->where('audience', $audience);
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%");
            });
        }

        $campaignMessages = NotificationOutbox::query()->where('event_type', 'sms.campaign');

        return view('sms.campaigns.index', [
            'campaigns' => $query->latest('id')->paginate(15)->withQueryString(),
            'audiences' => SmsAudienceResolver::AUDIENCES,
            'statuses' => SmsCampaign::STATUSES,
            'filters' => compact('status', 'audience'),
            'stats' => [
                'total' => SmsCampaign::query()->count(),
                'drafts' => SmsCampaign::query()->where('status', SmsCampaign::STATUS_DRAFT)->count(),
                'scheduled' => SmsCampaign::query()->where('status', SmsCampaign::STATUS_SCHEDULED)->count(),
                'active' => SmsCampaign::query()->whereIn('status', [SmsCampaign::STATUS_QUEUED, SmsCampaign::STATUS_PROCESSING])->count(),
                'dispatched' => SmsCampaign::query()->where('status', SmsCampaign::STATUS_DISPATCHED)->count(),
                'messages' => (clone $campaignMessages)->count(),
                'delivered' => (clone $campaignMessages)->where('status', NotificationOutbox::STATUS_DELIVERED)->count(),
            ],
        ]);
    }

    public function create(
        Request $request,
        SmsManager $manager,
        SmsCampaignService $campaigns,
        SmsAudienceResolver $resolver,
        SmsCampaignLimits $limits,
    ): View {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $audience = $request->string('audience')->toString();

        if (! array_key_exists($audience, SmsAudienceResolver::AUDIENCES)) {
            $audience = 'parents';
        }

        $rawFilters = [];
        foreach (self::FILTER_KEYS as $key) {
            if ($request->filled($key)) {
                $rawFilters[$key] = $request->input($key);
            }
        }

        $filters = $resolver->normaliseFilters($rawFilters);
        $initialPreview = $campaigns->preview($school->id, $audience, $filters, null, 50);

        return view('sms.campaigns.create', [
            'audience' => $audience,
            'initialFilters' => $filters,
            'initialPreview' => $initialPreview,
            'audiences' => SmsAudienceResolver::AUDIENCES,
            'grades' => GradeLevel::query()->with('sections')->orderBy('level')->get(),
            'sections' => Section::query()->with('gradeLevel')->orderBy('name')->get(),
            'providerConfigured' => $manager->providerFor($school->id) !== null,
            'providerReason' => $manager->providerFor($school->id) === null ? $manager->unconfiguredReason($school->id) : null,
            'previewUrl' => route('sms.campaigns.preview'),
            'campaignLimits' => $limits->limitsForSchool($school),
        ]);
    }

    public function preview(
        Request $request,
        SmsCampaignService $campaigns,
        SmsAudienceResolver $resolver,
        SmsCampaignLimits $limits,
    ): JsonResponse {
        $schoolId = $this->schoolId();

        $data = $request->validate(array_merge([
            'message' => ['nullable', 'string', 'max:1000'],
        ], $this->filterRules($schoolId)));

        $filters = $resolver->normaliseFilters($this->filtersFromData($data));
        $this->assertSectionBelongsToGrade($filters);

        $message = $request->filled('message') ? (string) $request->input('message') : null;
        $school = $this->currentSchool();

        return response()->json(array_merge(
            $campaigns->preview($schoolId, $data['audience'], $filters, $message, 100),
            ['limits' => $school ? $limits->limitsForSchool($school) : null],
        ));
    }

    public function store(Request $request, SmsAudienceResolver $resolver, SmsCampaignService $campaigns): RedirectResponse
    {
        $school = $this->currentSchool();
        $schoolId = $this->schoolId();
        abort_unless($school, 403);

        $data = $request->validate(array_merge([
            'name' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:1000'],
            'action' => ['nullable', Rule::in(['send', 'draft', 'schedule'])],
            'scheduled_at' => ['nullable', 'date'],
        ], $this->filterRules($schoolId)));

        $filters = $resolver->normaliseFilters($this->filtersFromData($data));
        $this->assertSectionBelongsToGrade($filters);

        $action = $data['action'] ?? 'send';
        $sendNow = $action === 'send';
        $scheduledAt = null;

        if ($action === 'schedule') {
            $rawSchedule = trim((string) ($data['scheduled_at'] ?? ''));

            if ($rawSchedule === '') {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'Choose a date and time for the scheduled campaign.',
                ]);
            }

            $scheduledAt = Carbon::parse($rawSchedule, config('app.timezone'));

            if (! $scheduledAt->isFuture()) {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'The scheduled date and time must be in the future.',
                ]);
            }
        }

        $campaign = $campaigns->createCampaign($school, $request->user(), [
            'name' => trim($data['name']),
            'body' => $data['body'],
            'audience' => $data['audience'],
            'filters' => $filters,
        ], $sendNow, $scheduledAt);

        if ($campaign->status === SmsCampaign::STATUS_SCHEDULED) {
            $flashKey = 'success';
            $message = 'Campaign scheduled for '.$campaign->scheduled_at?->format('d M Y H:i').' UTC with '.$campaign->recipient_count.' matching recipient(s). The scheduler queues it when due, subject to school limits.';
        } elseif ($sendNow) {
            [$flashKey, $message] = $this->dispatchFlash($campaign);
        } else {
            $flashKey = 'success';
            $message = "Draft saved with {$campaign->recipient_count} matching recipient(s).";
        }

        return redirect()->route('sms.campaigns.show', $campaign)->with($flashKey, $message);
    }

    public function show(
        Request $request,
        SmsCampaign $campaign,
        SmsSegmentCalculator $calculator,
        SmsAudienceResolver $resolver,
    ): View {
        $this->ensureTenant($campaign);
        $campaign->load('creator');

        $status = $request->string('status')->toString();
        $messagesQuery = $campaign->messages()->latest('id');

        if ($status !== '') {
            $messagesQuery->where('status', $status);
        }

        $statusCounts = NotificationOutbox::query()
            ->where('notifiable_type', SmsCampaign::class)
            ->where('notifiable_id', $campaign->id)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();

        $filters = $resolver->normaliseFilters($campaign->filters ?? []);

        return view('sms.campaigns.show', [
            'campaign' => $campaign,
            'messages' => $messagesQuery->paginate(25)->withQueryString(),
            'statusCounts' => $statusCounts,
            'filters' => $filters,
            'grade' => $filters['grade_level_id'] ? GradeLevel::query()->find($filters['grade_level_id']) : null,
            'section' => $filters['section_id'] ? Section::query()->with('gradeLevel')->find($filters['section_id']) : null,
            'analysis' => $calculator->analyze($campaign->body),
            'audiences' => SmsAudienceResolver::AUDIENCES,
            'statuses' => [
                NotificationOutbox::STATUS_QUEUED,
                NotificationOutbox::STATUS_PROCESSING,
                NotificationOutbox::STATUS_ACCEPTED,
                NotificationOutbox::STATUS_SANDBOX_ACCEPTED,
                NotificationOutbox::STATUS_DELIVERED,
                NotificationOutbox::STATUS_FAILED,
                NotificationOutbox::STATUS_CANCELLED,
                NotificationOutbox::STATUS_PENDING_CONFIGURATION,
            ],
            'filterStatus' => $status,
        ]);
    }

    public function dispatch(SmsCampaign $campaign, SmsCampaignService $campaigns): RedirectResponse
    {
        $this->ensureTenant($campaign);

        try {
            $fresh = $campaigns->dispatchCampaign($campaign);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        [$flashKey, $message] = $this->dispatchFlash($fresh);

        return redirect()->route('sms.campaigns.show', $fresh)->with($flashKey, $message);
    }

    public function destroy(SmsCampaign $campaign): RedirectResponse
    {
        $this->ensureTenant($campaign);

        if (! in_array($campaign->status, [SmsCampaign::STATUS_DRAFT, SmsCampaign::STATUS_SCHEDULED], true)) {
            return back()->with('error', 'Only draft or scheduled campaigns can be deleted.');
        }

        $wasScheduled = $campaign->isScheduled();
        $name = $campaign->name;
        $this->audit('sms.campaign_deleted', $campaign, $wasScheduled
            ? "Scheduled SMS campaign {$name} cancelled before dispatch"
            : "Draft SMS campaign {$name} deleted");
        $campaign->delete();

        return redirect()->route('sms.campaigns.index')->with(
            'success',
            $wasScheduled ? 'Scheduled campaign cancelled.' : 'Draft campaign deleted.',
        );
    }

    /**
     * Build the honest flash message for a dispatch attempt.
     *
     * @return array{0: string, 1: string}
     */
    protected function dispatchFlash(SmsCampaign $campaign): array
    {
        return match ($campaign->status) {
            SmsCampaign::STATUS_DISPATCHED => [
                'success',
                "Campaign processed for {$campaign->recipient_count} recipient(s). Delivery statuses reflect the gateway or sandbox response.",
            ],
            SmsCampaign::STATUS_FAILED => [
                'warning',
                "Campaign processed for {$campaign->recipient_count} recipient(s), but no message was accepted. Check gateway configuration and recipient statuses.",
            ],
            default => [
                'success',
                "Campaign queued for {$campaign->recipient_count} recipient(s).",
            ],
        };
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function filterRules(int $schoolId): array
    {
        return [
            'audience' => ['required', Rule::in(array_keys(SmsAudienceResolver::AUDIENCES))],
            'grade_level_id' => ['nullable', 'integer', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'guardian_scope' => ['nullable', Rule::in(['all', 'primary'])],
            'verified_only' => ['nullable', 'boolean'],
            'student_status' => ['nullable', Rule::in(['active', 'all'])],
            'staff_status' => ['nullable', Rule::in(['active', 'all'])],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function filtersFromData(array $data): array
    {
        return [
            'grade_level_id' => $data['grade_level_id'] ?? null,
            'section_id' => $data['section_id'] ?? null,
            'guardian_scope' => $data['guardian_scope'] ?? null,
            'verified_only' => $data['verified_only'] ?? false,
            'student_status' => $data['student_status'] ?? null,
            'staff_status' => $data['staff_status'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function assertSectionBelongsToGrade(array $filters): void
    {
        if (empty($filters['grade_level_id']) || empty($filters['section_id'])) {
            return;
        }

        $section = Section::query()->find($filters['section_id']);

        if ($section && (int) $section->grade_level_id !== (int) $filters['grade_level_id']) {
            throw ValidationException::withMessages([
                'section_id' => 'The selected section does not belong to the selected grade.',
            ]);
        }
    }
}
