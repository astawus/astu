<?php

namespace App\Services;

use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

class UploadScanner
{
    /** @var array<int, string> */
    protected const ZIP_MAGICS = ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"];

    /**
     * Scan an uploaded file for malware and executable payloads.
     *
     * Returns null when clean or a user-facing rejection message otherwise.
     */
    public function scan(string $path): ?string
    {
        return $this->scanFile($path, false);
    }

    /**
     * Scan a sandboxed learning package (SCORM/H5P).
     *
     * Client-side web assets such as HTML, JavaScript and SVG are expected
     * inside these packages. They are only ever served from an opaque-origin
     * sandboxed iframe, while server-side executables, traversal paths, nested
     * archives and malware signatures remain blocked.
     */
    public function scanPackage(string $path): ?string
    {
        return $this->scanFile($path, true);
    }

    protected function scanFile(string $path, bool $allowActiveContent): ?string
    {
        $builtIn = $this->scanBuiltIn($path);

        if ($builtIn !== null) {
            return $builtIn;
        }

        $archive = $this->scanArchiveEntries($path, $allowActiveContent);

        if ($archive !== null) {
            return $archive;
        }

        return $this->scanWithExternalCommand($path);
    }

    protected function scanBuiltIn(string $path): ?string
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return 'The uploaded file could not be read.';
        }

        try {
            $threat = $this->scanStream($handle);
        } finally {
            fclose($handle);
        }

        return match ($threat) {
            'read_error' => 'The uploaded file could not be read.',
            'eicar' => 'The file failed malware scanning (test signature detected).',
            'script' => 'The file contains executable server script tags and was rejected.',
            default => null,
        };
    }

    /**
     * @param  resource  $handle
     * @return 'read_error'|'eicar'|'script'|null
     */
    protected function scanStream($handle): ?string
    {
        $tail = '';

        while (! feof($handle)) {
            $chunk = fread($handle, 65536);

            if ($chunk === false) {
                return 'read_error';
            }

            $window = $tail.strtolower($chunk);
            $threat = $this->detectThreat($window);

            if ($threat !== null) {
                return $threat;
            }

            $tail = substr($window, -128);
        }

        return null;
    }

    /**
     * @return 'eicar'|'script'|null
     */
    protected function detectThreat(string $window): ?string
    {
        $eicar = strtolower('X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*');

        if (str_contains($window, $eicar)) {
            return 'eicar';
        }

        if (str_contains($window, '<?php') || str_contains($window, '<?=')) {
            return 'script';
        }

        return null;
    }

    protected function scanArchiveEntries(string $path, bool $allowActiveContent = false): ?string
    {
        if (! in_array($this->head($path, 4), self::ZIP_MAGICS, true)) {
            return null;
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return 'The archive could not be inspected.';
        }

        $maxEntries = max(1, (int) config('uploads.limits.max_archive_entries', 1000));
        $maxTotalBytes = max(1, (int) config('uploads.limits.max_archive_uncompressed_kb', 102400)) * 1024;

        try {
            if ($zip->numFiles > $maxEntries) {
                return 'The archive contains too many entries.';
            }

            $totalBytes = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);

                if (! is_array($stat) || ! isset($stat['name'])) {
                    return 'The archive contains an entry that could not be inspected.';
                }

                $name = (string) $stat['name'];
                $pathError = $this->checkArchiveEntryPath($name);

                if ($pathError !== null) {
                    return $pathError;
                }

                if (str_ends_with($name, '/')) {
                    continue;
                }

                $extensionError = $this->checkArchiveEntryExtension($name, $allowActiveContent);

                if ($extensionError !== null) {
                    return $extensionError;
                }

                if ((int) ($stat['encryption_method'] ?? 0) !== 0) {
                    return 'Encrypted archive entries are not allowed.';
                }

                $declaredSize = (int) ($stat['size'] ?? 0);

                if ($declaredSize < 0 || $totalBytes + $declaredSize > $maxTotalBytes) {
                    return 'The archive expands beyond the allowed size.';
                }

                $stream = @$zip->getStreamIndex($index);

                if ($stream === false) {
                    return 'The archive contains an entry that could not be inspected.';
                }

                $entryHead = '';
                $entryBytes = 0;
                $tail = '';

                try {
                    while (! feof($stream)) {
                        $chunk = fread($stream, 65536);

                        if ($chunk === false) {
                            return 'The archive contains an entry that could not be inspected.';
                        }

                        $entryBytes += strlen($chunk);

                        if ($totalBytes + $entryBytes > $maxTotalBytes) {
                            return 'The archive expands beyond the allowed size.';
                        }

                        if (strlen($entryHead) < 4) {
                            $entryHead .= substr($chunk, 0, 4 - strlen($entryHead));
                        }

                        if (strlen($entryHead) >= 4 && in_array(substr($entryHead, 0, 4), self::ZIP_MAGICS, true)) {
                            return 'Nested archives are not allowed.';
                        }

                        $window = $tail.strtolower($chunk);
                        $threat = $this->detectThreat($window);

                        if ($threat !== null) {
                            return $threat === 'eicar'
                                ? 'An entry inside the archive failed malware scanning (test signature detected).'
                                : 'An entry inside the archive contains executable server script tags and was rejected.';
                        }

                        $tail = substr($window, -128);
                    }
                } finally {
                    fclose($stream);
                }

                $totalBytes += $entryBytes;
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    protected function checkArchiveEntryPath(string $name): ?string
    {
        if ($name === '' || preg_match('/[\x00-\x1F\x7F]/', $name) === 1 || str_contains($name, '\\')) {
            return 'The archive contains an entry with an unsafe path.';
        }

        if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1) {
            return 'The archive contains an entry with an unsafe path.';
        }

        $segments = explode('/', rtrim($name, '/'));

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return 'The archive contains an entry with an unsafe path.';
            }
        }

        return null;
    }

    protected function checkArchiveEntryExtension(string $name, bool $allowActiveContent = false): ?string
    {
        $basename = basename($name);
        $parts = array_map('strtolower', explode('.', $basename));
        $extension = (string) array_pop($parts);
        $blocked = (array) config('uploads.blocked_name_segments', []);
        $packageSafe = $allowActiveContent
            ? ['js', 'mjs', 'html', 'htm', 'svg']
            : [];

        if ($extension !== '' && in_array($extension, $blocked, true) && ! in_array($extension, $packageSafe, true)) {
            return 'The archive contains an entry with a blocked script or executable extension.';
        }

        foreach ($parts as $part) {
            if ($part !== '' && in_array($part, $blocked, true) && ! ($allowActiveContent && in_array($part, $packageSafe, true))) {
                return 'The archive contains an entry with a blocked script or executable extension.';
            }
        }

        return null;
    }

    protected function head(string $path, int $length): string
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return '';
        }

        try {
            return (string) fread($handle, $length);
        } finally {
            fclose($handle);
        }
    }

    protected function scanWithExternalCommand(string $path): ?string
    {
        $command = trim((string) config('uploads.scanner.command', ''));

        if ($command === '') {
            return null;
        }

        $escapedPath = escapeshellarg($path);
        $fullCommand = str_contains($command, '{file}')
            ? str_replace('{file}', $escapedPath, $command)
            : $command.' '.$escapedPath;

        try {
            $process = Process::fromShellCommandline(
                $fullCommand,
                null,
                null,
                null,
                max(1, (int) config('uploads.scanner.timeout', 30)),
            );
            $process->run();

            if ($process->isSuccessful()) {
                return null;
            }

            return 'The file failed malware scanning or the scanner is unavailable.';
        } catch (Throwable $e) {
            report($e);

            return 'The file could not be scanned because the malware scanner is unavailable.';
        }
    }
}
