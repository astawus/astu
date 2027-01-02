<?php

use App\Http\Controllers\AcademicController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ComparativeAnalysisController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ExamInvigilationController;
use App\Http\Controllers\ExamMarkImportController;
use App\Http\Controllers\Finance\AdjustmentController;
use App\Http\Controllers\Finance\FeeController;
use App\Http\Controllers\Finance\InvoiceController;
use App\Http\Controllers\Finance\PaymentController;
use App\Http\Controllers\Finance\RefundController;
use App\Http\Controllers\Finance\ScholarshipController;
use App\Http\Controllers\Finance\SettingsController as FinanceSettingsController;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\GuardianImportController;
use App\Http\Controllers\IndicatorController;
use App\Http\Controllers\IndicatorDefinitionController;
use App\Http\Controllers\Library\CatalogueController as LibraryCatalogueController;
use App\Http\Controllers\Library\CirculationController as LibraryCirculationController;
use App\Http\Controllers\Lms\AssignmentController;
use App\Http\Controllers\Lms\CategoryController;
use App\Http\Controllers\Lms\CourseCertificateController;
use App\Http\Controllers\Lms\CourseController;
use App\Http\Controllers\Lms\DiscussionController;
use App\Http\Controllers\Lms\LibraryController;
use App\Http\Controllers\Lms\PackageController;
use App\Http\Controllers\Lms\QuizController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MonitoringEvaluationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PdfExportController;
use App\Http\Controllers\Platform\BackupController;
use App\Http\Controllers\Platform\PlatformReportController;
use App\Http\Controllers\Platform\QueueController;
use App\Http\Controllers\Platform\SchoolContextController;
use App\Http\Controllers\Platform\SchoolController as PlatformSchoolController;
use App\Http\Controllers\Platform\SettingsController as PlatformSettingsController;
use App\Http\Controllers\Portal\ParentPortalController;
use App\Http\Controllers\Portal\StudentPortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileTwoFactorController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportDefinitionController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SmsCampaignController;
use App\Http\Controllers\SmsNotificationController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentImportController;
use App\Http\Controllers\StudentMergeController;
use App\Http\Controllers\StudentMonitoringController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TimetableController;
use App\Http\Controllers\TimetableSubstitutionController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public routes
|--------------------------------------------------------------------------
*/
Route::get('/', [PublicSiteController::class, 'home'])->name('public.home');
Route::get('/schools/{school:slug}', [PublicSiteController::class, 'school'])->name('public.school');
Route::get('/verify/{number}', [PublicSiteController::class, 'verify'])->name('public.verify');

