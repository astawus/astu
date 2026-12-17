<?php

namespace App\Services\Backup;

use RuntimeException;
use ZipArchive;

class BackupFileService
{
    public const MAGIC = 'IEMSENC1';

    public function encryptionKey(): string
    {
        $configured = trim((string) config('backup.files.key', ''));

        if ($configured === '') {
            $configured = trim((string) config('app.key', ''));
        }

        if ($configured === '') {
            throw new RuntimeException('No backup encryption key is configured. Set BACKUP_ENCRYPTION_KEY in .env or configure BACKUP_FILES_ENCRYPT=false.');
        }

        if (str_starts_with($configured, 'base64:')) {
            $decoded = base64_decode(substr($configured, 7), true);

            if ($decoded !== false && strlen($decoded) === 32) {
                return hash('sha256', $decoded, true);
            }
        }

        return hash('sha256', $configured, true);
    }

    public function encryptFile(string $source, string $destination): void
    {
        $plain = file_get_contents($source);

        if ($plain === false) {
            throw new RuntimeException("Unable to read archive for encryption: {$source}");
        }

        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $this->encryptionKey(), OPENSSL_RAW_DATA, $iv);

        if ($cipher === false) {
            throw new RuntimeException('Unable to encrypt the backup archive.');
        }

        if (file_put_contents($destination, self::MAGIC.$iv.$cipher) === false) {
            throw new RuntimeException("Unable to write encrypted backup archive: {$destination}");
        }
    }

    public function decryptToTemp(string $encryptedPath): string
    {
        $raw = file_get_contents($encryptedPath);

        if ($raw === false) {
            throw new RuntimeException("Unable to read encrypted archive: {$encryptedPath}");
        }

        if (! $this->hasMagic($raw)) {
            throw new RuntimeException('The archive is not a recognized encrypted IEMS backup.');
        }

        $body = substr($raw, strlen(self::MAGIC));
        $iv = substr($body, 0, 16);
        $cipher = substr($body, 16);

        if (strlen($iv) !== 16 || $cipher === '') {
            throw new RuntimeException('The encrypted archive is truncated or malformed.');
        }

        $plain = openssl_decrypt($cipher, 'aes-256-cbc', $this->encryptionKey(), OPENSSL_RAW_DATA, $iv);

        if ($plain === false) {
            throw new RuntimeException('Unable to decrypt the backup archive. Check the encryption key.');
        }

        $temp = tempnam(sys_get_temp_dir(), 'iems-decrypt-');

        if ($temp === false || file_put_contents($temp, $plain) === false) {
            throw new RuntimeException('Unable to create a temporary decrypted archive.');
        }

        return $temp;
    }

    public function isEncrypted(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $magic = (string) fread($handle, strlen(self::MAGIC));
        fclose($handle);

        return $this->hasMagic($magic);
    }

    protected function hasMagic(string $prefix): bool
    {
        return substr($prefix, 0, strlen(self::MAGIC)) === self::MAGIC;
    }

    public function sha256(string $path): string
    {
        $hash = hash_file('sha256', $path);

        if ($hash === false) {
            throw new RuntimeException("Unable to hash backup file: {$path}");
        }

        return $hash;
    }

    public function writeChecksum(string $archive): string
    {
        $hash = $this->sha256($archive);

        if (file_put_contents($archive.'.sha256', $hash.'  '.basename($archive).PHP_EOL) === false) {
            throw new RuntimeException("Unable to write checksum sidecar for {$archive}");
        }

        return $hash;
    }

    public function expectedChecksum(string $archive): ?string
    {
        $sidecar = $archive.'.sha256';

        if (! is_file($sidecar)) {
            return null;
        }

        $contents = trim((string) file_get_contents($sidecar));
        $token = strtok($contents, " \t\r\n");

        if ($token === false || preg_match('/^[a-f0-9]{64}$/i', $token) !== 1) {
            return null;
        }

        return strtolower($token);
    }

    /**
     * Open an encrypted or plain zip archive, invoke the callback, then clean up.
     *
     * @template T
     *
     * @param  callable(ZipArchive): T  $callback
     * @return T
     */
    public function withZip(string $archive, callable $callback): mixed
    {
        $temp = null;

        try {
            if (! is_file($archive)) {
                throw new RuntimeException("Backup archive not found: {$archive}");
            }

            $zipPath = $archive;

            if ($this->isEncrypted($archive)) {
                $temp = $this->decryptToTemp($archive);
                $zipPath = $temp;
            }

            $zip = new ZipArchive;
            $opened = $zip->open($zipPath);

            if ($opened !== true) {
                throw new RuntimeException('The archive could not be opened as a ZIP file.');
            }

            try {
                return $callback($zip);
            } finally {
                $zip->close();
            }
        } finally {
            if ($temp !== null && is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}
