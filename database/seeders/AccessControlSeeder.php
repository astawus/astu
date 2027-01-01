<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AccessControlSeeder extends Seeder
{
    /**
     * Permission catalogue: slug => [label, group].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const PERMISSIONS = [
        'platform.dashboard.view' => ['View platform dashboard', 'Platform'],
        'platform.schools.view' => ['View all schools', 'Platform'],
        'platform.schools.manage' => ['Register and manage schools', 'Platform'],
        'platform.reports.view' => ['View cross-school reports', 'Platform'],
        'platform.queue.manage' => ['Monitor the queue and manage failed jobs', 'Platform'],
        'platform.settings.manage' => ['Manage platform settings', 'Platform'],

        'school.dashboard.view' => ['View school dashboard', 'School'],
        'school.settings.manage' => ['Manage school settings', 'School'],
        'academic.view' => ['View academic structure', 'Academics'],
        'academic.manage' => ['Manage academic years, grades and subjects', 'Academics'],
        'timetable.view' => ['View timetables', 'Academics'],
        'timetable.manage' => ['Manage timetables', 'Academics'],
        'timetable.substitutions' => ['Manage timetable substitutions', 'Academics'],

        'students.view' => ['View students', 'Students'],
        'students.create' => ['Admit students', 'Students'],
        'students.edit' => ['Edit student records', 'Students'],
        'students.delete' => ['Archive students', 'Students'],
        'students.merge' => ['Review and merge duplicate students', 'Students'],
        'students.import' => ['Import students', 'Students'],
        'students.export' => ['Export student data', 'Students'],
        'guardians.view' => ['View guardians', 'Students'],
        'guardians.manage' => ['Manage guardians and links', 'Students'],

        'teachers.view' => ['View teachers', 'Staff'],
        'teachers.manage' => ['Manage teachers and assignments', 'Staff'],
        'staff.view' => ['View staff', 'Staff'],
        'staff.manage' => ['Manage staff records', 'Staff'],
        'staff.attendance.lock' => ['Lock staff attendance registers', 'Staff'],
        'staff.attendance.correct' => ['Request staff attendance corrections', 'Staff'],
        'staff.attendance.approve' => ['Approve staff attendance corrections', 'Staff'],

        'attendance.view' => ['View attendance', 'Attendance'],
        'attendance.mark' => ['Record attendance', 'Attendance'],
        'attendance.correct' => ['Request attendance corrections', 'Attendance'],
        'attendance.approve' => ['Approve attendance corrections', 'Attendance'],
        'attendance.lock' => ['Lock attendance registers', 'Attendance'],
        'attendance.reports' => ['View attendance reports', 'Attendance'],
        'sms.view' => ['View SMS notification logs', 'Attendance'],
        'sms.retry' => ['Retry failed SMS notifications', 'Attendance'],
        'sms.configure' => ['Configure SMS providers and templates', 'Attendance'],
        'sms.campaigns' => ['Send bulk SMS campaigns', 'Attendance'],

        'exams.view' => ['View examinations', 'Examinations'],
        'exams.create' => ['Create examinations', 'Examinations'],
        'exams.marks' => ['Enter and import marks', 'Examinations'],
        'exams.approve' => ['Review and approve results', 'Examinations'],
        'exams.publish' => ['Publish results', 'Examinations'],
        'exams.lock' => ['Lock published results', 'Examinations'],
        'exams.correct' => ['Correct published results with an audit trail', 'Examinations'],
        'exams.invigilation' => ['Manage exam invigilation rosters', 'Examinations'],
        'exams.item_analysis' => ['Run item analysis', 'Examinations'],
        'question_bank.manage' => ['Manage question bank', 'Examinations'],
        'results.view' => ['View results and report cards', 'Examinations'],
        'promotion.view' => ['View promotion reviews', 'Examinations'],
        'promotion.approve' => ['Approve promotions and graduation', 'Examinations'],
        'certificates.view' => ['View certificates and transcripts', 'Examinations'],
        'certificates.issue' => ['Issue certificates', 'Examinations'],
        'certificates.verify' => ['Verify certificates', 'Examinations'],

        'lms.view' => ['Access the learning platform', 'Learning'],
        'lms.manage' => ['Administer LMS settings', 'Learning'],
        'lms.courses.create' => ['Create and edit courses', 'Learning'],
        'lms.courses.publish' => ['Publish courses', 'Learning'],
        'lms.enroll' => ['Enroll students in courses', 'Learning'],
        'lms.grade' => ['Grade LMS work', 'Learning'],
        'lms.library.manage' => ['Manage e-library resources', 'Learning'],
        'library.catalogue.manage' => ['Manage physical library catalogue and copies', 'Learning'],
        'library.loans.manage' => ['Issue and return library loans', 'Learning'],
        'lms.quizzes.attempt' => ['Take online quizzes', 'Learning'],
        'discussions.moderate' => ['Moderate discussions', 'Learning'],

        'finance.view' => ['View finance records', 'Finance'],
        'finance.manage' => ['Create invoices and fee structures', 'Finance'],
        'finance.verify' => ['Verify payments and issue receipts', 'Finance'],
        'finance.refund' => ['Process refunds', 'Finance'],
        'finance.adjust' => ['Record finance adjustment entries', 'Finance'],
        'finance.configure' => ['Configure payment providers', 'Finance'],
        'finance.reports' => ['View financial reports', 'Finance'],

        'analytics.view' => ['View analytics dashboards', 'Analytics'],
        'analytics.predict' => ['Run predictive analytics', 'Analytics'],
        'indicators.manage' => ['Manage educational indicators', 'Analytics'],
        'reports.view' => ['View institutional reports', 'Analytics'],
        'reports.export' => ['Export reports', 'Analytics'],
        'reports.custom' => ['Build and schedule custom reports', 'Analytics'],

        'users.view' => ['View user accounts', 'Administration'],
        'users.manage' => ['Create and manage user accounts', 'Administration'],
        'roles.manage' => ['Manage roles and permissions', 'Administration'],
        'settings.view' => ['View system settings', 'Administration'],
        'settings.manage' => ['Manage system settings', 'Administration'],
        'announcements.manage' => ['Manage announcements', 'Administration'],
        'messages.use' => ['Use internal messaging', 'Administration'],
        'messages.oversight' => ['Audit internal communications', 'Administration'],
        'audit.view' => ['View audit logs', 'Administration'],
        'audit.export' => ['Export audit logs', 'Administration'],
        'backups.manage' => ['Manage backups', 'Administration'],
        'integrations.manage' => ['Manage integrations', 'Administration'],
    ];

    /**
     * Role definitions: slug => [name, scope, permission patterns].
     *
     * @var array<string, array{0: string, 1: string, 2: array<int, string>}>
     */
    public const ROLES = [
        'super_admin' => ['Platform Super Administrator', 'platform', ['*']],
        'multi_school_admin' => ['Multi-School Administrator', 'platform', [
            'platform.*', 'analytics.view', 'reports.view', 'reports.export', 'reports.custom',
            'users.view', 'audit.view', 'audit.export', 'announcements.manage',
        ]],
        'school_admin' => ['School Administrator', 'school', ['*']],
        'principal' => ['Principal', 'school', [
            'school.dashboard.view', 'academic.view', 'students.view', 'guardians.view',
            'teachers.view', 'staff.view', 'staff.attendance.lock', 'staff.attendance.approve',
            'attendance.view', 'attendance.reports',
            'sms.view', 'sms.campaigns', 'exams.view', 'exams.approve', 'exams.publish', 'exams.correct', 'results.view',
            'promotion.view', 'promotion.approve', 'certificates.view', 'reports.view',
            'reports.export', 'reports.custom', 'analytics.view', 'indicators.manage', 'lms.view',
            'lms.courses.publish', 'announcements.manage', 'users.view', 'messages.use', 'messages.oversight',
            'audit.view', 'audit.export', 'timetable.view',
        ]],
        'vice_principal' => ['Vice Principal', 'school', [
            'school.dashboard.view', 'academic.view', 'students.view', 'teachers.view',
            'attendance.view', 'attendance.reports', 'sms.view', 'exams.view',
            'results.view', 'promotion.view', 'certificates.view', 'reports.view',
            'analytics.view', 'lms.view', 'announcements.manage', 'timetable.view',
        ]],
        'academic_director' => ['Academic Director', 'school', [
            'school.dashboard.view', 'academic.view', 'academic.manage', 'timetable.view',
            'timetable.manage', 'timetable.substitutions', 'students.view', 'teachers.view', 'exams.view',
            'exams.create', 'exams.approve', 'exams.publish', 'exams.correct', 'exams.item_analysis',
            'exams.invigilation', 'question_bank.manage', 'results.view', 'promotion.view', 'reports.view',
            'reports.export', 'reports.custom', 'analytics.view', 'analytics.predict',
            'indicators.manage', 'lms.view', 'lms.courses.publish',
            'certificates.view', 'announcements.manage',
        ]],
        'registrar' => ['Registrar', 'school', [
            'school.dashboard.view', 'academic.view', 'students.view', 'students.create',
            'students.edit', 'students.merge', 'students.import', 'students.export', 'guardians.view',
            'guardians.manage', 'attendance.view', 'results.view', 'promotion.view',
            'certificates.view', 'certificates.issue', 'certificates.verify',
            'reports.view', 'reports.export', 'reports.custom', 'lms.enroll', 'announcements.manage',
            'timetable.view',
        ]],
        'teacher' => ['Teacher', 'school', [
            'school.dashboard.view', 'students.view', 'timetable.view', 'attendance.view',
            'attendance.mark', 'attendance.correct', 'exams.view', 'exams.create',
            'exams.marks', 'exams.item_analysis', 'question_bank.manage', 'results.view',
            'lms.view', 'lms.courses.create', 'lms.grade', 'lms.library.manage',
            'messages.use', 'reports.view', 'announcements.manage',
        ]],
        'instructor' => ['Subject Instructor', 'school', [
            'school.dashboard.view', 'students.view', 'timetable.view', 'exams.view',
            'exams.marks', 'results.view', 'lms.view', 'lms.courses.create',
            'lms.grade', 'lms.library.manage', 'messages.use',
        ]],
        'exam_officer' => ['Examination Officer', 'school', [
            'school.dashboard.view', 'academic.view', 'students.view', 'exams.view',
            'exams.create', 'exams.marks', 'exams.approve', 'exams.publish',
            'exams.lock', 'exams.correct', 'exams.invigilation', 'exams.item_analysis', 'question_bank.manage', 'results.view',
            'promotion.view', 'certificates.view', 'reports.view', 'reports.export', 'reports.custom',
            'analytics.view', 'timetable.view',
        ]],
        'finance_officer' => ['Finance Officer', 'school', [
            'school.dashboard.view', 'students.view', 'finance.view', 'finance.manage',
            'finance.verify', 'finance.refund', 'finance.adjust', 'finance.configure', 'finance.reports',
            'reports.view', 'reports.export', 'reports.custom', 'lms.enroll',
        ]],
        'hr_officer' => ['Human Resource Officer', 'school', [
            'school.dashboard.view', 'staff.view', 'staff.manage', 'staff.attendance.lock',
            'staff.attendance.correct', 'teachers.view',
            'attendance.view', 'attendance.reports', 'reports.view', 'announcements.manage',
        ]],
        'librarian' => ['Librarian', 'school', [
            'school.dashboard.view', 'lms.view', 'lms.library.manage', 'students.view',
            'library.catalogue.manage', 'library.loans.manage', 'reports.view', 'messages.use',
        ]],
        'ict_admin' => ['ICT Administrator', 'school', [
            'school.dashboard.view', 'school.settings.manage', 'users.view', 'users.manage',
            'settings.view', 'settings.manage', 'integrations.manage', 'sms.configure',
            'sms.view', 'sms.campaigns', 'audit.view', 'audit.export', 'backups.manage', 'lms.manage', 'reports.view',
        ]],
        'student' => ['Student', 'school', [
            'lms.view', 'lms.quizzes.attempt', 'messages.use', 'certificates.view',
        ]],
        'parent' => ['Parent / Guardian', 'school', [
            'messages.use', 'certificates.view',
        ]],
        'external_instructor' => ['External Instructor', 'school', [
            'lms.view', 'lms.courses.create', 'lms.grade', 'messages.use',
            'discussions.moderate',
        ]],
    ];

    public function run(): void
    {
        $permissionIds = [];

        foreach (self::PERMISSIONS as $slug => [$label, $group]) {
            $permission = Permission::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $label, 'group' => $group],
            );
            $permissionIds[$slug] = $permission->id;
        }

        $allSlugs = array_keys(self::PERMISSIONS);

        foreach (self::ROLES as $slug => [$name, $scope, $patterns]) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'scope' => $scope, 'is_system' => true],
            );

            $granted = array_values(array_filter($allSlugs, function (string $permission) use ($patterns, $scope) {
                // Platform permissions are never granted to school-scoped roles,
                // even through the wildcard, so no school administrator can
                // bypass school-level isolation.
                if ($scope !== 'platform' && str_starts_with($permission, 'platform.')) {
                    return false;
                }

                foreach ($patterns as $pattern) {
                    if ($pattern === '*' || $permission === $pattern) {
                        return true;
                    }

                    if (str_ends_with($pattern, '.*') && str_starts_with($permission, substr($pattern, 0, -1))) {
                        return true;
                    }
                }

                return false;
            }));

            $role->permissions()->sync(array_map(fn (string $slug) => $permissionIds[$slug], $granted));
        }

        $superAdmin = User::query()->firstOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Platform Administrator',
                'email' => 'admin@iems.local',
                'password' => Hash::make('Admin@12345'),
                'status' => 'active',
                'must_change_password' => true,
            ],
        );

        $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();

        if (! $superAdmin->roles()->where('role_id', $superAdminRole->id)->exists()) {
            $superAdmin->roles()->attach($superAdminRole->id, ['school_id' => null]);
        }
    }
}
