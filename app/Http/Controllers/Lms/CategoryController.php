<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\LmsCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        $this->schoolId();

        $categories = LmsCategory::query()
            ->withCount('courses')
            ->with('parent')
            ->orderBy('position')->orderBy('title')
            ->get();

        return view('lms.categories.index', [
            'categories' => $categories,
            'parents' => LmsCategory::query()->whereNull('parent_id')->orderBy('title')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40', Rule::unique('lms_categories', 'code')->where('school_id', $schoolId)],
            'description' => ['nullable', 'string', 'max:1000'],
            'parent_id' => ['nullable', Rule::exists('lms_categories', 'id')->where('school_id', $schoolId)],
            'icon' => ['nullable', 'string', 'max:40'],
        ]);

        $category = LmsCategory::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'position' => (int) LmsCategory::query()->where('school_id', $schoolId)->max('position') + 1,
            'status' => 'active',
        ]);

        $this->audit('lms.category_created', $category, "Course category {$category->title} created");

        return back()->with('success', 'Category created.');
    }

    public function destroy(LmsCategory $category): RedirectResponse
    {
        $this->ensureTenant($category);

        if (Course::query()->where('category_id', $category->id)->exists()) {
            return back()->with('error', 'Move or remove the courses in this category before deleting it.');
        }

        if (LmsCategory::query()->where('parent_id', $category->id)->exists()) {
            return back()->with('error', 'Delete child categories first.');
        }

        $category->delete();

        return back()->with('success', 'Category deleted.');
    }
}
