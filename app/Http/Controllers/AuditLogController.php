<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();
        $isPlatform = $request->user()->isPlatformAdmin();

        return view('audit.index', [
            'logs' => $this->filteredQuery($request)->with(['user', 'school'])->latest('id')->paginate(30)->withQueryString(),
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
            'retentionDays' => (int) config('audit.retention_days', 365),
            'exportMaxRows' => $this->exportMaxRows(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->schoolId();

        $maxRows = $this->exportMaxRows();
        $data = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', "max:{$maxRows}"],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);
        $limit = isset($data['limit']) ? (int) $data['limit'] : $maxRows;
        $afterId = isset($data['after_id']) ? (int) $data['after_id'] : null;

        $query = $this->filteredQuery($request)->with(['user:id,name,email', 'school:id,name']);
        $maxId = (clone $query)->max('id') ?? 0;
        $query->where('id', '<=', $maxId);

        if ($afterId !== null) {
            $query->where('id', '>', $afterId);
        }

        $lastReturnedId = (clone $query)->orderBy('id')->skip($limit - 1)->value('id');
        $truncated = $lastReturnedId !== null
            && (clone $query)->where('id', '>', $lastReturnedId)->exists();
        $nextAfterId = $truncated ? (int) $lastReturnedId : null;

        $this->audit('audit.exported', null, 'Audit log exported as CSV', [], [
            'action' => $request->string('action')->toString() ?: null,
            'user_id' => $request->filled('user_id') ? $request->integer('user_id') : null,
            'from' => $request->date('from')?->toDateString(),
            'to' => $request->date('to')?->toDateString(),
            'q' => trim((string) $request->string('q')) ?: null,
            'platform_scope' => $request->user()->isPlatformAdmin(),
            'limit' => $limit,
            'after_id' => $afterId,
            'truncated' => $truncated,
            'next_after_id' => $nextAfterId,
        ]);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-IEMS-Export-Limit' => (string) $limit,
            'X-IEMS-Export-Truncated' => $truncated ? 'true' : 'false',
        ];

        if ($nextAfterId !== null) {
            $headers['X-IEMS-Export-Next-After-Id'] = (string) $nextAfterId;
        }

        return response()->streamDownload(function () use ($query, $limit): void {
            $out = fopen('php://output', 'w');

            fputcsv($out, [
                'When', 'Actor', 'Actor email', 'Action', 'Description', 'Target type', 'Target ID',
                'School', 'IP address', 'Old values', 'New values',
            ]);

            foreach ($query->orderBy('id')->limit($limit)->cursor() as $log) {
                fputcsv($out, [
                    $log->created_at?->toDateTimeString(),
                    $this->csvCell($log->user?->name ?? 'System'),
                    $this->csvCell($log->user?->email),
                    $this->csvCell($log->action),
                    $this->csvCell($log->description),
                    $this->csvCell($log->model_type ? class_basename($log->model_type) : null),
                    $log->model_id,
                    $this->csvCell($log->school?->name ?? 'Platform'),
                    $this->csvCell($log->ip_address),
                    $this->csvCell($log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null),
                    $this->csvCell($log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null),
                ]);
            }

            fclose($out);
        }, 'audit-log-'.now()->format('Ymd-His').'.csv', $headers);
    }

    protected function exportMaxRows(): int
    {
        return max(1, (int) config('audit.export_max_rows', 10000));
    }

    /**
     * Apply the audit screen filters. Tenant users only see their school; platform
     * administrators see every school.
     */
    protected function filteredQuery(Request $request): Builder
    {
        $schoolId = $this->schoolId();
        $isPlatform = $request->user()->isPlatformAdmin();

        $query = AuditLog::query();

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

        return $query;
    }

    /**
     * Neutralise spreadsheet formula injection in exported text cells.
     */
    protected function csvCell(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
