<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SecurityHeaders;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LmsPackage;
use App\Models\LmsPackageAttempt;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\LmsAccessService;
use App\Services\LmsPackageService;
use App\Services\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class PackageController extends Controller
{
    public function store(Request $request, Lesson $lesson, LmsPackageService $packages, UploadService $uploads): RedirectResponse
    {
        $this->ensureTenant($lesson);
        $course = $lesson->course;
        abort_unless($course, 404);
        abort_unless($this->canManageCourse($request->user()->id, $course, $request->user()), 403);

        $typeData = $request->validate([
            'package_type' => ['required', Rule::in(LmsPackage::TYPES)],
        ]);
        $profile = $typeData['package_type'] === 'h5p' ? 'h5p_package' : 'scorm_package';

        $data = $request->validate([
            'package_type' => ['required', Rule::in(LmsPackage::TYPES)],
            'package_file' => $uploads->rules($profile, true),
        ]);

        $file = $request->file('package_file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['package_file' => 'Choose a SCORM or H5P package to upload.']);
        }

        $package = $packages->install($lesson, $file, $data['package_type'], $request->user()->id);

        $this->audit('lms.package_installed', $package, "{$package->typeLabel()} package installed on lesson {$lesson->title}", new: [
            'lesson_id' => $lesson->id,
            'package_type' => $package->package_type,
            'original_name' => $package->original_name,
            'entry_point' => $package->entry_point,
            'size_bytes' => $package->size_bytes,
        ]);

        return back()->with('success', "{$package->typeLabel()} package installed on {$lesson->title}.");
    }

    public function destroy(Request $request, LmsPackage $package, LmsPackageService $packages): RedirectResponse
    {
        $this->ensureTenant($package);
        $course = $package->course;
        abort_unless($course, 404);
        abort_unless($this->canManageCourse($request->user()->id, $course, $request->user()), 403);

        $label = $package->original_name;
        $packageId = $package->id;
        $lessonId = $package->lesson_id;
        $packages->delete($package);

        $this->audit('lms.package_deleted', $package, "Learning package {$label} removed", old: [
            'package_id' => $packageId,
            'lesson_id' => $lessonId,
            'original_name' => $label,
        ], new: []);

        return back()->with('success', "Learning package {$label} removed.");
    }

    public function launch(Request $request, LmsPackage $package, LmsPackageService $packages, LmsAccessService $access): View
    {
        $this->ensureTenant($package);
        $course = $package->course;
        abort_unless($course, 404);

        $user = $request->user();
        $student = $this->studentRecord($user->id, (int) $course->school_id);
        $canManage = $this->canManageCourse($user->id, $course, $user);
        $enrollment = ($student && ! $canManage)
            ? CourseEnrollment::query()->where('course_id', $course->id)->where('student_id', $student->id)->first()
            : null;
        $enrolled = $enrollment !== null;

        if (! $canManage) {
            abort_unless($student && $enrollment && $access->canAccessCourse($student, $course, $enrollment), 403, 'You do not have access to this learning package.');
        }

        abort_unless($canManage || $enrolled, 403, 'You do not have access to this learning package.');

        $attempt = null;
        $canRecord = $student !== null && $enrolled;

        if ($canRecord) {
            $attempt = LmsPackageAttempt::withoutGlobalScopes()->firstOrNew([
                'lms_package_id' => $package->id,
                'student_id' => $student->id,
            ]);

            if (! $attempt->exists) {
                $attempt->fill([
                    'school_id' => $package->school_id,
                    'attempt_count' => 1,
                    'started_at' => now(),
                    'completion_status' => 'not_attempted',
                ]);
                $attempt->save();
                $this->audit('lms.package_launched', $package, "Student {$student->fullName()} started {$package->original_name}", new: [
                    'student_id' => $student->id,
                    'attempt_count' => $attempt->attempt_count,
                ]);
            } else {
                $attempt->attempt_count = (int) $attempt->attempt_count + 1;
                $attempt->started_at ??= now();
                $attempt->save();
                $this->audit('lms.package_launched', $package, "Student {$student->fullName()} re-opened {$package->original_name}", new: [
                    'student_id' => $student->id,
                    'attempt_count' => $attempt->attempt_count,
                ]);
            }
        }

        $token = $packages->issueAccessToken($package, $user->id);
        $entry = $package->package_type === 'h5p' ? 'h5p-player.html' : $package->entry_point;
        $runtimeUrl = $packages->runtimeUrl($package, $token, $entry);

        return view('lms.packages.launch', [
            'package' => $package,
            'lesson' => $package->lesson,
            'course' => $course,
            'attempt' => $attempt,
            'canRecord' => $canRecord,
            'runtimeUrl' => $runtimeUrl,
            'progressUrl' => $canRecord ? route('lms.packages.progress', $package) : null,
        ]);
    }

    public function progress(Request $request, LmsPackage $package, LmsAccessService $access): JsonResponse
    {
        $this->ensureTenant($package);

        $student = $this->studentRecord($request->user()->id, (int) $package->school_id);
        abort_unless($student, 403, 'Only student accounts can record package progress.');

        $course = $package->course;
        abort_unless($course, 404);

        $enrollment = CourseEnrollment::query()
            ->where('course_id', $package->course_id)
            ->where('student_id', $student->id)
            ->first();
        abort_unless($enrollment, 403, 'You are not enrolled in this course.');
        abort_unless($access->canAccessCourse($student, $course, $enrollment), 403, 'You no longer have access to this learning package.');

        $data = $request->validate([
            'source' => ['required', Rule::in(LmsPackage::TYPES)],
            'completion_status' => ['nullable', Rule::in(['not_attempted', 'incomplete', 'completed'])],
            'success_status' => ['nullable', Rule::in(['passed', 'failed', 'unknown'])],
            'score_raw' => ['nullable', 'numeric', 'min:-999999.99', 'max:999999.99'],
            'score_min' => ['nullable', 'numeric', 'min:-999999.99', 'max:999999.99'],
            'score_max' => ['nullable', 'numeric', 'min:-999999.99', 'max:999999.99'],
            'lesson_location' => ['nullable', 'string', 'max:255'],
            'suspend_data' => ['nullable', 'string', 'max:65535'],
            'session_time' => ['nullable', 'string', 'max:60'],
        ]);

        if ($data['source'] !== $package->package_type) {
            throw ValidationException::withMessages(['source' => 'The progress payload does not match this package type.']);
        }

        $attempt = LmsPackageAttempt::withoutGlobalScopes()->firstOrNew([
            'lms_package_id' => $package->id,
            'student_id' => $student->id,
        ]);

        if (! $attempt->exists) {
            $attempt->fill([
                'school_id' => $package->school_id,
                'attempt_count' => 1,
                'started_at' => now(),
                'completion_status' => 'not_attempted',
            ]);
        }

        foreach (['completion_status', 'success_status', 'score_raw', 'score_min', 'score_max', 'lesson_location', 'suspend_data', 'session_time'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $attempt->{$field} = $data[$field];
            }
        }

        if (in_array($attempt->success_status, ['passed', 'failed'], true) && $attempt->completion_status !== 'completed') {
            $attempt->completion_status = 'completed';
        }

        $attempt->started_at ??= now();
        $attempt->last_committed_at = now();

        if ($attempt->completion_status === 'completed' && $attempt->completed_at === null) {
            $attempt->completed_at = now();
        }

        $attempt->save();

        if ($attempt->isCompleted() && $package->lesson_id) {
            LessonProgress::query()->updateOrCreate(
                ['lesson_id' => $package->lesson_id, 'student_id' => $student->id],
                [
                    'school_id' => $package->school_id,
                    'is_completed' => true,
                    'completed_at' => now(),
                ],
            );
        }

        $this->audit('lms.package_progress', $package, "Progress recorded for {$student->fullName()} on {$package->original_name}", new: [
            'student_id' => $student->id,
            'completion_status' => $attempt->completion_status,
            'success_status' => $attempt->success_status,
            'score_raw' => $attempt->score_raw !== null ? (float) $attempt->score_raw : null,
        ]);

        return response()->json([
            'ok' => true,
            'completion_status' => $attempt->completion_status,
            'success_status' => $attempt->success_status,
            'score_raw' => $attempt->score_raw !== null ? (float) $attempt->score_raw : null,
            'score_min' => $attempt->score_min !== null ? (float) $attempt->score_min : null,
            'score_max' => $attempt->score_max !== null ? (float) $attempt->score_max : null,
            'completed' => $attempt->isCompleted(),
            'completed_at' => $attempt->completed_at?->toIso8601String(),
        ]);
    }

    public function runtime(Request $request, LmsPackageService $packages, LmsAccessService $access, int $package, string $token, ?string $path = null): Response
    {
        $record = LmsPackage::withoutGlobalScopes()->findOrFail($package);
        $tokenAccess = $packages->verifyAccessToken($record, $token);
        abort_if($tokenAccess === null, 403, 'The package access token is invalid or expired.');

        $user = User::query()->withoutGlobalScopes()->find($tokenAccess['user_id']);
        abort_if(
            $user === null
                || ! $user->isActive()
                || (int) ($user->school_id ?? 0) !== (int) $record->school_id && ! $user->isPlatformAdmin(),
            403,
            'The package access token is no longer valid.',
        );

        $course = Course::query()->withoutGlobalScopes()
            ->where('school_id', $record->school_id)
            ->find($record->course_id);
        abort_unless($course, 404);

        $student = $this->studentRecord($tokenAccess['user_id'], (int) $record->school_id);
        $canManage = $this->canManageCourse($tokenAccess['user_id'], $course, $user);
        $enrollment = $student !== null
            ? CourseEnrollment::query()->withoutGlobalScopes()
                ->where('school_id', $record->school_id)
                ->where('course_id', $course->id)
                ->where('student_id', $student->id)
                ->first()
            : null;

        if (! $canManage) {
            abort_unless(
                $student !== null && $enrollment && $access->canAccessCourse($student, $course, $enrollment),
                403,
                'You no longer have access to this learning package.',
            );
        }

        abort_unless($canManage || $enrollment, 403, 'You no longer have access to this learning package.');

        $attempt = $student
            ? LmsPackageAttempt::withoutGlobalScopes()
                ->where('school_id', $record->school_id)
                ->where('lms_package_id', $record->id)
                ->where('student_id', $student->id)
                ->first()
            : null;

        if ($record->package_type === 'h5p') {
            if ($path === null || $path === '' || $path === 'h5p-player.html') {
                $integration = $packages->buildH5pIntegration($record, $token, $attempt?->suspend_data);
                $integrationJson = json_encode(
                    $integration,
                    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                );

                $request->attributes->set('security_headers.profile', 'package_runtime');

                return response()->view('lms.packages.h5p-runtime', [
                    'title' => (string) ($record->metadata['title'] ?? $record->original_name),
                    'integrationJson' => $integrationJson,
                    'scriptUrls' => $integration['contents']['cid-0']['scripts'],
                    'nonce' => SecurityHeaders::currentNonce(),
                ])->header('Cache-Control', 'private, no-store');
            }
        } else {
            if ($path === null || $path === '') {
                return redirect()->to($packages->runtimeUrl($record, $token, $record->entry_point));
            }
        }

        $resolved = $packages->resolveAssetPath($record, (string) $path);
        abort_if($resolved === null, 404);

        $mime = $packages->mimeType($resolved['relative']);
        $extension = strtolower(pathinfo($resolved['relative'], PATHINFO_EXTENSION));

        if ($record->package_type === 'scorm' && $resolved['relative'] === $record->entry_point && in_array($extension, ['html', 'htm'], true)) {
            $html = (string) Storage::disk('local')->get($record->extract_path.'/'.$resolved['relative']);
            $state = [
                'student_id' => $student?->student_number ?? '',
                'student_name' => $student?->fullName() ?? '',
                'lesson_location' => $attempt?->lesson_location ?? '',
                'suspend_data' => $attempt?->suspend_data ?? '',
                'score_raw' => $attempt?->score_raw !== null ? (float) $attempt->score_raw : '',
                'score_min' => $attempt?->score_min !== null ? (float) $attempt->score_min : '',
                'score_max' => $attempt?->score_max !== null ? (float) $attempt->score_max : '',
                'completion_status' => $attempt?->completion_status ?? 'not_attempted',
                'success_status' => $attempt?->success_status ?? 'unknown',
                'session_time' => $attempt?->session_time ?? '00:00:00',
            ];

            $request->attributes->set('security_headers.profile', 'package_runtime');

            return response($packages->injectScormShim($html, $state, SecurityHeaders::currentNonce()), 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'private, no-store',
            ]);
        }

        $request->attributes->set('security_headers.profile', 'package_runtime');

        /** @var BinaryFileResponse $response */
        $response = response()->file($resolved['absolute'], [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=300',
        ]);

        return $response;
    }

    protected function canManageCourse(int $userId, Course $course, mixed $user): bool
    {
        if ($user->hasPermission('lms.manage') || $user->hasPermission('lms.courses.publish')) {
            return true;
        }

        $teacher = Teacher::query()->withoutGlobalScopes()
            ->where('user_id', $userId)
            ->where('school_id', $course->school_id)
            ->first();

        return $teacher !== null
            && (int) $course->instructor_id === (int) $teacher->id
            && $user->hasPermission('lms.courses.create');
    }

    protected function studentRecord(int $userId, ?int $schoolId = null): ?Student
    {
        $query = Student::query()->withoutGlobalScope('school')->where('user_id', $userId);

        if ($schoolId !== null) {
            $query->where('school_id', $schoolId);
        }

        return $query->first();
    }
}
