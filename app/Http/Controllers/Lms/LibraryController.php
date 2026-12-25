<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\GradeLevel;
use App\Models\LmsMaterial;
use App\Models\Student;
use App\Models\Subject;
use App\Services\LmsAccessService;
use App\Services\UploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LibraryController extends Controller
{
    public function index(Request $request): View
    {
        $this->schoolId();

        $query = LmsMaterial::query()
            ->with(['course', 'subject', 'gradeLevel', 'uploader'])
            ->where('status', 'active');

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($category = $request->string('category')->toString()) {
            $query->where('category', $category);
        }

        if ($gradeId = $request->integer('grade_level_id')) {
            $query->where(function ($q) use ($gradeId) {
                $q->where('grade_level_id', $gradeId)->orWhereNull('grade_level_id');
            });
        }

        return view('lms.library.index', [
            'materials' => $query->latest()->paginate(20)->withQueryString(),
            'courses' => Course::query()->where('status', 'published')->orderBy('title')->get(),
            'subjects' => Subject::query()->orderBy('name')->get(),
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'categories' => LmsMaterial::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'canManage' => $request->user()->hasPermission('lms.library.manage'),
        ]);
    }

    public function store(Request $request, UploadService $uploads): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'category' => ['nullable', 'string', 'max:80'],
            'course_id' => ['nullable', Rule::exists('courses', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
            'grade_level_id' => ['nullable', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'file' => $uploads->rules('library_material', true),
        ]);

        $file = $request->file('file');
        $stored = $uploads->store($file, 'library_material', 'library');

        $material = LmsMaterial::query()->create([
            'school_id' => $schoolId,
            'course_id' => $data['course_id'] ?? null,
            'subject_id' => $data['subject_id'] ?? null,
            'grade_level_id' => $data['grade_level_id'] ?? null,
            'uploaded_by' => $request->user()->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? 'book',
            'file_path' => $stored['path'],
            'original_name' => $stored['original_name'],
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
            'download_count' => 0,
            'status' => 'active',
        ]);

        $this->audit('lms.material_uploaded', $material, "Library material {$material->title} uploaded");

        return back()->with('success', 'Material added to the e-library.');
    }

    public function download(Request $request, LmsMaterial $material, LmsAccessService $access): StreamedResponse
    {
        $this->ensureTenant($material);

        abort_unless($material->status === 'active', 404);
        abort_unless($material->file_path && Storage::disk('local')->exists($material->file_path), 404, 'The stored file is missing.');

        $student = Student::query()->where('user_id', $request->user()->id)->first();

        if ($student && $material->course_id) {
            $course = $material->course;

            if ($course && $access->materialRequiresPaidCourseAccess($student, $course)) {
                $decision = $access->accessDecision($student, $course);
                abort_unless($decision['allowed'], 403, $decision['reason']);
            }
        }

        $material->increment('download_count');

        return Storage::disk('local')->download($material->file_path, $material->original_name ?? basename($material->file_path));
    }
}
