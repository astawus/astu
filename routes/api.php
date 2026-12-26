<?php

use App\Http\Controllers\Api\AcademicController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ExamController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\LibraryController;
use App\Http\Controllers\Api\LmsController;
use App\Http\Controllers\Api\OpenApiController;
use App\Http\Controllers\Api\PortalController;
use App\Http\Controllers\Api\SchoolController;
use App\Http\Controllers\Api\SmsController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\SystemController;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('openapi.json', [OpenApiController::class, 'show'])
        ->middleware('throttle:api')
        ->name('openapi');

    Route::get('health', [SystemController::class, 'health'])
        ->middleware('throttle:api')
        ->name('health');

    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware(['throttle:api-auth', 'throttle:api'])
        ->name('auth.login');

    Route::middleware(['auth:sanctum', 'abilities:api', ResolveTenant::class, 'throttle:api'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
        Route::get('auth/tokens', [AuthController::class, 'tokens'])->name('auth.tokens.index');
        Route::delete('auth/tokens/{token}', [AuthController::class, 'revokeToken'])->whereNumber('token')->name('auth.tokens.destroy');

        Route::get('school', [SchoolController::class, 'show'])->name('school.show');

        Route::middleware('can:academic.view')->group(function () {
            Route::get('academic/years', [AcademicController::class, 'years'])->name('academic.years');
            Route::get('academic/grade-levels', [AcademicController::class, 'gradeLevels'])->name('academic.grade-levels');
            Route::get('academic/subjects', [AcademicController::class, 'subjects'])->name('academic.subjects');
        });

        Route::middleware('can:students.view')->group(function () {
            Route::get('students', [StudentController::class, 'index'])->name('students.index');
            Route::get('students/{student}', [StudentController::class, 'show'])->name('students.show');
        });

        Route::get('students/{student}/results', [StudentController::class, 'results'])
            ->middleware('can:results.view')
            ->name('students.results');

        Route::middleware('can:teachers.view')->group(function () {
            Route::get('teachers', [StaffController::class, 'teachers'])->name('teachers.index');
        });

        Route::middleware('can:staff.view')->group(function () {
            Route::get('staff', [StaffController::class, 'staff'])->name('staff.index');
        });

        Route::middleware('can:attendance.view')->group(function () {
            Route::get('attendance/sessions/{session}', [AttendanceController::class, 'session'])->name('attendance.sessions.show');
            Route::get('attendance/students/{student}', [AttendanceController::class, 'student'])->name('attendance.students.show');
        });

        Route::post('attendance/sync', [AttendanceController::class, 'sync'])
            ->middleware('can:attendance.mark')
            ->name('attendance.sync');

        Route::middleware('can:exams.view')->group(function () {
            Route::get('exams', [ExamController::class, 'index'])->name('exams.index');
            Route::get('exams/{exam}', [ExamController::class, 'show'])->name('exams.show');
        });

        Route::middleware('can:lms.view')->group(function () {
            Route::get('lms/courses', [LmsController::class, 'courses'])->name('lms.courses.index');
            Route::get('lms/courses/{course}', [LmsController::class, 'course'])->name('lms.courses.show');
            Route::get('library/titles', [LibraryController::class, 'titles'])->name('library.titles.index');
            Route::get('library/titles/{title}', [LibraryController::class, 'title'])->name('library.titles.show');
        });

        Route::middleware('can:library.loans.manage')->group(function () {
            Route::get('library/loans', [LibraryController::class, 'loans'])->name('library.loans.index');
            Route::get('library/loans/{loan}', [LibraryController::class, 'loan'])->name('library.loans.show');
        });

        Route::middleware('can:finance.view')->group(function () {
            Route::get('finance/invoices', [FinanceController::class, 'invoices'])->name('finance.invoices.index');
            Route::get('finance/invoices/{invoice}', [FinanceController::class, 'invoice'])->name('finance.invoices.show');
            Route::get('finance/payments', [FinanceController::class, 'payments'])->name('finance.payments.index');
        });

        Route::post('finance/invoices/{invoice}/payments', [FinanceController::class, 'submitPayment'])
            ->middleware('can:finance.manage')
            ->name('finance.payments.store');

        Route::middleware('can:finance.verify')->group(function () {
            Route::post('finance/payments/{payment}/verify', [FinanceController::class, 'verifyPayment'])->name('finance.payments.verify');
            Route::post('finance/payments/{payment}/reject', [FinanceController::class, 'rejectPayment'])->name('finance.payments.reject');
            Route::post('finance/payments/{payment}/release-reference', [FinanceController::class, 'releaseReference'])->name('finance.payments.release-reference');
        });

        Route::middleware('can:sms.view')->group(function () {
            Route::get('sms/outbox', [SmsController::class, 'outbox'])->name('sms.outbox.index');
            Route::get('sms/outbox/{outbox}', [SmsController::class, 'outboxShow'])->name('sms.outbox.show');
            Route::get('sms/logs', [SmsController::class, 'logs'])->name('sms.logs.index');
        });

        Route::get('analytics/overview', [AnalyticsController::class, 'overview'])
            ->middleware('can:analytics.view')
            ->name('analytics.overview');

        Route::prefix('portal/student')->name('portal.student.')->group(function () {
            Route::get('profile', [PortalController::class, 'studentProfile'])->name('profile');
            Route::get('results', [PortalController::class, 'studentResults'])->name('results');
            Route::get('attendance', [PortalController::class, 'studentAttendance'])->name('attendance');
            Route::get('courses', [PortalController::class, 'studentCourses'])->name('courses');
            Route::get('library-loans', [PortalController::class, 'studentLibraryLoans'])->name('library-loans');
            Route::get('invoices', [PortalController::class, 'studentInvoices'])->name('invoices.index');
            Route::get('invoices/{invoice}', [PortalController::class, 'studentInvoice'])->name('invoices.show');
            Route::post('invoices/{invoice}/payments', [PortalController::class, 'studentPay'])->name('invoices.pay');
            Route::post('invoices/{invoice}/payments/initiate', [PortalController::class, 'studentInitiatePayment'])->name('invoices.initiate');
        });

        Route::prefix('portal/parent')->name('portal.parent.')->group(function () {
            Route::get('children', [PortalController::class, 'parentChildren'])->name('children');
            Route::get('children/{student}/results', [PortalController::class, 'parentResults'])->name('results');
            Route::get('children/{student}/attendance', [PortalController::class, 'parentAttendance'])->name('attendance');
            Route::get('children/{student}/library-loans', [PortalController::class, 'parentLibraryLoans'])->name('library-loans');
            Route::get('children/{student}/invoices', [PortalController::class, 'parentInvoices'])->name('invoices.index');
            Route::post('children/{student}/invoices/{invoice}/payments', [PortalController::class, 'parentPay'])->name('invoices.pay');
            Route::post('children/{student}/invoices/{invoice}/payments/initiate', [PortalController::class, 'parentInitiatePayment'])->name('invoices.initiate');
        });
    });
});
