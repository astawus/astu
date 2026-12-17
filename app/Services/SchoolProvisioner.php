<?php

namespace App\Services;

use App\Models\GradingRule;
use App\Models\GradingScale;
use App\Models\NotificationTemplate;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SchoolProvisioner
{
    /**
     * Default grading scale. Schools can edit these rules at any time.
     *
     * @var array<int, array{min: float, max: float, grade: string, point: float, remark: string}>
     */
    public const DEFAULT_GRADE_RULES = [
        ['min' => 90, 'max' => 100, 'grade' => 'A', 'point' => 4.0, 'remark' => 'Excellent'],
        ['min' => 80, 'max' => 89.99, 'grade' => 'B', 'point' => 3.0, 'remark' => 'Very Good'],
        ['min' => 70, 'max' => 79.99, 'grade' => 'C', 'point' => 2.0, 'remark' => 'Good'],
        ['min' => 60, 'max' => 69.99, 'grade' => 'D', 'point' => 1.0, 'remark' => 'Satisfactory'],
        ['min' => 50, 'max' => 59.99, 'grade' => 'E', 'point' => 0.5, 'remark' => 'Needs Improvement'],
        ['min' => 0, 'max' => 49.99, 'grade' => 'F', 'point' => 0.0, 'remark' => 'Fail'],
    ];

    public const DEFAULT_ABSENCE_TEMPLATE = 'Dear Parent/Guardian, your child {student_name} was marked ABSENT on {date} from {subject_name}, {grade_name} {section_name}, at {school_name}. Please contact the school for further information.';

    public const DEFAULT_EMAIL_ABSENCE_TEMPLATE = 'Dear {guardian_name}, this is to inform you that {student_name} was marked ABSENT on {date} from {subject_name}, {grade_name} {section_name}, at {school_name}. Please contact the school for further information.';

    /**
     * Register a school together with its first school administrator account.
     *
     * @param  array<string, mixed>  $data
     * @return array{school: School, admin: User, temporary_password: string}
     */
    public function register(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $school = School::query()->create([
                'name' => $data['name'],
                'code' => strtoupper($data['code']),
                'slug' => $this->uniqueSlug($data['slug'] ?? $data['name']),
                'registration_number' => $data['registration_number'] ?? null,
                'type' => $data['type'] ?? 'secondary',
                'description' => $data['description'] ?? null,
                'region' => $data['region'] ?? null,
                'zone' => $data['zone'] ?? null,
                'woreda' => $data['woreda'] ?? null,
                'city' => $data['city'] ?? null,
                'address' => $data['address'] ?? null,
                'telephone' => $data['telephone'] ?? null,
                'official_email' => $data['official_email'] ?? null,
                'website' => $data['website'] ?? null,
                'established_year' => $data['established_year'] ?? null,
                'principal_name' => $data['principal_name'] ?? null,
                'status' => $data['status'] ?? 'active',
                'settings' => [
                    'currency' => 'ETB',
                    'currency_position' => 'before',
                    'lms_access_fee' => 500,
                    'lms_billing_period' => 'annual',
                    'lms_fee_required_for_paid_courses' => true,
                    'promotion_min_average' => 50,
                    'promotion_min_attendance' => 75,
                    'attendance_absence_alert' => true,
                    'sms_campaigns_enabled' => true,
                    'sms_campaign_max_recipients' => 2000,
                    'sms_campaign_daily_limit' => 5000,
                    'student_number_format' => StudentNumberGenerator::DEFAULT_FORMAT,
                    'student_number_seq' => 0,
                    'locale' => 'en',
                ],
            ]);

            $role = Role::query()->where('slug', 'school_admin')->firstOrFail();

            $temporaryPassword = $data['admin_password'] ?? $this->temporaryPassword();
            $username = $data['admin_username'] ?? $this->uniqueUsername($data['admin_email']);

            $admin = User::query()->create([
                'school_id' => $school->id,
                'name' => $data['admin_name'],
                'username' => $username,
                'email' => $data['admin_email'],
                'phone' => $data['admin_phone'] ?? null,
                'password' => Hash::make($temporaryPassword),
                'status' => 'active',
                'must_change_password' => ! isset($data['admin_password']),
            ]);

            $admin->roles()->attach($role->id, ['school_id' => $school->id]);

            $this->seedDefaultGradingScale($school);

            NotificationTemplate::query()->create([
                'school_id' => $school->id,
                'slug' => 'attendance_absence',
                'channel' => 'sms',
                'name' => 'Absence alert to guardian',
                'body' => self::DEFAULT_ABSENCE_TEMPLATE,
                'is_active' => true,
            ]);

            NotificationTemplate::query()->create([
                'school_id' => $school->id,
                'slug' => 'attendance_absence',
                'channel' => 'email',
                'name' => 'Absence alert email to guardian',
                'subject' => 'Absence notice for {student_name}',
                'body' => self::DEFAULT_EMAIL_ABSENCE_TEMPLATE,
                'is_active' => true,
            ]);

            Audit::log('school.registered', $school, "School {$school->name} registered", [], [
                'code' => $school->code,
                'admin_email' => $admin->email,
            ], $school->id);

            return [
                'school' => $school,
                'admin' => $admin,
                'temporary_password' => isset($data['admin_password']) ? null : $temporaryPassword,
            ];
        });
    }

    public function seedDefaultGradingScale(School $school): GradingScale
    {
        $scale = GradingScale::query()->create([
            'school_id' => $school->id,
            'name' => 'Default Grading Scale',
            'is_default' => true,
        ]);

        $this->replaceRules($scale, self::DEFAULT_GRADE_RULES);

        return $scale;
    }

    /**
     * @param  array<int, array{min: float|int, max: float|int, grade: string, point?: float|int|null, remark?: string|null}>  $rules
     */
    public function replaceRules(GradingScale $scale, array $rules): void
    {
        $scale->rules()->delete();

        foreach ($rules as $rule) {
            GradingRule::query()->create([
                'grading_scale_id' => $scale->id,
                'min_score' => $rule['min'],
                'max_score' => $rule['max'],
                'grade' => $rule['grade'],
                'grade_point' => $rule['point'] ?? null,
                'remark' => $rule['remark'] ?? null,
            ]);
        }
    }

    protected function uniqueSlug(string $source): string
    {
        $base = Str::slug($source) ?: 'school';
        $slug = $base;
        $counter = 2;

        while (School::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    protected function uniqueUsername(string $email): string
    {
        $base = Str::slug(Str::before($email, '@'), '.') ?: 'admin';
        $username = $base;
        $counter = 2;

        while (User::query()->where('username', $username)->exists()) {
            $username = "{$base}{$counter}";
            $counter++;
        }

        return $username;
    }

    protected function temporaryPassword(): string
    {
        return 'Iems@'.Str::upper(Str::random(6)).'!';
    }
}
