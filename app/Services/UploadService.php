<?php

namespace App\Services;

use App\Rules\ValidUpload;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ZipArchive;

class UploadService
{
    public function __construct(protected UploadScanner $scanner) {}

    /**
     * Validation rules for an upload field using the named upload profile.
     *
     * @return array<int, mixed>
     */
    public function rules(string $profile, bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'file', new ValidUpload($profile)];
    }

    /**
     * Return null when the upload satisfies the profile, or a rejection message.
     */
    public function check(mixed $file, string $profile): ?string
    {
        $config = $this->profile($profile);

        if (! $file instanceof UploadedFile) {
            return 'The upload must be a valid file.';
        }

        if (! $file->isValid()) {
            return 'The file upload failed. Please choose the file again.';
        }

        $path = $file->getRealPath() ?: $file->getPathname();
        $size = $file->getSize();

        if ($size === false || $size < 1) {
            return 'The file is empty.';
        }

        if ($size > $this->maxBytes($config)) {
            return "The {$this->label($config)} may not be greater than {$config['max_kb']} KB.";
        }

        $originalName = $this->originalName($file);
        $nameError = $this->checkFilename($originalName);

        if ($nameError !== null) {
            return $nameError;
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (! in_array($extension, $config['extensions'], true)) {
            return 'The '.$this->label($config).' must be one of: '.implode(', ', $config['extensions']).'.';
        }

        $type = $this->type($extension);
        $contentError = $this->checkContent($path, $extension, $type);

        if ($contentError !== null) {
            return $contentError;
        }

        $scanError = ! empty($config['allow_active_content'])
            ? $this->scanner->scanPackage($path)
            : $this->scanner->scan($path);

        if ($scanError !== null) {
            $this->auditThreat($originalName, $extension, $scanError);

            return $scanError;
        }

        return null;
    }

    /**
     * Validate and store an uploaded file under a randomized name with a verified extension.
     *
     * @return array{path: string, original_name: string, mime_type: string, size_bytes: int, extension: string}
     */
    public function store(mixed $file, string $profile, string $directory): array
    {
        $error = $this->check($file, $profile);

        if ($error !== null) {
            throw new InvalidArgumentException($error);
        }

        /** @var UploadedFile $file */
        $config = $this->profile($profile);
        $originalName = $this->originalName($file);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $type = $this->type($extension);
        $disk = (string) $config['disk'];
        $filename = Str::uuid()->toString().'.'.$extension;
        $directory = trim($directory, '/');

        $path = $file->storeAs($directory, $filename, $disk);

        if ($path === false) {
            throw new InvalidArgumentException('The file could not be stored. Please try again.');
        }

        return [
            'path' => $path,
            'original_name' => $originalName,
            'mime_type' => $type['mime'],
            'size_bytes' => (int) $file->getSize(),
            'extension' => $extension,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function profile(string $profile): array
    {
        $config = config("uploads.profiles.{$profile}");

        if (! is_array($config)) {
            throw new InvalidArgumentException("Unknown upload profile [{$profile}].");
        }

        return $config;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function maxBytes(array $config): int
    {
        return (int) $config['max_kb'] * 1024;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function label(array $config): string
    {
        return (string) ($config['label'] ?? 'file');
    }

    /**
     * @return array{kind: string, mime: string, entry?: string}
     */
    protected function type(string $extension): array
    {
        $type = config("uploads.types.{$extension}");

        if (! is_array($type)) {
            throw new InvalidArgumentException("Unknown upload type [{$extension}].");
        }

        return $type;
    }

    protected function originalName(UploadedFile $file): string
    {
        $name = trim($file->getClientOriginalName());

        return $name === '' ? 'upload' : $name;
    }

    protected function checkFilename(string $name): ?string
    {
        if (str_contains($name, '/') || str_contains($name, '\\') || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return 'The file name contains invalid path or control characters.';
        }

        if (mb_strlen($name) > (int) config('uploads.limits.max_filename_length', 180)) {
            return 'The file name is too long.';
        }

        if (str_starts_with($name, '.')) {
            return 'Hidden file names are not allowed.';
        }

        $segments = array_map('strtolower', explode('.', $name));
        array_pop($segments);
        $blocked = (array) config('uploads.blocked_name_segments', []);

        foreach ($segments as $segment) {
            if ($segment !== '' && in_array($segment, $blocked, true)) {
                return 'The file name contains a blocked script or executable extension.';
            }
        }

        return null;
    }

    /**
     * @param  array{kind: string, mime: string, entry?: string}  $type
     */
    protected function checkContent(string $path, string $extension, array $type): ?string
    {
        return match ($type['kind']) {
            'image' => $this->checkImage($path, $type['mime']),
            'pdf' => $this->checkPdf($path),
            'legacy_office' => $this->checkLegacyOffice($path),
            'zip_office' => $this->checkZipOffice($path, (string) ($type['entry'] ?? '')),
            'zip' => $this->checkZip($path),
            'mp4' => $this->checkMp4($path),
            'text' => $this->checkText($path),
            default => 'The file type is not supported.',
        };
    }

    protected function checkImage(string $path, string $expectedMime): ?string
    {
        $info = @getimagesize($path);

        if ($info === false || ! isset($info['mime'])) {
            return 'The file is not a valid image.';
        }

        if ($info['mime'] !== $expectedMime) {
            return 'The image content does not match its file extension.';
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);

        if ($width < 1 || $height < 1) {
            return 'The image dimensions are invalid.';
        }

        if ($width * $height > (int) config('uploads.limits.max_image_pixels', 40000000)) {
            return 'The image dimensions are too large.';
        }

        return null;
    }

    protected function checkPdf(string $path): ?string
    {
        return str_starts_with($this->head($path, 5), '%PDF-')
            ? null
            : 'The file is not a valid PDF document.';
    }

    protected function checkLegacyOffice(string $path): ?string
    {
        $signature = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

        return $this->head($path, strlen($signature)) === $signature
            ? null
            : 'The file is not a valid Office document.';
    }

    protected function checkZipOffice(string $path, string $requiredEntry): ?string
    {
        if ($this->checkZip($path) !== null) {
            return 'The file is not a valid Office document.';
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return 'The file is not a valid Office document.';
        }

        $valid = $requiredEntry !== '' && $zip->locateName($requiredEntry) !== false;
        $zip->close();

        return $valid ? null : 'The Office document does not contain the expected structure.';
    }

    protected function checkZip(string $path): ?string
    {
        $head = $this->head($path, 4);

        if (! in_array($head, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true)) {
            return 'The file is not a valid ZIP archive.';
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return 'The file is not a valid ZIP archive.';
        }

        $zip->close();

        return null;
    }

    protected function checkMp4(string $path): ?string
    {
        $head = $this->head($path, 12);

        return strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp'
            ? null
            : 'The file is not a valid MP4 video.';
    }

    protected function checkText(string $path): ?string
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            return 'The uploaded file could not be read.';
        }

        if (str_contains($contents, "\x00")) {
            return 'The text file contains binary content.';
        }

        if (! mb_check_encoding($contents, 'UTF-8')) {
            return 'The text file must be valid UTF-8.';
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

    protected function auditThreat(string $originalName, string $extension, string $reason): void
    {
        Audit::log(
            'security.upload_blocked',
            null,
            'Blocked an upload that failed malware/content scanning',
            new: [
                'original_name' => $originalName,
                'extension' => $extension,
                'reason' => $reason,
                'user_id' => auth()->id(),
            ],
        );
    }
}
