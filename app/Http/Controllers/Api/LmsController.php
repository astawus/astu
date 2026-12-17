<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CourseResource;
use App\Models\Course;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LmsController extends Controller
{
    public function courses(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $user = $request->user();
        $student = Student::query()->where('user_id', $user->id)->first();
        $teacher = Teacher::query()->where('user_id', $user->id)->first();
        $canAdminister = $user->hasPermission('lms.manage') || $user->hasPermission('lms.courses.publish');

        $query = Course::query()
            ->with(['category', 'subject', 'gradeLevel', 'instructor'])
            ->withCount(['lessons', 'enrollments']);

        if ($student && ! $canAdminister) {
            $query->where('status', 'published');
        } elseif ($teacher && ! $canAdminister) {
            $query->where(function ($inner) use ($teacher) {
                $inner->where('status', 'published')->orWhere('instructor_id', $teacher->id);
            });
        } elseif (! $canAdminister) {
            $query->where('status', 'published');
        }

        if ($categoryId = $request->integer('category_id')) {
            $query->where('category_id', $categoryId);
        }

        if ($type = $request->string('type')->toString()) {
            $query->where('course_type', $type);
        }

        if ($status = $request->string('status')->toString()) {
            if ($canAdminister) {
                $query->where('status', $status);
            } elseif ($status !== 'published') {
                $query->whereRaw('1 = 0');
            }
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('title', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return CourseResource::collection(
            $query->latest()->paginate($perPage)->withQueryString()
        );
    }

    public function course(Request $request, Course $course): CourseResource
    {
        $this->ensureTenant($course);

        $user = $request->user();
        $teacher = Teacher::query()->where('user_id', $user->id)->first();

        $canManage = $user->hasPermission('lms.manage')
            || $user->hasPermission('lms.courses.publish')
            || (int) $course->created_by === (int) $user->id
            || ($teacher && (int) $course->instructor_id === (int) $teacher->id);

        abort_if($course->status !== 'published' && ! $canManage, 404, 'This course is not available.');

        $course->load([
            'category', 'subject', 'gradeLevel', 'instructor', 'modules',
            'lessons' => fn ($query) => $canManage ? $query : $query->where('is_published', true),
        ])->loadCount(['lessons', 'enrollments']);

        return new CourseResource($course);
    }
}
