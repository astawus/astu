@extends('layouts.app')

@section('title', 'Backups')
@section('header', 'Backups')
@section('subtitle', 'Platform-wide database dumps and encrypted files archives. Only platform administrators with backups.manage can view or download these files.')

@section('actions')
    <a href="{{ route('platform.reports.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up me-1" aria-hidden="true"></i>Platform reports</a>
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-hdd" aria-hidden="true"></i></div><div><div class="stat-value">{{ $items->count() }}</div><div class="stat-label">Stored backup files</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-database" aria-hidden="true"></i></div><div><div class="stat-value">{{ $items->where('category', 'Database')->count() }}</div><div class="stat-label">Database backups</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-archive" aria-hidden="true"></i></div><div><div class="stat-value">{{ $items->where('category', 'Files')->count() }}</div><div class="stat-label">Files archives</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i></div><div><div class="stat-value">{{ $offsiteDisk !== '' ? 'On' : 'Off' }}</div><div class="stat-label">Off-site copy</div></div></div></div>
</div>

<div class="alert alert-light border small">
    <div class="d-flex flex-wrap gap-3">
        <span><i class="bi bi-clock me-1" aria-hidden="true"></i>Schedule: <code>db:backup</code> daily 01:30, <code>backup:files</code> daily 01:45 (<code>php artisan schedule:work</code> or cron).</span>
        <span><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Database encryption: <strong>{{ $databaseEncrypt ? 'On' : 'Off' }}</strong></span>
        <span><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Files encryption: <strong>{{ $filesEncrypt ? 'On' : 'Off' }}</strong> · key {{ $filesKeyConfigured ? 'configured' : 'missing' }}</span>
        <span><i class="bi bi-collection me-1" aria-hidden="true"></i>Retention: {{ $databaseKeep }} database, {{ $filesKeep }} files</span>
    </div>
    <div class="mt-2">Backups contain personal and financial data. Download only to secure storage. Create: <code>php artisan db:backup</code> and <code>php artisan backup:files</code>; verify: <code>php artisan backup:verify FILE --checksum</code>; decrypt: <code>php artisan backup:decrypt FILE --output=FILE</code>; restore drill: <code>php artisan backup:restore-files ARCHIVE --target=DIR</code>.</div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-table me-1" aria-hidden="true"></i> Backup files</span>
        <span class="badge-soft blue">{{ $items->count() }} file(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">File</th>
                    <th scope="col">Category</th>
                    <th scope="col" class="text-end">Size</th>
                    <th scope="col">Modified</th>
                    <th scope="col">SHA-256 checksum</th>
                    <th scope="col" class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td>
                            <div class="fw-semibold text-break">{{ $item['name'] }}</div>
                            @if ($item['encrypted'])
                                <span class="badge-soft green">Encrypted</span>
                            @endif
                        </td>
                        <td><span class="badge-soft blue">{{ $item['category'] }}</span></td>
                        <td class="text-end">{{ number_format($item['size'] / 1024, 1) }} KB</td>
                        <td>{{ \Illuminate\Support\Carbon::createFromTimestamp($item['modified'])->format('d M Y H:i') }}</td>
                        <td>
                            @if ($item['checksum'])
                                <code class="small text-break">{{ \Illuminate\Support\Str::limit($item['checksum'], 16, '…') }}</code>
                                <div class="small text-muted">sidecar present</div>
                            @else
                                <span class="small text-muted">No sidecar</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <a href="{{ route('platform.backups.download', $item['name']) }}" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-download me-1" aria-hidden="true"></i>Download
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No backup files have been created yet. Run <code>php artisan db:backup</code> or <code>php artisan backup:files</code>.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
