<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function index(): View
    {
        $directories = [
            'Database' => (string) config('backup.path', storage_path('app/backups')),
            'Files' => (string) config('backup.files.path', storage_path('app/backups/files')),
        ];

        $items = [];

        foreach ($directories as $category => $directory) {
            if (! File::isDirectory($directory)) {
                continue;
            }

            foreach (File::files($directory) as $file) {
                $name = $file->getFilename();

                if (! str_starts_with($name, 'iems-') || str_ends_with($name, '.sha256')) {
                    continue;
                }

                $extension = strtolower($file->getExtension());

                if (! in_array($extension, ['sql', 'sqlite', 'zip', 'enc'], true)) {
                    continue;
                }

                $sidecar = $file->getPathname().'.sha256';
                $checksum = null;

                if (File::exists($sidecar)) {
                    $token = strtok(trim((string) File::get($sidecar)), " \t\r\n");
                    $checksum = $token !== false ? $token : null;
                }

                $items[] = [
                    'name' => $name,
                    'category' => $category,
                    'extension' => $extension,
                    'size' => $file->getSize(),
                    'modified' => $file->getMTime(),
                    'checksum' => $checksum,
                    'encrypted' => str_ends_with(strtolower($name), '.enc'),
                ];
            }
        }

        usort($items, fn (array $a, array $b) => $b['modified'] <=> $a['modified']);

        $keyConfigured = trim((string) config('backup.files.key', '')) !== ''
            || trim((string) config('app.key', '')) !== '';

        return view('platform.backups.index', [
            'items' => collect($items),
            'databaseKeep' => (int) config('backup.keep', 7),
            'filesKeep' => (int) config('backup.files.keep', 7),
            'databaseEncrypt' => (bool) config('backup.encrypt', true),
            'filesEncrypt' => (bool) config('backup.files.encrypt', true),
            'filesKeyConfigured' => $keyConfigured,
            'offsiteDisk' => trim((string) config('backup.offsite.disk', '')),
        ]);
    }

    public function download(Request $request, string $filename): BinaryFileResponse
    {
        $filename = basename($filename);
        $requested = (string) $request->route('filename');

        $allowed = $filename === $requested
            && str_starts_with($filename, 'iems-')
            && in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), ['sql', 'sqlite', 'zip', 'enc'], true)
            && ! str_contains($filename, '..');

        abort_unless($allowed, 404);

        $directories = [
            (string) config('backup.path', storage_path('app/backups')),
            (string) config('backup.files.path', storage_path('app/backups/files')),
        ];

        foreach ($directories as $directory) {
            $directoryReal = realpath($directory);
            $pathReal = realpath(rtrim($directory, '\\/').DIRECTORY_SEPARATOR.$filename);

            if ($directoryReal === false || $pathReal === false || ! is_file($pathReal)) {
                continue;
            }

            $normalizedDir = rtrim(str_replace('\\', '/', $directoryReal), '/');
            $normalizedPath = str_replace('\\', '/', $pathReal);

            if (! str_starts_with($normalizedPath, $normalizedDir.'/')) {
                continue;
            }

            Audit::log('system.backup_downloaded', null, "Backup {$filename} downloaded", new: ['file' => $filename]);

            return response()->download($pathReal, $filename);
        }

        abort(404);
    }
}
