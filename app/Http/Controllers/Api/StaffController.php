<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\StaffResource;
use App\Http\Resources\TeacherResource;
use App\Models\Staff;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StaffController extends Controller
{
    public function teachers(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $query = Teacher::query()->with('assignments');

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('employee_no', 'like', "%{$search}%");
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $perPage = min(max($request->integer('per_page', 25), 1), 100);

        return TeacherResource::collection(
            $query->orderBy('first_name')->orderBy('last_name')->paginate($perPage)->withQueryString()
        );
    }

    public function staff(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $query = Staff::query();

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('employee_no', 'like', "%{$search}%");
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($department = $request->string('department')->toString()) {
            $query->where('department', $department);
        }

        $perPage = min(max($request->integer('per_page', 25), 1), 100);

        return StaffResource::collection(
            $query->orderBy('first_name')->orderBy('last_name')->paginate($perPage)->withQueryString()
        );
    }
}