// Learning package runtime assets are authenticated by a short-lived, package-bound
// token rather than a session so sandboxed opaque-origin iframes can load them.
Route::get('/lms/packages/{package}/runtime/{token}/{path?}', [PackageController::class, 'runtime'])
    ->where('path', '.*')
    ->name('lms.packages.runtime');

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
    Route::get('/two-factor/challenge', [TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
    Route::post('/two-factor/challenge', [TwoFactorChallengeController::class, 'verify'])->name('two-factor.verify');
});
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Authenticated application
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'redirect'])->name('dashboard');
    Route::get('/platform/dashboard', [DashboardController::class, 'platform'])->name('platform.dashboard');
    Route::get('/school/dashboard', [DashboardController::class, 'school'])->name('school.dashboard');
    Route::get('/teacher/dashboard', [DashboardController::class, 'teacher'])->name('teacher.dashboard');
    Route::get('/student/dashboard', [DashboardController::class, 'student'])->name('student.dashboard');
    Route::get('/parent/dashboard', [DashboardController::class, 'parent'])->name('parent.dashboard');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::get('/pdf-exports/{pdfExport}/download', [PdfExportController::class, 'download'])->name('pdf-exports.download');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/password', [ProfileController::class, 'passwordEdit'])->name('profile.password.edit');
    Route::put('/profile/password', [ProfileController::class, 'passwordUpdate'])->name('profile.password.update');
    Route::get('/profile/two-factor', [ProfileTwoFactorController::class, 'edit'])->name('profile.two-factor.edit');
    Route::post('/profile/two-factor/setup', [ProfileTwoFactorController::class, 'setup'])->name('profile.two-factor.setup');
    Route::post('/profile/two-factor/confirm', [ProfileTwoFactorController::class, 'confirm'])->name('profile.two-factor.confirm');
    Route::delete('/profile/two-factor', [ProfileTwoFactorController::class, 'disable'])->name('profile.two-factor.disable');
    Route::post('/profile/two-factor/recovery-codes', [ProfileTwoFactorController::class, 'regenerateRecoveryCodes'])->name('profile.two-factor.recovery-codes');

    Route::get('/platform/context/{school?}', [SchoolContextController::class, 'switch'])
        ->name('platform.context');

    /*
    | Platform administration
    */
    Route::prefix('platform')->name('platform.')->middleware('can:platform.schools.view')->group(function () {
        Route::get('/schools', [PlatformSchoolController::class, 'index'])->name('schools.index');
        Route::get('/schools/create', [PlatformSchoolController::class, 'create'])->middleware('can:platform.schools.manage')->name('schools.create');
        Route::post('/schools', [PlatformSchoolController::class, 'store'])->middleware('can:platform.schools.manage')->name('schools.store');
        Route::get('/schools/{school}', [PlatformSchoolController::class, 'show'])->name('schools.show');
        Route::get('/schools/{school}/edit', [PlatformSchoolController::class, 'edit'])->middleware('can:platform.schools.manage')->name('schools.edit');
        Route::put('/schools/{school}', [PlatformSchoolController::class, 'update'])->middleware('can:platform.schools.manage')->name('schools.update');
        Route::patch('/schools/{school}/status', [PlatformSchoolController::class, 'updateStatus'])->middleware('can:platform.schools.manage')->name('schools.status');
        Route::get('/reports', [PlatformReportController::class, 'index'])->middleware(['can:platform.reports.view', 'throttle:reports'])->name('reports.index');
        Route::get('/reports/comparison', [PlatformReportController::class, 'comparison'])->middleware(['can:platform.reports.view', 'throttle:reports'])->name('reports.comparison');
        Route::get('/reports/predictions', [PlatformReportController::class, 'predictions'])->middleware(['can:platform.reports.view', 'throttle:reports'])->name('reports.predictions');
        Route::get('/reports/monitoring', [MonitoringEvaluationController::class, 'platform'])->middleware(['can:platform.reports.view', 'throttle:reports'])->name('reports.monitoring');
        Route::get('/backups', [BackupController::class, 'index'])->middleware('can:backups.manage')->name('backups.index');
        Route::get('/backups/{filename}', [BackupController::class, 'download'])->middleware('can:backups.manage')->where('filename', '[A-Za-z0-9._-]+')->name('backups.download');
        Route::get('/queue', [QueueController::class, 'index'])->middleware('can:platform.queue.manage')->name('queue.index');
        Route::post('/queue/{uuid}/retry', [QueueController::class, 'retry'])->middleware('can:platform.queue.manage')->where('uuid', '[A-Za-z0-9-]+')->name('queue.retry');
        Route::post('/queue/{uuid}/forget', [QueueController::class, 'forget'])->middleware('can:platform.queue.manage')->where('uuid', '[A-Za-z0-9-]+')->name('queue.forget');
        Route::get('/settings', [PlatformSettingsController::class, 'index'])->middleware('can:platform.settings.manage')->name('settings.index');
        Route::post('/settings', [PlatformSettingsController::class, 'update'])->middleware('can:platform.settings.manage')->name('settings.update');
    });

    /*
    | Academic structure
    */
    Route::get('/academic', [AcademicController::class, 'index'])->middleware('can:academic.view')->name('academic.index');
    Route::middleware('can:academic.manage')->group(function () {
        Route::post('/academic/years', [AcademicController::class, 'storeYear'])->name('academic.years.store');
        Route::put('/academic/years/{academicYear}', [AcademicController::class, 'updateYear'])->name('academic.years.update');
        Route::delete('/academic/years/{academicYear}', [AcademicController::class, 'destroyYear'])->name('academic.years.destroy');
        Route::post('/academic/years/{academicYear}/activate', [AcademicController::class, 'activateYear'])->name('academic.years.activate');
        Route::post('/academic/terms', [AcademicController::class, 'storeTerm'])->name('academic.terms.store');
        Route::put('/academic/terms/{academicTerm}', [AcademicController::class, 'updateTerm'])->name('academic.terms.update');
        Route::delete('/academic/terms/{academicTerm}', [AcademicController::class, 'destroyTerm'])->name('academic.terms.destroy');
        Route::post('/academic/grades', [AcademicController::class, 'storeGrade'])->name('academic.grades.store');
        Route::put('/academic/grades/{gradeLevel}', [AcademicController::class, 'updateGrade'])->name('academic.grades.update');
        Route::delete('/academic/grades/{gradeLevel}', [AcademicController::class, 'destroyGrade'])->name('academic.grades.destroy');
        Route::post('/academic/grades/quick-setup', [AcademicController::class, 'quickSetup'])->name('academic.grades.quick');
        Route::post('/academic/sections', [AcademicController::class, 'storeSection'])->name('academic.sections.store');
        Route::put('/academic/sections/{section}', [AcademicController::class, 'updateSection'])->name('academic.sections.update');
        Route::delete('/academic/sections/{section}', [AcademicController::class, 'destroySection'])->name('academic.sections.destroy');
        Route::post('/academic/subjects', [AcademicController::class, 'storeSubject'])->name('academic.subjects.store');
        Route::put('/academic/subjects/{subject}', [AcademicController::class, 'updateSubject'])->name('academic.subjects.update');
        Route::delete('/academic/subjects/{subject}', [AcademicController::class, 'destroySubject'])->name('academic.subjects.destroy');
        Route::post('/academic/classrooms', [AcademicController::class, 'storeClassroom'])->name('academic.classrooms.store');
        Route::delete('/academic/classrooms/{classroom}', [AcademicController::class, 'destroyClassroom'])->name('academic.classrooms.destroy');
        Route::post('/academic/grading', [AcademicController::class, 'updateGrading'])->name('academic.grading.update');
    });

    /*
    | Students and guardians
    */
    Route::middleware('can:students.import')->group(function () {
        Route::get('/students/import', [StudentImportController::class, 'create'])->name('students.import.form');
        Route::get('/students/import/template', [StudentImportController::class, 'template'])->name('students.import.template');
        Route::post('/students/import/analyze', [StudentImportController::class, 'analyze'])->name('students.import.analyze');
        Route::post('/students/import/preview', [StudentImportController::class, 'preview'])->name('students.import.preview');
        Route::post('/students/import/confirm', [StudentImportController::class, 'confirm'])->name('students.import.confirm');
        Route::get('/students/import/{token}/errors', [StudentImportController::class, 'errors'])->name('students.import.errors');
    });
    Route::middleware('can:guardians.manage')->group(function () {
        Route::get('/students/guardians/import', [GuardianImportController::class, 'create'])->name('students.guardians.import.form');
        Route::get('/students/guardians/import/template', [GuardianImportController::class, 'template'])->name('students.guardians.import.template');
        Route::post('/students/guardians/import/analyze', [GuardianImportController::class, 'analyze'])->name('students.guardians.import.analyze');
        Route::post('/students/guardians/import/preview', [GuardianImportController::class, 'preview'])->name('students.guardians.import.preview');
        Route::post('/students/guardians/import/confirm', [GuardianImportController::class, 'confirm'])->name('students.guardians.import.confirm');
        Route::get('/students/guardians/import/{token}/errors', [GuardianImportController::class, 'errors'])->name('students.guardians.import.errors');
    });
    Route::middleware('can:guardians.manage')->group(function () {
        Route::get('/guardians/create', [GuardianController::class, 'create'])->name('guardians.create');
        Route::post('/guardians', [GuardianController::class, 'store'])->name('guardians.store');
        Route::get('/guardians/{guardian}/edit', [GuardianController::class, 'edit'])->whereNumber('guardian')->name('guardians.edit');
        Route::put('/guardians/{guardian}', [GuardianController::class, 'update'])->whereNumber('guardian')->name('guardians.update');
        Route::post('/guardians/{guardian}/verify', [GuardianController::class, 'verifyPhone'])->whereNumber('guardian')->name('guardians.verify');
        Route::post('/guardians/{guardian}/unverify', [GuardianController::class, 'unverifyPhone'])->whereNumber('guardian')->name('guardians.unverify');
        Route::post('/guardians/{guardian}/account', [GuardianController::class, 'createAccount'])->whereNumber('guardian')->name('guardians.account');
        Route::post('/guardians/{guardian}/students', [GuardianController::class, 'linkStudent'])->whereNumber('guardian')->name('guardians.students.store');
        Route::delete('/guardians/{guardian}/students/{student}', [GuardianController::class, 'unlinkStudent'])->whereNumber(['guardian', 'student'])->name('guardians.students.destroy');
    });
    Route::middleware('can:guardians.view')->group(function () {
        Route::get('/guardians', [GuardianController::class, 'index'])->name('guardians.index');
        Route::get('/guardians/{guardian}', [GuardianController::class, 'show'])->whereNumber('guardian')->name('guardians.show');
    });
    Route::middleware(['can:students.view', 'can:students.merge'])->group(function () {
        Route::get('/students/duplicates', [StudentMergeController::class, 'index'])->name('students.duplicates');
        Route::get('/students/duplicates/preview', [StudentMergeController::class, 'preview'])->name('students.merge.preview');
        Route::post('/students/merge', [StudentMergeController::class, 'merge'])->name('students.merge');
    });
    Route::middleware('can:students.view')->group(function () {
        Route::get('/students', [StudentController::class, 'index'])->name('students.index');
        Route::get('/students/roster', [StudentController::class, 'roster'])->name('students.roster');
        Route::get('/students/roster/export', [StudentController::class, 'rosterExport'])->middleware(['can:students.export', 'throttle:exports'])->name('students.roster.export');
        Route::get('/students/export', [StudentController::class, 'export'])->middleware(['can:students.export', 'throttle:exports'])->name('students.export');
        Route::get('/students/{student}', [StudentController::class, 'show'])->withTrashed()->name('students.show');
        Route::get('/students/{student}/photo', [StudentController::class, 'photo'])->withTrashed()->name('students.photo');
        Route::get('/students/{student}/id-card', [StudentController::class, 'idCard'])->name('students.id-card');
        Route::get('/students/{student}/id-card/pdf', [StudentController::class, 'idCardPdf'])->name('students.id-card.pdf');
        Route::get('/students/{student}/registration-form', [StudentController::class, 'registrationForm'])->name('students.registration-form');
    });
    Route::post('/students', [StudentController::class, 'store'])->middleware('can:students.create')->name('students.store');
    Route::get('/students/create/form', [StudentController::class, 'create'])->middleware('can:students.create')->name('students.create');
    Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->middleware('can:students.edit')->name('students.edit');
    Route::put('/students/{student}', [StudentController::class, 'update'])->middleware('can:students.edit')->name('students.update');
    Route::delete('/students/{student}', [StudentController::class, 'archive'])->middleware('can:students.delete')->name('students.archive');
    Route::post('/students/import', [StudentController::class, 'import'])->middleware('can:students.import')->name('students.import');
    Route::post('/students/{student}/guardians', [StudentController::class, 'linkGuardian'])->middleware('can:guardians.manage')->name('students.guardians.store');
    Route::delete('/students/{student}/guardians/{guardian}', [StudentController::class, 'unlinkGuardian'])->middleware('can:guardians.manage')->name('students.guardians.destroy');
    Route::post('/students/{student}/guardians/{guardian}/account', [StudentController::class, 'createGuardianAccount'])->middleware('can:guardians.manage')->name('students.guardians.account');
    Route::post('/students/{student}/guardians/{guardian}/verify', [StudentController::class, 'verifyGuardianPhone'])->middleware('can:guardians.manage')->name('students.guardians.verify');
    Route::post('/students/{student}/account', [StudentController::class, 'createStudentAccount'])->middleware('can:students.edit')->name('students.account');
    Route::post('/students/{student}/enrollment', [StudentController::class, 'storeEnrollment'])->middleware('can:students.edit')->name('students.enrollment.store');
    Route::post('/students/{student}/transfer', [StudentController::class, 'transfer'])->middleware('can:students.edit')->name('students.transfer');

    /*
    | Teachers and staff
    */
    Route::get('/teachers', [TeacherController::class, 'index'])->middleware('can:teachers.view')->name('teachers.index');
    Route::get('/teachers/create', [TeacherController::class, 'create'])->middleware('can:teachers.manage')->name('teachers.create');
    Route::post('/teachers', [TeacherController::class, 'store'])->middleware('can:teachers.manage')->name('teachers.store');
    Route::get('/teachers/{teacher}', [TeacherController::class, 'show'])->middleware('can:teachers.view')->name('teachers.show');
    Route::put('/teachers/{teacher}', [TeacherController::class, 'update'])->middleware('can:teachers.manage')->name('teachers.update');
    Route::post('/teachers/{teacher}/assignments', [TeacherController::class, 'storeAssignment'])->middleware('can:teachers.manage')->name('teachers.assignments.store');
    Route::delete('/teachers/assignments/{assignment}', [TeacherController::class, 'destroyAssignment'])->middleware('can:teachers.manage')->name('teachers.assignments.destroy');
    Route::post('/teachers/{teacher}/account', [TeacherController::class, 'createAccount'])->middleware('can:teachers.manage')->name('teachers.account');

    Route::get('/staff', [StaffController::class, 'index'])->middleware('can:staff.view')->name('staff.index');
    Route::get('/staff/attendance', [StaffController::class, 'attendance'])->middleware('can:staff.view')->name('staff.attendance.index');
    Route::post('/staff/attendance', [StaffController::class, 'storeAttendance'])->middleware('can:staff.manage')->name('staff.attendance.store');
    Route::post('/staff/attendance/lock', [StaffController::class, 'lockAttendance'])->middleware('can:staff.attendance.lock')->name('staff.attendance.lock');
    Route::get('/staff/attendance/corrections', [StaffController::class, 'attendanceCorrections'])->middleware('can:staff.view')->name('staff.attendance.corrections');
    Route::post('/staff/attendance/records/{record}/corrections', [StaffController::class, 'requestAttendanceCorrection'])->middleware('can:staff.attendance.correct')->name('staff.attendance.corrections.store');
    Route::post('/staff/attendance/corrections/{correction}/review', [StaffController::class, 'reviewAttendanceCorrection'])->middleware('can:staff.attendance.approve')->name('staff.attendance.corrections.review');
    Route::get('/staff/leave', [StaffController::class, 'leave'])->middleware('can:staff.view')->name('staff.leave.index');
    Route::post('/staff/leave', [StaffController::class, 'storeLeave'])->middleware('can:staff.manage')->name('staff.leave.store');
    Route::post('/staff/leave/{leaveRecord}/review', [StaffController::class, 'reviewLeave'])->middleware('can:staff.manage')->name('staff.leave.review');
    Route::post('/staff', [StaffController::class, 'store'])->middleware('can:staff.manage')->name('staff.store');
    Route::put('/staff/{staff}', [StaffController::class, 'update'])->middleware('can:staff.manage')->name('staff.update');

    Route::get('/timetable', [TimetableController::class, 'index'])->middleware('can:timetable.view')->name('timetable.index');
    Route::get('/timetable/pdf', [TimetableController::class, 'pdf'])->middleware('can:timetable.view')->name('timetable.pdf');
    Route::post('/timetable', [TimetableController::class, 'store'])->middleware('can:timetable.manage')->name('timetable.store');
    Route::delete('/timetable/{session}', [TimetableController::class, 'destroy'])->middleware('can:timetable.manage')->name('timetable.destroy');
    Route::get('/timetable/substitutions', [TimetableSubstitutionController::class, 'index'])->middleware('can:timetable.view')->name('timetable.substitutions.index');
    Route::post('/timetable/substitutions', [TimetableSubstitutionController::class, 'store'])->middleware('can:timetable.substitutions')->name('timetable.substitutions.store');
    Route::post('/timetable/substitutions/{substitution}/assign', [TimetableSubstitutionController::class, 'assign'])->middleware('can:timetable.substitutions')->name('timetable.substitutions.assign');
    Route::delete('/timetable/substitutions/{substitution}', [TimetableSubstitutionController::class, 'destroy'])->middleware('can:timetable.substitutions')->name('timetable.substitutions.destroy');

    /*
    | Attendance and SMS
    */
    Route::get('/attendance/mark', [AttendanceController::class, 'mark'])->middleware('can:attendance.mark')->name('attendance.mark');
    Route::post('/attendance', [AttendanceController::class, 'store'])->middleware('can:attendance.mark')->name('attendance.store');
    Route::post('/attendance/sync', [AttendanceController::class, 'sync'])->middleware('can:attendance.mark')->name('attendance.sync');
    Route::get('/attendance/sessions', [AttendanceController::class, 'sessions'])->middleware('can:attendance.view')->name('attendance.sessions');
    Route::get('/attendance/sessions/{session}', [AttendanceController::class, 'show'])->middleware('can:attendance.view')->name('attendance.sessions.show');
    Route::post('/attendance/sessions/{session}/lock', [AttendanceController::class, 'lock'])->middleware('can:attendance.lock')->name('attendance.sessions.lock');
    Route::get('/attendance/corrections', [AttendanceController::class, 'corrections'])->middleware('can:attendance.view')->name('attendance.corrections');
    Route::post('/attendance/records/{record}/corrections', [AttendanceController::class, 'requestCorrection'])->middleware('can:attendance.correct')->name('attendance.corrections.store');
    Route::post('/attendance/corrections/{correction}/review', [AttendanceController::class, 'reviewCorrection'])->middleware('can:attendance.approve')->name('attendance.corrections.review');
    Route::get('/attendance/reports', [AttendanceController::class, 'reports'])->middleware(['can:attendance.reports', 'throttle:reports'])->name('attendance.reports');
    Route::get('/attendance/reports/export', [AttendanceController::class, 'exportReports'])->middleware(['can:attendance.reports', 'throttle:exports'])->name('attendance.reports.export');

    Route::get('/sms', [SmsNotificationController::class, 'index'])->middleware('can:sms.view')->name('sms.index');
    Route::prefix('sms/campaigns')->name('sms.campaigns.')->group(function () {
        Route::get('/', [SmsCampaignController::class, 'index'])->middleware('can:sms.view')->name('index');
        Route::get('/create', [SmsCampaignController::class, 'create'])->middleware('can:sms.campaigns')->name('create');
        Route::get('/preview', [SmsCampaignController::class, 'preview'])->middleware('can:sms.campaigns')->name('preview');
        Route::post('/', [SmsCampaignController::class, 'store'])->middleware('can:sms.campaigns')->name('store');
        Route::get('/{campaign}', [SmsCampaignController::class, 'show'])->middleware('can:sms.view')->name('show');
        Route::post('/{campaign}/dispatch', [SmsCampaignController::class, 'dispatch'])->middleware('can:sms.campaigns')->name('dispatch');
        Route::delete('/{campaign}', [SmsCampaignController::class, 'destroy'])->middleware('can:sms.campaigns')->name('destroy');
    });
    Route::get('/sms/{outbox}', [SmsNotificationController::class, 'show'])->middleware('can:sms.view')->name('sms.show');
    Route::post('/sms/{outbox}/retry', [SmsNotificationController::class, 'retry'])->middleware('can:sms.retry')->name('sms.retry');
    Route::post('/sms/{outbox}/cancel', [SmsNotificationController::class, 'cancel'])->middleware('can:sms.retry')->name('sms.cancel');

    /*
    | Examinations, results, promotion, certificates
    */
    Route::get('/exams', [ExamController::class, 'index'])->middleware('can:exams.view')->name('exams.index');
    Route::get('/exams/create', [ExamController::class, 'create'])->middleware('can:exams.create')->name('exams.create');
    Route::post('/exams', [ExamController::class, 'store'])->middleware('can:exams.create')->name('exams.store');
    Route::get('/exams/{exam}', [ExamController::class, 'show'])->middleware('can:exams.view')->name('exams.show');
    Route::post('/exams/{exam}/marks', [ExamController::class, 'storeMarks'])->middleware('can:exams.marks')->name('exams.marks.store');
    Route::post('/exams/{exam}/marks/correct', [ExamController::class, 'correctMark'])->middleware('can:exams.correct')->name('exams.marks.correct');
    Route::middleware('can:exams.marks')->group(function () {
        Route::get('/exams/{exam}/marks/import', [ExamMarkImportController::class, 'create'])->name('exams.marks.import.form');
        Route::get('/exams/{exam}/marks/import/template', [ExamMarkImportController::class, 'template'])->name('exams.marks.import.template');
        Route::post('/exams/{exam}/marks/import/analyze', [ExamMarkImportController::class, 'analyze'])->name('exams.marks.import.analyze');
        Route::post('/exams/{exam}/marks/import/preview', [ExamMarkImportController::class, 'preview'])->name('exams.marks.import.preview');
        Route::post('/exams/{exam}/marks/import/confirm', [ExamMarkImportController::class, 'confirm'])->name('exams.marks.import.confirm');
        Route::get('/exams/{exam}/marks/import/{token}/errors', [ExamMarkImportController::class, 'errors'])->name('exams.marks.import.errors');
    });
    Route::post('/exams/{exam}/submit', [ExamController::class, 'submit'])->middleware('can:exams.marks')->name('exams.submit');
    Route::post('/exams/{exam}/approve', [ExamController::class, 'approve'])->middleware('can:exams.approve')->name('exams.approve');
    Route::post('/exams/{exam}/publish', [ExamController::class, 'publish'])->middleware('can:exams.publish')->name('exams.publish');
    Route::post('/exams/{exam}/lock', [ExamController::class, 'lock'])->middleware('can:exams.lock')->name('exams.lock');
    Route::get('/exams/{exam}/invigilation', [ExamInvigilationController::class, 'index'])->middleware('can:exams.view')->name('exams.invigilation.index');
    Route::post('/exams/{exam}/invigilation', [ExamInvigilationController::class, 'store'])->middleware('can:exams.invigilation')->name('exams.invigilation.store');
    Route::delete('/exams/{exam}/invigilation/{invigilation}', [ExamInvigilationController::class, 'destroy'])->middleware('can:exams.invigilation')->name('exams.invigilation.destroy');
    Route::post('/exams/{exam}/paper', [ExamController::class, 'uploadPaper'])->middleware('can:exams.create')->name('exams.paper.store');
    Route::get('/exams/{exam}/paper', [ExamController::class, 'downloadPaper'])->middleware('can:exams.view')->name('exams.paper.download');
    Route::delete('/exams/{exam}/paper', [ExamController::class, 'deletePaper'])->middleware('can:exams.create')->name('exams.paper.destroy');
    Route::post('/exams/{exam}/questions', [ExamController::class, 'storeQuestion'])->middleware('can:question_bank.manage')->name('exams.questions.store');
    Route::post('/exams/{exam}/questions/import', [ExamController::class, 'importQuestions'])->middleware('can:question_bank.manage')->name('exams.questions.import');
    Route::delete('/exams/{exam}/questions/{question}', [ExamController::class, 'destroyQuestion'])->middleware('can:question_bank.manage')->name('exams.questions.destroy');
    Route::get('/exams/{exam}/responses', [ExamController::class, 'responses'])->middleware('can:exams.marks')->name('exams.responses');
    Route::post('/exams/{exam}/responses', [ExamController::class, 'storeResponses'])->middleware('can:exams.marks')->name('exams.responses.store');
    Route::get('/exams/{exam}/analysis', [ExamController::class, 'analysis'])->middleware('can:exams.item_analysis')->name('exams.analysis');

    Route::get('/results', [ResultController::class, 'index'])->middleware('can:results.view')->name('results.index');
    Route::get('/results/roster/export', [ResultController::class, 'exportRoster'])->middleware(['can:results.view', 'throttle:exports'])->name('results.roster.export');
    Route::get('/results/students/{student}', [ResultController::class, 'student'])->middleware('can:results.view')->name('results.student');
    Route::get('/results/students/{student}/report-card', [ResultController::class, 'reportCard'])->middleware('can:results.view')->name('results.report-card');
    Route::get('/results/students/{student}/transcript', [ResultController::class, 'transcript'])->middleware('can:results.view')->name('results.transcript');
    Route::post('/results/students/{student}/pdf-exports', [ResultController::class, 'storePdfExport'])->middleware('can:results.view')->name('results.pdf-exports.store');

    Route::get('/promotion', [PromotionController::class, 'index'])->middleware('can:promotion.view')->name('promotion.index');
    Route::post('/promotion/{student}/decide', [PromotionController::class, 'decide'])->middleware('can:promotion.approve')->name('promotion.decide');
    Route::post('/promotion/approve-all', [PromotionController::class, 'approveAll'])->middleware('can:promotion.approve')->name('promotion.approve-all');

    Route::get('/certificates', [CertificateController::class, 'index'])->middleware('can:certificates.view')->name('certificates.index');
    Route::post('/certificates', [CertificateController::class, 'store'])->middleware('can:certificates.issue')->name('certificates.store');
    Route::post('/certificates/promotion/bulk', [CertificateController::class, 'storePromotionBatch'])->middleware('can:certificates.issue')->name('certificates.promotion.bulk');
    Route::post('/certificates/promotion/{student}', [CertificateController::class, 'storePromotion'])->middleware('can:certificates.issue')->name('certificates.promotion.store');
    Route::post('/certificates/{certificate}/reissue', [CertificateController::class, 'reissue'])->middleware('can:certificates.issue')->name('certificates.reissue');
    Route::get('/certificates/{certificate}/pdf', [CertificateController::class, 'pdf'])->middleware('can:certificates.view')->name('certificates.pdf');
    Route::get('/certificates/{certificate}', [CertificateController::class, 'show'])->middleware('can:certificates.view')->name('certificates.show');

    Route::get('/analytics', [AnalyticsController::class, 'index'])->middleware(['can:analytics.view', 'throttle:analytics'])->name('analytics.index');
    Route::post('/analytics/predict', [AnalyticsController::class, 'train'])->middleware(['can:analytics.predict', 'throttle:analytics'])->name('analytics.train');
    Route::get('/analytics/comparison', [ComparativeAnalysisController::class, 'index'])->middleware(['can:analytics.view', 'throttle:analytics'])->name('analytics.comparison');
    Route::get('/analytics/students', [StudentMonitoringController::class, 'index'])->middleware(['can:analytics.view', 'throttle:analytics'])->name('analytics.students.index');
    Route::get('/analytics/students/{student}', [StudentMonitoringController::class, 'show'])->middleware(['can:analytics.view', 'throttle:analytics'])->name('analytics.students.show');
    Route::get('/analytics/monitoring', [MonitoringEvaluationController::class, 'index'])->middleware(['can:analytics.view', 'throttle:analytics'])->name('analytics.monitoring');

    Route::get('/indicators/definitions', [IndicatorDefinitionController::class, 'index'])->middleware('can:analytics.view')->name('indicators.definitions.index');
    Route::middleware('can:indicators.manage')->group(function () {
        Route::post('/indicators/definitions', [IndicatorDefinitionController::class, 'store'])->name('indicators.definitions.store');
        Route::post('/indicators/definitions/restore-defaults', [IndicatorDefinitionController::class, 'restoreDefaults'])->name('indicators.definitions.restore');
        Route::put('/indicators/definitions/{definition}', [IndicatorDefinitionController::class, 'update'])->name('indicators.definitions.update');
        Route::delete('/indicators/definitions/{definition}', [IndicatorDefinitionController::class, 'destroy'])->name('indicators.definitions.destroy');
    });

    Route::get('/indicators', [IndicatorController::class, 'index'])->middleware('can:analytics.view')->name('indicators.index');
    Route::post('/indicators', [IndicatorController::class, 'store'])->middleware('can:indicators.manage')->name('indicators.store');
    Route::put('/indicators/{indicator}', [IndicatorController::class, 'update'])->middleware('can:indicators.manage')->name('indicators.update');
    Route::delete('/indicators/{indicator}', [IndicatorController::class, 'destroy'])->middleware('can:indicators.manage')->name('indicators.destroy');

    /*
    | Learning management system
    */
    Route::get('/lms/courses', [CourseController::class, 'index'])->middleware('can:lms.view')->name('lms.courses.index');
    Route::get('/lms/courses/create', [CourseController::class, 'create'])->middleware('can:lms.courses.create')->name('lms.courses.create');
    Route::post('/lms/courses', [CourseController::class, 'store'])->middleware('can:lms.courses.create')->name('lms.courses.store');
    Route::get('/lms/courses/{course}', [CourseController::class, 'show'])->middleware('can:lms.view')->name('lms.courses.show');
    Route::put('/lms/courses/{course}', [CourseController::class, 'update'])->middleware('can:lms.courses.create')->name('lms.courses.update');
    Route::delete('/lms/courses/{course}', [CourseController::class, 'destroy'])->middleware('can:lms.manage')->name('lms.courses.destroy');
    Route::post('/lms/courses/{course}/submit', [CourseController::class, 'submitForPublication'])->middleware('can:lms.courses.create')->name('lms.courses.submit');
    Route::post('/lms/courses/{course}/approve', [CourseController::class, 'approvePublication'])->middleware('can:lms.courses.publish')->name('lms.courses.approve');
    Route::post('/lms/courses/{course}/reject', [CourseController::class, 'rejectPublication'])->middleware('can:lms.courses.publish')->name('lms.courses.reject');
    Route::post('/lms/courses/{course}/unpublish', [CourseController::class, 'unpublish'])->middleware('can:lms.courses.publish')->name('lms.courses.unpublish');
    Route::post('/lms/courses/{course}/enroll', [CourseController::class, 'enrollSelf'])->middleware('can:lms.view')->name('lms.courses.enroll');
    Route::post('/lms/courses/{course}/enroll-student', [CourseController::class, 'enrollStudent'])->middleware('can:lms.enroll')->name('lms.courses.enroll-student');
    Route::get('/lms/courses/{course}/learn', [CourseController::class, 'learn'])->middleware('can:lms.view')->name('lms.courses.learn');
    Route::post('/lms/courses/{course}/lessons', [CourseController::class, 'storeLesson'])->middleware('can:lms.courses.create')->name('lms.lessons.store');
    Route::delete('/lms/lessons/{lesson}', [CourseController::class, 'destroyLesson'])->middleware('can:lms.courses.create')->name('lms.lessons.destroy');
    Route::post('/lms/lessons/{lesson}/complete', [CourseController::class, 'completeLesson'])->middleware('can:lms.view')->name('lms.lessons.complete');
    Route::post('/lms/lessons/{lesson}/package', [PackageController::class, 'store'])->middleware('can:lms.courses.create')->name('lms.packages.store');
    Route::delete('/lms/packages/{package}', [PackageController::class, 'destroy'])->middleware('can:lms.courses.create')->name('lms.packages.destroy');
    Route::get('/lms/packages/{package}/launch', [PackageController::class, 'launch'])->middleware('can:lms.view')->name('lms.packages.launch');
    Route::post('/lms/packages/{package}/progress', [PackageController::class, 'progress'])->middleware('can:lms.view')->name('lms.packages.progress');
    Route::post('/lms/courses/{course}/modules', [CourseController::class, 'storeModule'])->middleware('can:lms.courses.create')->name('lms.modules.store');

    Route::post('/lms/courses/{course}/assignments', [AssignmentController::class, 'store'])->middleware('can:lms.courses.create')->name('lms.assignments.store');
    Route::get('/lms/assignments/{assignment}', [AssignmentController::class, 'show'])->middleware('can:lms.view')->name('lms.assignments.show');
    Route::post('/lms/assignments/{assignment}/submit', [AssignmentController::class, 'submit'])->middleware('can:lms.view')->name('lms.assignments.submit');
    Route::post('/lms/submissions/{submission}/grade', [AssignmentController::class, 'grade'])->middleware('can:lms.grade')->name('lms.submissions.grade');

    Route::post('/lms/courses/{course}/quizzes', [QuizController::class, 'store'])->middleware('can:lms.courses.create')->name('lms.quizzes.store');
    Route::get('/lms/quizzes/{quiz}', [QuizController::class, 'show'])->middleware('can:lms.view')->name('lms.quizzes.show');
    Route::post('/lms/quizzes/{quiz}/questions', [QuizController::class, 'storeQuestion'])->middleware('can:lms.courses.create')->name('lms.quizzes.questions');
    Route::post('/lms/quizzes/{quiz}/attempt', [QuizController::class, 'startAttempt'])->middleware('can:lms.quizzes.attempt')->name('lms.quizzes.attempt');
    Route::post('/lms/attempts/{attempt}/submit', [QuizController::class, 'submitAttempt'])->middleware('can:lms.quizzes.attempt')->name('lms.attempts.submit');

    Route::get('/lms/library', [LibraryController::class, 'index'])->middleware('can:lms.view')->name('lms.library.index');
    Route::post('/lms/library', [LibraryController::class, 'store'])->middleware('can:lms.library.manage')->name('lms.library.store');
    Route::get('/lms/library/{material}/download', [LibraryController::class, 'download'])->middleware('can:lms.view')->name('lms.library.download');

    /*
    | Physical library catalogue, labels and circulation
    */
    Route::get('/library', [LibraryCatalogueController::class, 'index'])->middleware('can:lms.view')->name('library.catalogue.index');
    Route::get('/library/manage', [LibraryCatalogueController::class, 'manage'])->middleware('can:library.catalogue.manage')->name('library.catalogue.manage');
    Route::post('/library/titles', [LibraryCatalogueController::class, 'storeTitle'])->middleware('can:library.catalogue.manage')->name('library.titles.store');
    Route::delete('/library/titles/{title}', [LibraryCatalogueController::class, 'destroyTitle'])->middleware('can:library.catalogue.manage')->name('library.titles.destroy');
    Route::post('/library/titles/{title}/copies', [LibraryCatalogueController::class, 'storeCopy'])->middleware('can:library.catalogue.manage')->name('library.copies.store');
    Route::delete('/library/copies/{copy}', [LibraryCatalogueController::class, 'destroyCopy'])->middleware('can:library.catalogue.manage')->name('library.copies.destroy');
    Route::get('/library/copies/{copy}/label', [LibraryCatalogueController::class, 'label'])->middleware('can:library.catalogue.manage')->name('library.copies.label');
    Route::get('/library/circulation', [LibraryCirculationController::class, 'index'])->middleware('can:library.loans.manage')->name('library.circulation.index');
    Route::post('/library/circulation/issue', [LibraryCirculationController::class, 'issue'])->middleware('can:library.loans.manage')->name('library.circulation.issue');
    Route::post('/library/loans/{loan}/renew', [LibraryCirculationController::class, 'renewLoan'])->middleware('can:library.loans.manage')->name('library.loans.renew');
    Route::post('/library/loans/{loan}/return', [LibraryCirculationController::class, 'returnLoan'])->middleware('can:library.loans.manage')->name('library.loans.return');
    Route::post('/library/copies/{copy}/status', [LibraryCatalogueController::class, 'updateCopyStatus'])->middleware('can:library.catalogue.manage')->name('library.copies.status');
    Route::get('/library/labels', [LibraryCatalogueController::class, 'labelsPdf'])->middleware('can:library.catalogue.manage')->name('library.labels.pdf');

    Route::get('/lms/categories', [CategoryController::class, 'index'])->middleware('can:lms.manage')->name('lms.categories.index');
    Route::post('/lms/categories', [CategoryController::class, 'store'])->middleware('can:lms.manage')->name('lms.categories.store');
    Route::delete('/lms/categories/{category}', [CategoryController::class, 'destroy'])->middleware('can:lms.manage')->name('lms.categories.destroy');

    Route::get('/lms/courses/{course}/discussions', [DiscussionController::class, 'index'])->middleware('can:lms.view')->name('lms.discussions.index');
    Route::post('/lms/courses/{course}/discussions', [DiscussionController::class, 'store'])->middleware('can:lms.view')->name('lms.discussions.store');
    Route::post('/lms/discussions/{discussion}/replies', [DiscussionController::class, 'reply'])->middleware('can:lms.view')->name('lms.discussions.reply');
    Route::post('/lms/discussions/{discussion}/moderate', [DiscussionController::class, 'moderate'])->middleware('can:discussions.moderate')->name('lms.discussions.moderate');

    Route::get('/lms/course-certificates/{courseCertificate}', [CourseCertificateController::class, 'show'])->middleware('can:lms.view')->name('lms.course-certificates.show');

    /*
    | Finance
    */
    Route::middleware('can:finance.view')->group(function () {
        Route::get('/finance/invoices', [InvoiceController::class, 'index'])->name('finance.invoices.index');
        Route::get('/finance/invoices/create', [InvoiceController::class, 'create'])->name('finance.invoices.create');
        Route::get('/finance/invoices/{invoice}', [InvoiceController::class, 'show'])->name('finance.invoices.show');
        Route::get('/finance/payments', [PaymentController::class, 'index'])->name('finance.payments.index');
        Route::get('/finance/payments/{payment}/receipt', [PaymentController::class, 'receipt'])->name('finance.payments.receipt');
        Route::get('/finance/reports', [FeeController::class, 'reports'])->middleware(['can:finance.reports', 'throttle:reports'])->name('finance.reports');
    });
    Route::post('/finance/invoices', [InvoiceController::class, 'store'])->middleware('can:finance.manage')->name('finance.invoices.store');
    Route::post('/finance/invoices/generate', [InvoiceController::class, 'generate'])->middleware('can:finance.manage')->name('finance.invoices.generate');
    Route::post('/finance/invoices/bulk', [InvoiceController::class, 'bulkUpdate'])->middleware('can:finance.manage')->name('finance.invoices.bulk');
    Route::post('/finance/invoices/{invoice}/payments', [PaymentController::class, 'store'])->middleware('can:finance.manage')->name('finance.payments.store');
    Route::post('/finance/payments/{payment}/verify', [PaymentController::class, 'verify'])->middleware('can:finance.verify')->name('finance.payments.verify');
    Route::post('/finance/payments/{payment}/reject', [PaymentController::class, 'reject'])->middleware('can:finance.verify')->name('finance.payments.reject');
    Route::post('/finance/payments/{payment}/release-reference', [PaymentController::class, 'releaseReference'])->middleware('can:finance.verify')->name('finance.payments.release-reference');

    Route::get('/finance/fees', [FeeController::class, 'index'])->middleware('can:finance.manage')->name('finance.fees.index');
    Route::post('/finance/fee-types', [FeeController::class, 'storeType'])->middleware('can:finance.manage')->name('finance.fee-types.store');
    Route::post('/finance/fee-structures', [FeeController::class, 'storeStructure'])->middleware('can:finance.manage')->name('finance.fee-structures.store');
    Route::put('/finance/fee-types/{feeType}', [FeeController::class, 'updateType'])->middleware('can:finance.manage')->name('finance.fee-types.update');
    Route::delete('/finance/fee-types/{feeType}', [FeeController::class, 'destroyType'])->middleware('can:finance.manage')->name('finance.fee-types.destroy');
    Route::put('/finance/fee-structures/{feeStructure}', [FeeController::class, 'updateStructure'])->middleware('can:finance.manage')->name('finance.fee-structures.update');
    Route::delete('/finance/fee-structures/{feeStructure}', [FeeController::class, 'destroyStructure'])->middleware('can:finance.manage')->name('finance.fee-structures.destroy');

    Route::get('/finance/fee-exemptions', [FeeController::class, 'exemptions'])->middleware('can:finance.manage')->name('finance.exemptions.index');
    Route::post('/finance/fee-exemptions', [FeeController::class, 'storeExemption'])->middleware('can:finance.manage')->name('finance.exemptions.store');
    Route::post('/finance/fee-exemptions/{feeExemption}/toggle', [FeeController::class, 'toggleExemption'])->middleware('can:finance.manage')->name('finance.exemptions.toggle');
    Route::delete('/finance/fee-exemptions/{feeExemption}', [FeeController::class, 'destroyExemption'])->middleware('can:finance.manage')->name('finance.exemptions.destroy');

    Route::get('/finance/refunds', [RefundController::class, 'index'])->middleware('can:finance.view')->name('finance.refunds.index');
    Route::post('/finance/payments/{payment}/refunds', [RefundController::class, 'store'])->middleware('can:finance.manage')->name('finance.refunds.store');
    Route::post('/finance/refunds/{refund}/approve', [RefundController::class, 'approve'])->middleware('can:finance.refund')->name('finance.refunds.approve');
    Route::post('/finance/refunds/{refund}/reject', [RefundController::class, 'reject'])->middleware('can:finance.refund')->name('finance.refunds.reject');

    Route::get('/finance/settings', [FinanceSettingsController::class, 'index'])->middleware('can:finance.configure')->name('finance.settings.index');
    Route::post('/finance/settings', [FinanceSettingsController::class, 'update'])->middleware('can:finance.configure')->name('finance.settings.update');

    Route::get('/finance/scholarships', [ScholarshipController::class, 'index'])->middleware('can:finance.view')->name('finance.scholarships.index');
    Route::post('/finance/scholarships', [ScholarshipController::class, 'store'])->middleware('can:finance.manage')->name('finance.scholarships.store');
    Route::post('/finance/scholarships/{scholarship}/toggle', [ScholarshipController::class, 'toggle'])->middleware('can:finance.manage')->name('finance.scholarships.toggle');
    Route::delete('/finance/scholarships/{scholarship}', [ScholarshipController::class, 'destroy'])->middleware('can:finance.manage')->name('finance.scholarships.destroy');

    Route::get('/finance/adjustments', [AdjustmentController::class, 'index'])->middleware('can:finance.view')->name('finance.adjustments.index');
    Route::post('/finance/adjustments', [AdjustmentController::class, 'store'])->middleware('can:finance.adjust')->name('finance.adjustments.store');

    /*
    | Reports, announcements, users, settings, audit
    */
    Route::get('/reports', [ReportController::class, 'index'])->middleware(['can:reports.view', 'throttle:reports'])->name('reports.index');
    Route::get('/reports/export/{type}', [ReportController::class, 'export'])->middleware(['can:reports.export', 'throttle:exports'])->name('reports.export');

    Route::get('/reports/custom', [ReportDefinitionController::class, 'index'])->middleware(['can:reports.view', 'throttle:reports'])->name('reports.custom.index');
    Route::post('/reports/custom', [ReportDefinitionController::class, 'store'])->middleware('can:reports.custom')->name('reports.custom.store');
    Route::get('/reports/custom/{definition}/preview', [ReportDefinitionController::class, 'preview'])->middleware(['can:reports.view', 'throttle:reports'])->name('reports.custom.preview');
    Route::get('/reports/custom/{definition}/export', [ReportDefinitionController::class, 'export'])->middleware(['can:reports.export', 'throttle:exports'])->name('reports.custom.export');
    Route::post('/reports/custom/{definition}/snapshot', [ReportDefinitionController::class, 'snapshot'])->middleware('can:reports.custom')->name('reports.custom.snapshot');
    Route::get('/reports/custom/{definition}/snapshot', [ReportDefinitionController::class, 'downloadSnapshot'])->middleware(['can:reports.export', 'throttle:exports'])->name('reports.custom.snapshot.download');
    Route::put('/reports/custom/{definition}', [ReportDefinitionController::class, 'update'])->middleware('can:reports.custom')->name('reports.custom.update');
    Route::delete('/reports/custom/{definition}', [ReportDefinitionController::class, 'destroy'])->middleware('can:reports.custom')->name('reports.custom.destroy');

    Route::get('/announcements', [AnnouncementController::class, 'index'])->middleware('can:announcements.manage')->name('announcements.index');
    Route::post('/announcements', [AnnouncementController::class, 'store'])->middleware('can:announcements.manage')->name('announcements.store');
    Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])->middleware('can:announcements.manage')->name('announcements.update');
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->middleware('can:announcements.manage')->name('announcements.destroy');

    Route::get('/users', [UserManagementController::class, 'index'])->middleware('can:users.view')->name('users.index');
    Route::post('/users', [UserManagementController::class, 'store'])->middleware('can:users.manage')->name('users.store');
    Route::put('/users/{user}', [UserManagementController::class, 'update'])->middleware('can:users.manage')->name('users.update');
    Route::post('/users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->middleware('can:users.manage')->name('users.reset-password');
    Route::post('/users/{user}/reset-two-factor', [UserManagementController::class, 'resetTwoFactor'])->middleware('can:users.manage')->name('users.reset-two-factor');
    Route::post('/users/{user}/status', [UserManagementController::class, 'toggleStatus'])->middleware('can:users.manage')->name('users.status');
    Route::post('/roles', [UserManagementController::class, 'storeRole'])->middleware('can:roles.manage')->name('roles.store');
    Route::post('/roles/{role}/permissions', [UserManagementController::class, 'updateRolePermissions'])->middleware('can:roles.manage')->name('roles.permissions');
    Route::delete('/roles/{role}', [UserManagementController::class, 'destroyRole'])->middleware('can:roles.manage')->name('roles.destroy');

    Route::get('/settings', [SettingsController::class, 'index'])->middleware('can:settings.view')->name('settings.index');
    Route::post('/settings/school', [SettingsController::class, 'updateSchool'])->middleware('can:settings.manage')->name('settings.school.update');
    Route::post('/settings/sms-template', [SettingsController::class, 'updateSmsTemplate'])->middleware('can:sms.configure')->name('settings.sms.update');
    Route::post('/settings/sms-test', [SettingsController::class, 'sendTestSms'])->middleware('can:sms.configure')->name('settings.sms.test');
    Route::post('/settings/email-template', [SettingsController::class, 'updateEmailTemplate'])->middleware('can:settings.manage')->name('settings.email.update');
    Route::post('/settings/email-test', [SettingsController::class, 'sendTestEmail'])->middleware('can:settings.manage')->name('settings.email.test');
    Route::post('/settings/integration', [SettingsController::class, 'updateIntegration'])->middleware('can:integrations.manage')->name('settings.integration.update');

    Route::get('/audit', [AuditLogController::class, 'index'])->middleware('can:audit.view')->name('audit.index');
    Route::get('/audit/export', [AuditLogController::class, 'export'])
        ->middleware(['can:audit.export', 'throttle:exports'])
        ->name('audit.export');

    /*
    | Messaging
    */
    Route::get('/messages', [MessageController::class, 'index'])->middleware('can:messages.use')->name('messages.index');
    Route::get('/messages/create', [MessageController::class, 'create'])->middleware('can:messages.use')->name('messages.create');
    Route::post('/messages', [MessageController::class, 'store'])->middleware('can:messages.use')->name('messages.store');
    Route::get('/messages/oversight', [MessageController::class, 'oversight'])->middleware('can:messages.oversight')->name('messages.oversight');
    Route::get('/messages/{thread}', [MessageController::class, 'show'])->middleware('can:messages.use')->name('messages.show');
    Route::post('/messages/{thread}/reply', [MessageController::class, 'reply'])->middleware('can:messages.use')->name('messages.reply');

    /*
    | Portals
    */
    Route::prefix('portal/student')->name('portal.student.')->middleware('can:lms.view')->group(function () {
        Route::get('/courses', [StudentPortalController::class, 'courses'])->name('courses');
        Route::get('/results', [StudentPortalController::class, 'results'])->name('results');
        Route::get('/attendance', [StudentPortalController::class, 'attendance'])->name('attendance');
        Route::get('/invoices/{invoice}', [StudentPortalController::class, 'invoice'])->name('invoices.show');
        Route::post('/invoices/{invoice}/payments', [StudentPortalController::class, 'payInvoice'])->name('invoices.pay');
        Route::post('/invoices/{invoice}/payments/initiate', [StudentPortalController::class, 'initiatePayment'])->name('invoices.initiate');
    });

    Route::prefix('portal/parent')->name('portal.parent.')->group(function () {
        Route::get('/', [ParentPortalController::class, 'index'])->name('index');
        Route::get('/children/{student}', [ParentPortalController::class, 'show'])->name('show');
        Route::get('/children/{student}/results', [ParentPortalController::class, 'results'])->name('results');
        Route::get('/children/{student}/results/report-card', [ParentPortalController::class, 'reportCard'])->name('report-card');
        Route::post('/children/{student}/pdf-exports', [ParentPortalController::class, 'queueReportCard'])->name('pdf-exports.store');
        Route::get('/children/{student}/timetable', [ParentPortalController::class, 'timetable'])->name('timetable');
        Route::get('/children/{student}/timetable/pdf', [ParentPortalController::class, 'timetablePdf'])->name('timetable.pdf');
        Route::get('/children/{student}/assignments', [ParentPortalController::class, 'assignments'])->name('assignments');
        Route::get('/children/{student}/learning', [ParentPortalController::class, 'learning'])->name('learning');
        Route::get('/children/{student}/resources', [ParentPortalController::class, 'resources'])->name('resources');
        Route::get('/children/{student}/payments', [ParentPortalController::class, 'payments'])->name('payments');
        Route::get('/children/{student}/announcements', [ParentPortalController::class, 'announcements'])->name('announcements');
        Route::get('/children/{student}/teachers', [ParentPortalController::class, 'teachers'])->name('teachers');
        Route::get('/children/{student}/notifications', [ParentPortalController::class, 'notifications'])->name('notifications');
        Route::get('/children/{student}/attendance', [ParentPortalController::class, 'attendance'])->name('attendance');
        Route::get('/children/{student}/invoices/{invoice}', [ParentPortalController::class, 'invoice'])->name('invoices.show');
        Route::post('/children/{student}/invoices/{invoice}/payments', [ParentPortalController::class, 'payInvoice'])->name('invoices.pay');
        Route::post('/children/{student}/invoices/{invoice}/payments/initiate', [ParentPortalController::class, 'initiatePayment'])->name('invoices.initiate');
    });
});
