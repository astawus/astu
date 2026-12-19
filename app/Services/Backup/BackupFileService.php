<?php

namespace App\Services\Backup;

use RuntimeException;
use ZipArchive;

class BackupFileService
{
    public const MAGIC = 'IEMSENC1';

    public const MAGIC_V2 = 'IEMSENC2';

    private const STREAM_CHUNK_BYTES = 1048576;

    private const NONCE_BYTES = 12;

    private const TAG_BYTES = 16;

    private const FRAME_HEADER_BYTES = 5;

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

        $baseNonce = random_bytes(self::NONCE_BYTES);
        $index = 0;

        try {
            // Stream AES-256-GCM in independently authenticated 1 MiB frames (IEMSENC2).
            $this->writeAll($output, self::MAGIC_V2.$baseNonce);
            $current = $this->readChunk($input, self::STREAM_CHUNK_BYTES);

            while (true) {
                $next = $this->readChunk($input, self::STREAM_CHUNK_BYTES);
                $final = $next === '';

                $this->writeAuthenticatedFrame($output, $key, $baseNonce, $index, $current, $final);

                if ($final) {
                    break;
                }

                $current = $next;
                $index++;

                if ($index > 0xFFFFFFFF) {
                    throw new RuntimeException('Backup exceeds the supported encryption stream size.');
                }
            }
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
            $magic = $this->readChunk($input, strlen(self::MAGIC));

            if (! $this->hasMagic($magic)) {
                throw new RuntimeException('The archive is not a recognized encrypted IEMS backup.');
            }

            if (strlen($magic) < strlen(self::MAGIC)) {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            $output = @fopen($destination, 'wb');

            if ($output === false) {
                throw new RuntimeException("Unable to write decrypted backup archive: {$destination}");
            }

            if ($magic === self::MAGIC_V2) {
                $baseNonce = $this->readChunk($input, self::NONCE_BYTES);

                if (strlen($baseNonce) < self::NONCE_BYTES) {
                    throw new RuntimeException('The encrypted archive is truncated or malformed.');
                }

                $this->decryptAuthenticatedFrames($input, $output, $key, $baseNonce);

                return;
            }

            $iv = $this->readChunk($input, 16);

            if (strlen($iv) < 16) {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            $this->decryptLegacyCbc($input, $output, $key, $iv);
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

    /**
     * @param  resource  $output
     */
    private function writeAuthenticatedFrame($output, string $key, string $baseNonce, int $index, string $plain, bool $final): void
    {
        $length = strlen($plain);

        if ($length > self::STREAM_CHUNK_BYTES) {
            throw new RuntimeException('Backup chunk exceeds the supported encryption frame size.');
        }

        $nonce = $this->chunkNonce($baseNonce, $index);
        $aad = $this->frameAad($baseNonce, $index, $final, $length);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, self::TAG_BYTES);

        if ($cipher === false || strlen($cipher) !== $length || strlen($tag) !== self::TAG_BYTES) {
            throw new RuntimeException('Unable to encrypt the backup archive.');
        }

        $this->writeAll($output, pack('N', $length).chr($final ? 1 : 0).$cipher.$tag);
    }

    /**
     * @param  resource  $input
     * @param  resource  $output
     */
    private function decryptAuthenticatedFrames($input, $output, string $key, string $baseNonce): void
    {
        $index = 0;

        while (true) {
            $frameHeader = $this->readChunk($input, self::FRAME_HEADER_BYTES);

            if ($frameHeader === '') {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            if (strlen($frameHeader) !== self::FRAME_HEADER_BYTES) {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            $length = unpack('N', substr($frameHeader, 0, 4))[1];
            $flag = substr($frameHeader, 4, 1);

            if ($flag !== "\0" && $flag !== "\1") {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            $final = $flag === "\1";

            if ($length > self::STREAM_CHUNK_BYTES || (! $final && $length === 0)) {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            $cipher = $this->readChunk($input, $length);

            if (strlen($cipher) !== $length) {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            $tag = $this->readChunk($input, self::TAG_BYTES);

            if (strlen($tag) !== self::TAG_BYTES) {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }

            $nonce = $this->chunkNonce($baseNonce, $index);
            $aad = $this->frameAad($baseNonce, $index, $final, $length);
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);

            if ($plain === false) {
                throw new RuntimeException('Unable to decrypt the backup archive. Check the encryption key or file integrity.');
            }

            if ($plain !== '') {
                $this->writeAll($output, $plain);
            }

            if ($final) {
                $trailing = fread($input, 1);

                if ($trailing === false) {
                    throw new RuntimeException('Unable to read encrypted archive.');
                }

                if ($trailing !== '') {
                    throw new RuntimeException('The encrypted archive is truncated or malformed (unexpected trailing data).');
                }

                break;
            }

            $index++;

            if ($index > 0xFFFFFFFF) {
                throw new RuntimeException('The encrypted archive is truncated or malformed.');
            }
        }
    }

    /**
     * Decrypt archives written by the legacy one-shot or chunked AES-256-CBC path (IEMSENC1).
     *
     * @param  resource  $input
     * @param  resource  $output
     */
    private function decryptLegacyCbc($input, $output, string $key, string $currentIv): void
    {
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
    }

    private function chunkNonce(string $baseNonce, int $index): string
    {
        return substr($baseNonce, 0, 8).(substr($baseNonce, 8, 4) ^ pack('N', $index));
    }

    private function frameAad(string $baseNonce, int $index, bool $final, int $length): string
    {
        return self::MAGIC_V2.$baseNonce.pack('N', $index).chr($final ? 1 : 0).pack('N', $length);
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
        $magic = substr($prefix, 0, strlen(self::MAGIC));

        return $magic === self::MAGIC || $magic === self::MAGIC_V2;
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
