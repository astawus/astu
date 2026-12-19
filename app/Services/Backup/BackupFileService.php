<?php

namespace App\Services\Backup;

use RuntimeException;
use ZipArchive;

class BackupFileService
{
    public const MAGIC = 'IEMSENC1';

    private const STREAM_CHUNK_BYTES = 1048576;

    public function encryptionKey(): string
    {
        $configured = trim((string) config('backup.files.key', ''));

        if ($configured === '') {
            $configured = trim((string) config('app.key', ''));
        }

        if ($configured === '') {
            throw new RuntimeException('No backup encryption key is configured. Set BACKUP_ENCRYPTION_KEY in .env (or APP_KEY), or disable backup encryption.');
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
        if (! is_file($source)) {
            throw new RuntimeException("Backup source not found: {$source}");
        }

        $key = $this->encryptionKey();
        $input = @fopen($source, 'rb');

        if ($input === false) {
            throw new RuntimeException("Unable to read archive for encryption: {$source}");
        }

        $output = @fopen($destination, 'wb');

        if ($output === false) {
            fclose($input);
            throw new RuntimeException("Unable to write encrypted backup archive: {$destination}");
        }

        $iv = random_bytes(16);
        $currentIv = $iv;
        $carry = '';

        try {
            // Stream AES-256-CBC in 1 MiB chunks; the ciphertext matches the one-shot IEMSENC1 format.
            $this->writeAll($output, self::MAGIC.$iv);

            while (($chunk = $this->readChunk($input, self::STREAM_CHUNK_BYTES)) !== '') {
                if ($carry !== '') {
                    $encrypted = openssl_encrypt($carry, 'aes-256-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $currentIv);

                    if ($encrypted === false || strlen($encrypted) !== strlen($carry)) {
                        throw new RuntimeException('Unable to encrypt the backup archive.');
                    }

                    $this->writeAll($output, $encrypted);
                    $currentIv = substr($encrypted, -16);
                }

                $carry = $chunk;
            }

            $final = openssl_encrypt($carry, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $currentIv);

            if ($final === false) {
                throw new RuntimeException('Unable to encrypt the backup archive.');
            }

            $this->writeAll($output, $final);
        } catch (\Throwable $exception) {
            fclose($input);
            fclose($output);
            @unlink($destination);

            throw $exception;
        }

        fclose($input);
        fclose($output);
    }

    public function decryptToFile(string $encryptedPath, string $destination): void
    {
        $key = $this->encryptionKey();
        $input = @fopen($encryptedPath, 'rb');

        if ($input === false) {
            throw new RuntimeException("Unable to read encrypted archive: {$encryptedPath}");
        }

        $output = null;

        try {
            $header = $this->readChunk($input, strlen(self::MAGIC) + 16);

            if (! $this->hasMagic($header)) {
                throw new RuntimeException('The archive is not a recognized encrypted IEMS backup.');
            }

            if (strlen($header) < strlen(self::MAGIC) + 16) {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            $currentIv = substr($header, strlen(self::MAGIC), 16);
            $output = @fopen($destination, 'wb');

            if ($output === false) {
                throw new RuntimeException("Unable to write decrypted backup archive: {$destination}");
            }

            $carry = '';

            while (($chunk = $this->readChunk($input, self::STREAM_CHUNK_BYTES)) !== '') {
                if (strlen($chunk) % 16 !== 0) {
                    throw new RuntimeException('The encrypted archive is truncated or malformed.');
                }

                if ($carry !== '') {
                    $plain = openssl_decrypt($carry, 'aes-256-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $currentIv);

                    if ($plain === false) {
                        throw new RuntimeException('Unable to decrypt the backup archive. Check the encryption key.');
                    }

                    $this->writeAll($output, $plain);
                    $currentIv = substr($carry, -16);
                }

                $carry = $chunk;
            }

            if ($carry === '' || strlen($carry) % 16 !== 0) {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            $plain = openssl_decrypt($carry, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $currentIv);

            if ($plain === false) {
                throw new RuntimeException('Unable to decrypt the backup archive. Check the encryption key.');
            }

            $this->writeAll($output, $plain);
        } catch (\Throwable $exception) {
            if (is_resource($output)) {
                fclose($output);
                $output = null;
                @unlink($destination);
            }

            throw $exception;
        } finally {
            if (is_resource($output)) {
                fclose($output);
            }

            fclose($input);
        }
    }

    public function decryptToTemp(string $encryptedPath): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'iems-decrypt-');

        if ($temp === false) {
            throw new RuntimeException('Unable to create a temporary decrypted archive.');
        }

        try {
            $this->decryptToFile($encryptedPath, $temp);
        } catch (\Throwable $exception) {
            if (is_file($temp)) {
                @unlink($temp);
            }

            throw $exception;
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

    /**
     * @param  resource  $handle
     */
    protected function readChunk($handle, int $length): string
    {
        $buffer = '';

        while (strlen($buffer) < $length && ! feof($handle)) {
            $read = fread($handle, $length - strlen($buffer));

            if ($read === false) {
                throw new RuntimeException('Unable to read backup data.');
            }

            if ($read === '') {
                break;
            }

            $buffer .= $read;
        }

        return $buffer;
    }

    /**
     * @param  resource  $handle
     */
    protected function writeAll($handle, string $data): void
    {
        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            $result = fwrite($handle, substr($data, $written));

            if ($result === false || $result === 0) {
                throw new RuntimeException('Unable to write backup data.');
            }

            $written += $result;
        }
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
