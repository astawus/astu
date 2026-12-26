<?php

namespace App\Http\Controllers;

use App\Jobs\SendSmsJob;
use App\Models\EmailLog;
use App\Models\Integration;
use App\Models\NotificationOutbox;
use App\Models\NotificationTemplate;
use App\Models\School;
use App\Models\SmsLog;
use App\Models\Student;
use App\Services\AttendanceAnalysisService;
use App\Services\Email\EmailManager;
use App\Services\Email\EmailNotifier;
use App\Services\LmsAccessService;
use App\Services\Sms\SmsCampaignLimits;
use App\Services\Sms\SmsManager;
use App\Services\StudentNumberGenerator;
use App\Services\UploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public const SMS_PROVIDERS = ['afromessage' => 'Afromessage', 'generic_http' => 'Generic HTTP gateway'];

    public const PAYMENT_PROVIDERS = [
        'cbe_birr' => 'Commercial Bank of Ethiopia (CBE Birr)',
        'telebirr' => 'Ethio telecom Telebirr',
        'ebirr_kafi' => 'KaFi eBirr',
        'ebirr_coopay' => 'Coopay eBirr',
        'bank_transfer' => 'Manual bank transfer',
    ];

    public function index(Request $request, SmsManager $sms, EmailManager $email, StudentNumberGenerator $generator, SmsCampaignLimits $campaignLimits): View
    {
        $school = $this->currentSchool();
        $schoolId = $this->schoolId();

        abort_unless($school, 403, 'Select or switch to a school before opening its settings.');

        $studentNumberFormat = (string) $school->setting('student_number_format', StudentNumberGenerator::DEFAULT_FORMAT);
        $studentNumbersLocked = Student::withTrashed()->where('school_id', $schoolId)->exists()
            || (int) $school->setting('student_number_seq', 0) > 0;

        $templates = NotificationTemplate::query()
            ->where('school_id', $schoolId)
            ->where('channel', 'sms')
            ->orderBy('name')
            ->get();

        $emailTemplates = NotificationTemplate::query()
            ->where('school_id', $schoolId)
            ->where('channel', 'email')
            ->orderBy('name')
            ->get();

        $emailLogs = EmailLog::query()
            ->where('school_id', $schoolId)
            ->latest()
            ->limit(5)
            ->get();

        $smsLogs = SmsLog::query()
            ->where('school_id', $schoolId)
            ->latest()
            ->limit(5)
            ->get();

        $integrations = Integration::query()
            ->where('school_id', $schoolId)
            ->orderBy('type')
            ->orderBy('provider')
            ->get();

        return view('settings.index', [
            'school' => $school,
            'smsConfigured' => $sms->providerFor($schoolId) !== null,
            'smsReason' => $sms->unconfiguredReason($schoolId),
            'templates' => $templates,
            'emailTemplates' => $emailTemplates,
            'emailLogs' => $emailLogs,
            'smsLogs' => $smsLogs,
            'emailConfigured' => $email->configured(),
            'emailReason' => $email->unconfiguredReason(),
            'integrations' => $integrations,
            'smsProviders' => self::SMS_PROVIDERS,
            'paymentProviders' => self::PAYMENT_PROVIDERS,
            'studentNumberFormat' => $studentNumberFormat,
            'studentNumberPreview' => $generator->preview($studentNumberFormat, $school->code, 1),
            'studentNumbersLocked' => $studentNumbersLocked,
            'campaignLimits' => $campaignLimits->limitsForSchool($school),
            'canManageSchool' => $request->user()->hasPermission('settings.manage'),
            'canManageSms' => $request->user()->hasPermission('sms.configure'),
            'canManageIntegrations' => $request->user()->hasPermission('integrations.manage'),
            'canViewAudit' => $request->user()->hasPermission('audit.view'),
            'lmsBillingPeriods' => LmsAccessService::BILLING_PERIODS,
            'suspensionRules' => [
                'suspend_after_grace' => 'Suspend after the grace period',
                'immediate' => 'Suspend immediately when overdue',
                'none' => 'Do not suspend (record overdue only)',
            ],
            'refundPolicies' => [
                'administrative_review' => 'Administrative review only',
                'no_refund' => 'No refunds',
                'pro_rata' => 'Pro-rata review by finance',
            ],
        ]);
    }

    public function updateSchool(Request $request, StudentNumberGenerator $generator, UploadService $uploads): RedirectResponse
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $currentFormat = strtoupper((string) $school->setting('student_number_format', StudentNumberGenerator::DEFAULT_FORMAT));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'official_email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'url', 'max:150'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'principal_name' => ['nullable', 'string', 'max:120'],
            'logo' => $uploads->rules('school_logo'),
            'promotion_min_average' => ['required', 'numeric', 'min:0', 'max:100'],
            'promotion_min_attendance' => ['required', 'numeric', 'min:0', 'max:100'],
            'lms_access_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'lms_fee_required_for_paid_courses' => ['nullable', 'boolean'],
            'lms_access_enabled' => ['nullable', 'boolean'],
            'lms_billing_period' => ['nullable', Rule::in(['one_time', 'monthly', 'per_semester', 'annual', 'other'])],
            'lms_effective_date' => ['nullable', 'date'],
            'lms_due_date' => ['nullable', 'date'],
            'lms_due_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'lms_grace_period_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'lms_validity_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'lms_renewal_enabled' => ['nullable', 'boolean'],
            'lms_suspension_rule' => ['nullable', Rule::in(['suspend_after_grace', 'immediate', 'none'])],
            'lms_refund_policy' => ['nullable', Rule::in(['no_refund', 'administrative_review', 'pro_rata'])],
            'lms_compulsory_materials_exempt' => ['nullable', 'boolean'],
            'lms_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'school_fee_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'optional_course_billing_period' => ['nullable', Rule::in(['one_time', 'monthly', 'per_semester', 'annual', 'other'])],
            'attendance_absence_alert' => ['nullable', 'boolean'],
            'attendance_followup_min_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'attendance_followup_absence_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'attendance_followup_consecutive_absences' => ['nullable', 'integer', 'min:0', 'max:365'],
            'sms_campaigns_enabled' => ['nullable', 'boolean'],
            'sms_campaign_max_recipients' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'sms_campaign_daily_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'currency' => ['required', Rule::in(['ETB'])],
            'student_number_format' => ['nullable', 'string', 'max:60'],
        ]);

        $requestedFormat = strtoupper(trim((string) ($data['student_number_format'] ?? $currentFormat)));

        if ($requestedFormat === '') {
            $requestedFormat = $currentFormat;
        }

        if ($error = $generator->formatError($requestedFormat)) {
            throw ValidationException::withMessages(['student_number_format' => $error]);
        }

        if ($requestedFormat !== $currentFormat && $this->studentNumbersAreLocked($school)) {
            throw ValidationException::withMessages([
                'student_number_format' => 'The student number format cannot be changed after student numbers have been issued. Permanent numbers already use the current format.',
            ]);
        }

        $logoPath = $school->logo_path;

        if ($request->hasFile('logo')) {
            $newLogoPath = $uploads->store($request->file('logo'), 'school_logo', 'schools/logos')['path'];
            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }
            $logoPath = $newLogoPath;
        }

        $settings = $school->settings ?? [];
        $booleanSetting = fn (string $key, bool $default = false): bool => $request->has($key)
            ? $request->boolean($key)
            : (bool) $school->setting($key, $default);

        $settings['promotion_min_average'] = (float) $data['promotion_min_average'];
        $settings['promotion_min_attendance'] = (float) $data['promotion_min_attendance'];
        $settings['lms_access_fee'] = (float) $data['lms_access_fee'];
        $settings['lms_fee_required_for_paid_courses'] = $request->boolean('lms_fee_required_for_paid_courses');
        $settings['lms_access_enabled'] = $booleanSetting('lms_access_enabled', true);
        $settings['lms_billing_period'] = $data['lms_billing_period'] ?? $school->setting('lms_billing_period', 'annual');
        $settings['lms_effective_date'] = $request->exists('lms_effective_date')
            ? ($data['lms_effective_date'] ?? null)
            : $school->setting('lms_effective_date');
        $settings['lms_due_date'] = $request->exists('lms_due_date')
            ? ($data['lms_due_date'] ?? null)
            : $school->setting('lms_due_date');
        $settings['lms_due_days'] = array_key_exists('lms_due_days', $data) && $data['lms_due_days'] !== null
            ? (int) $data['lms_due_days']
            : (int) $school->setting('lms_due_days', 14);
        $settings['lms_grace_period_days'] = array_key_exists('lms_grace_period_days', $data) && $data['lms_grace_period_days'] !== null
            ? (int) $data['lms_grace_period_days']
            : (int) $school->setting('lms_grace_period_days', 0);
        $settings['lms_validity_days'] = array_key_exists('lms_validity_days', $data) && $data['lms_validity_days'] !== null
            ? (int) $data['lms_validity_days']
            : (int) $school->setting('lms_validity_days', 0);
        $settings['lms_renewal_enabled'] = $booleanSetting('lms_renewal_enabled', true);
        $settings['lms_suspension_rule'] = $data['lms_suspension_rule'] ?? $school->setting('lms_suspension_rule', 'suspend_after_grace');
        $settings['lms_refund_policy'] = $data['lms_refund_policy'] ?? $school->setting('lms_refund_policy', 'administrative_review');
        $settings['lms_compulsory_materials_exempt'] = $booleanSetting('lms_compulsory_materials_exempt', true);
        $settings['lms_discount_percent'] = array_key_exists('lms_discount_percent', $data) && $data['lms_discount_percent'] !== null
            ? (float) $data['lms_discount_percent']
            : (float) $school->setting('lms_discount_percent', 0);
        $settings['school_fee_discount_percent'] = array_key_exists('school_fee_discount_percent', $data) && $data['school_fee_discount_percent'] !== null
            ? (float) $data['school_fee_discount_percent']
            : (float) $school->setting('school_fee_discount_percent', 0);
        $settings['optional_course_billing_period'] = $data['optional_course_billing_period'] ?? $school->setting('optional_course_billing_period', 'one_time');
        $settings['attendance_absence_alert'] = $request->boolean('attendance_absence_alert');
        $settings['attendance_followup_min_rate'] = filled($data['attendance_followup_min_rate'] ?? null)
            ? (float) $data['attendance_followup_min_rate']
            : (float) $school->setting('attendance_followup_min_rate', AttendanceAnalysisService::DEFAULT_MIN_RATE);
        $settings['attendance_followup_absence_rate'] = filled($data['attendance_followup_absence_rate'] ?? null)
            ? (float) $data['attendance_followup_absence_rate']
            : (float) $school->setting('attendance_followup_absence_rate', AttendanceAnalysisService::DEFAULT_ABSENCE_RATE);
        $settings['attendance_followup_consecutive_absences'] = filled($data['attendance_followup_consecutive_absences'] ?? null)
            ? (int) $data['attendance_followup_consecutive_absences']
            : (int) $school->setting('attendance_followup_consecutive_absences', AttendanceAnalysisService::DEFAULT_CONSECUTIVE_ABSENCES);
        $settings['sms_campaigns_enabled'] = $request->boolean('sms_campaigns_enabled');
        $settings['sms_campaign_max_recipients'] = filled($data['sms_campaign_max_recipients'] ?? null)
            ? (int) $data['sms_campaign_max_recipients']
            : (int) $school->setting('sms_campaign_max_recipients', SmsCampaignLimits::DEFAULT_MAX_RECIPIENTS);
        $settings['sms_campaign_daily_limit'] = filled($data['sms_campaign_daily_limit'] ?? null)
            ? (int) $data['sms_campaign_daily_limit']
            : (int) $school->setting('sms_campaign_daily_limit', SmsCampaignLimits::DEFAULT_DAILY_LIMIT);
        $settings['currency'] = 'ETB';
        $settings['student_number_format'] = $requestedFormat;

        $school->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'telephone' => $data['telephone'] ?? null,
            'official_email' => $data['official_email'] ?? null,
            'website' => $data['website'] ?? null,
            'address' => $data['address'],
            'city' => $data['city'] ?? null,
            'region' => $data['region'] ?? null,
            'principal_name' => $data['principal_name'] ?? null,
            'logo_path' => $logoPath,
            'settings' => $settings,
        ]);

        $this->audit('settings.school_updated', $school, "School settings updated for {$school->name}");

        return back()->with('success', 'School profile and operational settings saved.');
    }

    /**
     * A format change would create mixed or colliding permanent student numbers once issuance began.
     */
    protected function studentNumbersAreLocked(School $school): bool
    {
        if ((int) $school->setting('student_number_seq', 0) > 0) {
            return true;
        }

        return Student::withTrashed()->where('school_id', $school->id)->exists();
    }

    public function updateSmsTemplate(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'slug' => ['required', Rule::in(['attendance_absence'])],
            'name' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $template = NotificationTemplate::query()->updateOrCreate(
            ['school_id' => $schoolId, 'slug' => $data['slug'], 'channel' => 'sms'],
            [
                'name' => $data['name'],
                'body' => $data['body'],
                'is_active' => $request->boolean('is_active', true),
            ],
        );

        $this->audit('settings.sms_template_updated', $template, "SMS template {$template->slug} updated");

        return back()->with('success', 'SMS template saved.');
    }

    public function updateEmailTemplate(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'slug' => ['required', Rule::in(['attendance_absence'])],
            'name' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $template = NotificationTemplate::query()->updateOrCreate(
            ['school_id' => $schoolId, 'slug' => $data['slug'], 'channel' => 'email'],
            [
                'name' => $data['name'],
                'subject' => $data['subject'],
                'body' => $data['body'],
                'is_active' => $request->boolean('is_active', true),
            ],
        );

        $this->audit('settings.email_template_updated', $template, "Email template {$template->slug} updated");

        return back()->with('success', 'Email template saved.');
    }

    public function sendTestEmail(Request $request, EmailNotifier $notifier): RedirectResponse
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $data = $request->validate([
            'to_email' => ['required', 'email', 'max:150'],
        ]);

        $log = $notifier->queue(
            $school,
            $data['to_email'],
            'IEMS test email',
            "This is a test email from {$school->name} queued at ".now()->toDateTimeString().'.',
        );

        $this->audit('settings.email_test_queued', $log, "Test email queued for {$log->to_email}");

        return back()->with('success', 'Test email queued. The email log records the honest outcome; it is only marked sent after the mail transport accepts it.');
    }

    public function sendTestSms(Request $request): RedirectResponse
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $data = $request->validate([
            'to_phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9][0-9\s\-()]{5,28}$/'],
            'message' => ['nullable', 'string', 'max:320'],
        ]);

        $body = trim((string) ($data['message'] ?? ''));
        $body = $body !== ''
            ? $body
            : "IEMS test SMS from {$school->name} sent at ".now()->format('d M Y H:i').'. This is a delivery test, not an attendance alert.';

        $message = NotificationOutbox::query()->create([
            'school_id' => $school->id,
            'event_type' => 'sms.test',
            'idempotency_key' => 'test-sms:'.$school->id.':'.Str::uuid(),
            'channel' => 'sms',
            'recipient_name' => 'Test recipient',
            'recipient_phone' => $data['to_phone'],
            'body' => $body,
            'status' => NotificationOutbox::STATUS_QUEUED,
            'attempts' => 0,
            'max_attempts' => 1,
            'payload' => ['sent_by' => $request->user()->id],
            'available_at' => now(),
        ]);

        SendSmsJob::dispatch($message->id);

        $fresh = $message->fresh();
        $status = $fresh->status;

        $this->audit('settings.sms_test_queued', $fresh, "Test SMS to {$fresh->recipient_phone} recorded with status {$status}");

        return match ($status) {
            NotificationOutbox::STATUS_ACCEPTED => back()->with(
                'success',
                'Test SMS submitted to the provider and recorded as accepted. A message is only marked delivered after a valid provider delivery receipt.',
            ),
            NotificationOutbox::STATUS_SANDBOX_ACCEPTED => back()->with(
                'warning',
                'Test SMS recorded as sandbox_accepted. Sandbox mode does not contact a real gateway; use php artisan sms:simulate-delivery to simulate a signed delivery receipt.',
            ),
            NotificationOutbox::STATUS_FAILED => back()->with(
                'error',
                'The test SMS failed: '.($fresh->last_error ?: 'the gateway rejected the message.'),
            ),
            NotificationOutbox::STATUS_PENDING_CONFIGURATION => back()->with(
                'warning',
                'No live SMS provider is configured, so nothing was sent. The attempt is recorded as pending_configuration in the SMS logs.',
            ),
            default => back()->with(
                'warning',
                'Test SMS queued. Run the queue worker to process it; the SMS log records the honest outcome.',
            ),
        };
    }

    public function updateIntegration(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'type' => ['required', Rule::in(['sms', 'payment'])],
            'provider' => ['required', 'string', 'max:60'],
            'mode' => ['required', Rule::in(['test', 'sandbox', 'live'])],
            'is_enabled' => ['nullable', 'boolean'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'sender_id' => ['nullable', 'string', 'max:60'],
            'endpoint' => ['nullable', 'url', 'max:255'],
            'method' => ['nullable', Rule::in(['POST', 'GET'])],
            'auth_header' => ['nullable', 'string', 'max:60'],
            'auth_scheme' => ['nullable', 'string', 'max:30'],
            'message_id_path' => ['nullable', 'string', 'max:120'],
            'merchant_id' => ['nullable', 'string', 'max:120'],
            'short_code' => ['nullable', 'string', 'max:60'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'base_url' => ['nullable', 'url', 'max:255'],
            'initiate_path' => ['nullable', 'string', 'max:120'],
            'verify_path' => ['nullable', 'string', 'max:120'],
        ]);

        $allowed = $data['type'] === 'sms'
            ? array_keys(self::SMS_PROVIDERS)
            : array_keys(self::PAYMENT_PROVIDERS);

        abort_unless(in_array($data['provider'], $allowed, true), 422, 'Unknown provider for this integration type.');

        $existing = Integration::query()
            ->where('school_id', $schoolId)
            ->where('type', $data['type'])
            ->where('provider', $data['provider'])
            ->first();

        $config = $existing?->config ?? [];

        foreach (['api_key', 'sender_id', 'endpoint', 'method', 'auth_header', 'auth_scheme', 'message_id_path', 'merchant_id', 'short_code', 'webhook_secret', 'base_url', 'initiate_path', 'verify_path'] as $key) {
            if (! empty($data[$key])) {
                $config[$key] = $data[$key];
            }
        }

        $integration = Integration::query()->updateOrCreate(
            ['school_id' => $schoolId, 'type' => $data['type'], 'provider' => $data['provider']],
            [
                'is_enabled' => $request->boolean('is_enabled'),
                'mode' => $data['mode'],
                'config' => $config,
            ],
        );

        $this->audit('settings.integration_updated', $integration, "{$data['type']} integration {$data['provider']} updated ({$data['mode']})");

        $message = match ($data['mode']) {
            'live' => 'Integration saved in live mode. Real credentials are required before any message or payment can succeed.',
            'sandbox' => 'Integration saved in sandbox mode. Nothing is sent to real recipients or real payment providers; sandbox webhooks are signed with the stored webhook secret.',
            default => 'Integration saved in test mode. Nothing will be sent to real recipients.',
        };

        return back()->with('success', $message);
    }
}
