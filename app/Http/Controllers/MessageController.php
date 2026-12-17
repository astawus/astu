<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\MessageThread;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();
        $user = $request->user();

        $query = MessageThread::query()
            ->with(['latestMessage.sender', 'participants'])
            ->whereHas('participants', fn ($q) => $q->where('users.id', $user->id));

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('subject', 'like', "%{$search}%")
                    ->orWhereHas('messages', fn ($message) => $message->where('body', 'like', "%{$search}%"));
            });
        }

        $threads = $query->orderByDesc('last_message_at')->paginate(20)->withQueryString();

        $unreadByThread = Message::query()
            ->whereIn('message_thread_id', $threads->pluck('id'))
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->selectRaw('message_thread_id, COUNT(*) as total')
            ->groupBy('message_thread_id')
            ->pluck('total', 'message_thread_id');

        return view('messages.index', [
            'threads' => $threads,
            'unreadByThread' => $unreadByThread,
            'unreadTotal' => Message::query()
                ->whereHas('thread.participants', fn ($q) => $q->where('users.id', $user->id))
                ->where('sender_id', '!=', $user->id)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    public function create(Request $request): View
    {
        $schoolId = $this->schoolId();
        $user = $request->user();

        return view('messages.create', [
            'recipients' => User::query()
                ->where('status', 'active')
                ->where('id', '!=', $user->id)
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->with('roles')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $user = $request->user();

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'recipients' => ['required', 'array', 'min:1'],
            'recipients.*' => ['integer', 'exists:users,id'],
        ]);

        $recipients = User::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->whereIn('id', $data['recipients'])
            ->pluck('id')
            ->reject(fn ($id) => (int) $id === (int) $user->id)
            ->values();

        if ($recipients->isEmpty()) {
            return back()->withInput()->withErrors(['recipients' => 'Select at least one valid recipient in this school.']);
        }

        $thread = DB::transaction(function () use ($data, $recipients, $user, $schoolId) {
            $thread = MessageThread::query()->create([
                'school_id' => $schoolId,
                'subject' => $data['subject'],
                'created_by' => $user->id,
                'last_message_at' => now(),
            ]);

            $thread->participants()->sync($recipients->push($user->id)->unique()->mapWithKeys(
                fn ($id) => [$id => []]
            )->all());

            Message::query()->create([
                'message_thread_id' => $thread->id,
                'sender_id' => $user->id,
                'body' => $data['body'],
            ]);

            return $thread;
        });

        $this->audit('message.thread_created', $thread, "Message thread {$thread->subject} created");

        return redirect()->route('messages.show', $thread)->with('success', 'Message sent.');
    }

    public function oversight(Request $request): View
    {
        $search = trim((string) $request->string('q'));

        $query = MessageThread::query()
            ->with(['latestMessage.sender', 'participants', 'creator'])
            ->withCount('messages');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('subject', 'like', "%{$search}%")
                    ->orWhereHas('messages', fn ($message) => $message->where('body', 'like', "%{$search}%"))
                    ->orWhereHas('creator', fn ($creator) => $creator->where('name', 'like', "%{$search}%"));
            });
        }

        return view('messages.oversight', [
            'threads' => $query->orderByDesc('last_message_at')->paginate(20)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function show(Request $request, MessageThread $thread): View
    {
        $this->ensureTenant($thread);
        $this->authorizeThread($request, $thread);

        $thread->load(['messages.sender', 'participants.roles', 'creator']);

        Message::query()
            ->where('message_thread_id', $thread->id)
            ->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return view('messages.show', [
            'thread' => $thread,
            'canModerate' => $request->user()->hasPermission('messages.oversight'),
        ]);
    }

    public function reply(Request $request, MessageThread $thread): RedirectResponse
    {
        $this->ensureTenant($thread);
        $this->authorizeThread($request, $thread);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        Message::query()->create([
            'message_thread_id' => $thread->id,
            'sender_id' => $request->user()->id,
            'body' => $data['body'],
        ]);

        $thread->update(['last_message_at' => now()]);

        return back()->with('success', 'Reply sent.');
    }

    protected function authorizeThread(Request $request, MessageThread $thread): void
    {
        $user = $request->user();

        $isParticipant = DB::table('message_participants')
            ->where('message_thread_id', $thread->id)
            ->where('user_id', $user->id)
            ->exists();

        abort_unless($isParticipant || $user->hasPermission('messages.oversight'), 403, 'You are not a participant in this conversation.');
    }
}
