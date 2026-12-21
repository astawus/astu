<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LibraryLoanResource;
use App\Http\Resources\LibraryTitleResource;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\LibraryTitle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LibraryController extends Controller
{
    public function titles(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $query = LibraryTitle::query()
            ->withCount([
                'copies',
                'copies as available_copies_count' => fn ($copies) => $copies->where('status', LibraryCopy::STATUS_AVAILABLE),
            ]);

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($titles) use ($search) {
                $titles->where('title', 'like', "%{$search}%")
                    ->orWhere('author', 'like', "%{$search}%")
                    ->orWhere('isbn', 'like', "%{$search}%")
                    ->orWhere('publisher', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($category = trim((string) $request->string('category'))) {
            $query->where('category', $category);
        }

        if ($request->boolean('available_only')) {
            $query->whereHas('copies', fn ($copies) => $copies->where('status', LibraryCopy::STATUS_AVAILABLE));
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return LibraryTitleResource::collection(
            $query->orderBy('title')->orderBy('id')->paginate($perPage)->withQueryString()
        );
    }

    public function title(LibraryTitle $title): LibraryTitleResource
    {
        $this->schoolId();
        $this->ensureTenant($title);

        $title->load(['copies' => fn ($copies) => $copies->orderBy('barcode')->orderBy('id')])
            ->loadCount([
                'copies',
                'copies as available_copies_count' => fn ($copies) => $copies->where('status', LibraryCopy::STATUS_AVAILABLE),
            ]);

        return new LibraryTitleResource($title);
    }

    public function loans(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $query = LibraryLoan::query()->with(['copy.title', 'student']);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($studentId = $request->integer('student_id')) {
            $query->where('student_id', $studentId);
        }

        if ($request->boolean('overdue')) {
            $query->where('status', LibraryLoan::STATUS_BORROWED)
                ->whereDate('due_date', '<', today()->toDateString());
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($loans) use ($search) {
                $loans->whereHas('copy', fn ($copy) => $copy
                    ->where('barcode', 'like', "%{$search}%")
                    ->orWhereHas('title', fn ($title) => $title
                        ->where('title', 'like', "%{$search}%")
                        ->orWhere('author', 'like', "%{$search}%")))
                    ->orWhereHas('student', fn ($student) => $student
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('middle_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%"));
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return LibraryLoanResource::collection(
            $query->orderByDesc('borrowed_at')->orderByDesc('id')->paginate($perPage)->withQueryString()
        );
    }

    public function loan(LibraryLoan $loan): LibraryLoanResource
    {
        $this->schoolId();
        $this->ensureTenant($loan);

        $loan->load(['copy.title', 'student', 'issuer', 'returner', 'lostReporter', 'fineInvoice']);

        return new LibraryLoanResource($loan);
    }
}
