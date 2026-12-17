<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();
        $isPlatform = $request->user()->isPlatformAdmin();

        $query = AuditLog::query()->with(['user', 'school']);

        if (! $isPlatform) {
            $query->where('school_id', $schoolId);
        }

        if ($action = $request->string('action')->toString()) {
            $query->where('action', 'like', "{$action}%");
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($from = $request->date('from')) {
            $query->where('created_at', '>=', $from->startOfDay());
        }

        if ($to = $request->date('to')) {
            $query->where('created_at', '<=', $to->endOfDay());
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('model_type', 'like', "%{$search}%");
            });
        }

        return view('audit.index', [
            'logs' => $query->latest('id')->paginate(30)->withQueryString(),
            'users' => User::query()
                ->when(! $isPlatform, fn ($q) => $q->where('school_id', $schoolId))
                ->orderBy('name')->get(),
            'actionGroups' => AuditLog::query()
                ->when(! $isPlatform, fn ($q) => $q->where('school_id', $schoolId))
                ->whereNotNull('action')
                ->distinct()
                ->orderBy('action')
                ->limit(200)
                ->pluck('action'),
            'isPlatform' => $isPlatform,
        ]);
    }
}
