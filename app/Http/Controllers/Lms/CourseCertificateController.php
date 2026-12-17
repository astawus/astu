<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Models\CourseCertificate;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CourseCertificateController extends Controller
{
    public function show(Request $request, CourseCertificate $courseCertificate): View
    {
        $this->ensureTenant($courseCertificate);

        $user = $request->user();
        $student = Student::query()->where('user_id', $user->id)->first();
        $owns = $student !== null && (int) $student->id === (int) $courseCertificate->student_id;

        $course = $courseCertificate->course;
        $instructorUserId = $course?->instructor?->user_id;

        $allowed = $owns
            || $user->hasPermission('lms.manage')
            || $user->hasPermission('certificates.issue')
            || ($instructorUserId !== null && (int) $instructorUserId === (int) $user->id);

        abort_unless($allowed, 403);

        $courseCertificate->load(['student.activeEnrollment.gradeLevel', 'course', 'school']);

        return view('lms.certificates.show', ['certificate' => $courseCertificate]);
    }
}
