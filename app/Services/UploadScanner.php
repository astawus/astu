<?php

namespace App\Services;

use Symfony\Component\Process\Process;
use Throwable;

class UploadScanner
{
    /**
     * Scan an uploaded file for malware and executable payloads.
     *
     * Returns null when clean or a user-facing rejection message otherwise.
     */
    public function scan(string $path): ?string
    {
        $builtIn = $this->scanBuiltIn($path);

        if ($builtIn !== null) {
            return $builtIn;
        }

        return $this->scanWithExternalCommand($path);
    }

    protected function scanBuiltIn(string $path): ?string
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return 'The uploaded file could not be read.';
        }

        $eicar = strtolower('X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*');
        $tail = '';

        try {
            while (! feof($handle)) {
                $chunk = fread($handle, 65536);

                if ($chunk === false) {
                    return 'The uploaded file could not be read.';
                }

                $window = $tail.strtolower($chunk);

                if (str_contains($window, $eicar)) {
                    return 'The file failed malware scanning (test signature detected).';
                }

                if (str_contains($window, '<?php') || str_contains($window, '<?=')) {
                    return 'The file contains executable server script tags and was rejected.';
                }

                $tail = substr($window, -128);
            }
        } finally {
            fclose($handle);
        }

        return null;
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
