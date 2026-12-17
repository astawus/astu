<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public const AUDIENCES = ['all', 'staff', 'teachers', 'students', 'parents', 'public'];

    public function index(Request $request): View
    {
        $this->schoolId();

        $query = Announcement::query()->with('author');

        if ($audience = $request->string('audience')->toString()) {
            $query->where('audience', $audience);
        }

        return view('announcements.index', [
            'announcements' => $query->latest('publish_at')->paginate(15)->withQueryString(),
            'audiences' => self::AUDIENCES,
            'stats' => [
                'total' => Announcement::query()->count(),
                'published' => Announcement::query()->where('is_published', true)->count(),
                'drafts' => Announcement::query()->where('is_published', false)->count(),
                'public' => Announcement::query()->where('audience', 'public')->where('is_published', true)->count(),
            ],
        ]);
    }

    public function store(Request $request, NotificationService $notifications): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $this->validated($request);

        $announcement = Announcement::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'is_published' => $request->boolean('is_published', true),
            'publish_at' => $data['publish_at'] ?? now(),
            'created_by' => $request->user()->id,
        ]);

        $this->audit('announcement.created', $announcement, "Announcement {$announcement->title} created");

        if ($announcement->is_published) {
            $notifications->notifyAnnouncement($announcement);
        }

        return back()->with('success', 'Announcement created.');
    }

    public function update(Request $request, Announcement $announcement, NotificationService $notifications): RedirectResponse
    {
        $this->ensureTenant($announcement);

        $wasPublished = $announcement->is_published;
        $data = $this->validated($request);

        $announcement->update([
            ...$data,
            'is_published' => $request->boolean('is_published'),
        ]);

        $this->audit('announcement.updated', $announcement, "Announcement {$announcement->title} updated");

        if (! $wasPublished && $announcement->is_published) {
            $notifications->notifyAnnouncement($announcement);
        }

        return back()->with('success', 'Announcement updated.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $this->ensureTenant($announcement);

        $title = $announcement->title;
        $announcement->delete();

        $this->audit('announcement.deleted', null, "Announcement {$title} deleted");

        return back()->with('success', 'Announcement deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', Rule::in(self::AUDIENCES)],
            'publish_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:publish_at'],
        ]);

        $data['publish_at'] = $data['publish_at'] ?? null;

        return $data;
    }
}
