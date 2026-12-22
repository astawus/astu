<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class GuardianImportService
{
    /**
     * Canonical importable guardian fields and their human labels.
     *
     * @var array<string, string>
     */
    public const FIELDS = [
        'student_number' => 'Student number',
        'full_name' => 'Guardian full name',
        'phone' => 'Guardian phone',
        'relationship' => 'Relationship (e.g. mother, father, guardian)',
        'alt_phone' => 'Alternate phone',
        'email' => 'Guardian email',
        'address' => 'Address',
        'language' => 'Language',
        'preferred_channel' => 'Preferred channel (sms / email / both)',
        'is_primary' => 'Primary contact (yes/no or 1/0)',
        'is_emergency' => 'Emergency contact (yes/no or 1/0)',
    ];

    /**
     * @var list<string>
     */
    public const REQUIRED_FIELDS = ['student_number', 'full_name', 'phone'];

    /**
     * Accepted header aliases after normalization.
     *
     * @var array<string, list<string>>
     */
    private const HEADER_ALIASES = [
        'student_number' => ['student_number', 'studentnumber', 'student_no', 'studentno', 'student_id', 'studentid', 'admission_number', 'admission_no', 'admissionnumber', 'student_code'],
        'full_name' => ['full_name', 'fullname', 'guardian_name', 'guardian', 'guardian_full_name', 'name'],
        'phone' => ['phone', 'phone_number', 'mobile', 'guardian_phone', 'guardian_mobile', 'guardian_phone_number'],
        'relationship' => ['relationship', 'relation', 'guardian_relationship'],
        'alt_phone' => ['alt_phone', 'alternate_phone', 'other_phone', 'guardian_alt_phone'],
        'email' => ['email', 'email_address', 'guardian_email'],
        'address' => ['address', 'guardian_address'],
        'language' => ['language', 'lang'],
        'preferred_channel' => ['preferred_channel', 'channel', 'contact_channel'],
        'is_primary' => ['is_primary', 'primary', 'primary_contact'],
        'is_emergency' => ['is_emergency', 'emergency', 'emergency_contact'],
    ];

    /**
     * @var list<string>
     */
    private const TRUTHY_VALUES = ['1', 'yes', 'y', 'true', 't'];

    /**
     * @var list<string>
     */
    private const FALSY_VALUES = ['', '0', 'no', 'n', 'false', 'f'];

    /**
     * @var list<string>
     */
    private const PREFERRED_CHANNELS = ['sms', 'email', 'both'];

    public function __construct(protected StudentAdmissionService $admissions) {}

    /**
     * Parse and normalize the header row of a CSV upload.
     *
     * @return list<string>
     */
    public function parseHeaders(string $contents): array
    {
        $contents = $this->stripBom($contents);

        if (trim($contents) === '') {
            throw new \InvalidArgumentException('The CSV file is empty or has no header row.');
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $header = fgetcsv($stream);
        fclose($stream);

        if (! is_array($header) || count(array_filter($header, fn ($value) => trim((string) $value) !== '')) === 0) {
            throw new \InvalidArgumentException('The CSV file is empty or has no header row.');
        }

        return array_values(array_map(
            fn ($value, $index) => trim((string) $value) !== '' ? trim((string) $value) : 'Column '.($index + 1),
            $header,
            array_keys($header)
        ));
    }

    /**
     * Suggest a column mapping by matching known header names and aliases.
     *
     * @param  list<string>  $headers
     * @return array<int, string|null>
     */
    public function suggestMapping(array $headers): array
    {
        $mapping = [];
        $used = [];

        foreach ($headers as $index => $header) {
            $field = $this->matchField($this->normalizeHeader($header));
            if ($field !== null && ! isset($used[$field])) {
                $mapping[$index] = $field;
                $used[$field] = true;
            } else {
                $mapping[$index] = null;
            }
        }

        return $mapping;
    }

    /**
     * @param  array<int|string, mixed>  $raw
     * @return array<int, string|null>
     */
    public function normalizeMapping(array $raw, int $columnCount): array
    {
        $mapping = [];

        for ($index = 0; $index < $columnCount; $index++) {
            $value = $raw[$index] ?? $raw[(string) $index] ?? null;
            $mapping[$index] = is_string($value) && array_key_exists($value, self::FIELDS) ? $value : null;
        }

        return $mapping;
    }

    /**
     * @param  array<int, string|null>  $mapping
     * @return list<string>
     */
    public function mappingErrors(array $mapping): array
    {
        $errors = [];
        $used = [];

        foreach ($mapping as $field) {
            if ($field === null) {
                continue;
            }

            if (isset($used[$field])) {
                $errors[] = 'The field "'.self::FIELDS[$field].'" is mapped to more than one column.';
            }
            $used[$field] = true;
        }

        foreach ($this->missingRequiredFields($mapping) as $field) {
            $errors[] = 'Map a CSV column to the required field: '.self::FIELDS[$field].'.';
        }

        return $errors;
    }

    /**
     * @param  array<int, string|null>  $mapping
     * @return list<string>
     */
    public function missingRequiredFields(array $mapping): array
    {
        $mapped = array_filter($mapping, fn ($field) => $field !== null);

        return array_values(array_diff(self::REQUIRED_FIELDS, $mapped));
    }

    /**
     * Store an uploaded CSV temporarily for a single user and school.
     *
     * @return array<string, mixed>
     */
    public function createUpload(string $contents, string $originalName, int $schoolId, int $userId): array
    {
        $contents = $this->stripBom($contents);
        $headers = $this->parseHeaders($contents);
        $this->pruneExpiredUploads($schoolId);

        $token = Str::random(48);
        $base = $this->basePath($schoolId, $token);
        $state = [
            'token' => $token,
            'school_id' => $schoolId,
            'user_id' => $userId,
            'original_name' => $originalName,
            'headers' => $headers,
            'mapping' => $this->suggestMapping($headers),
            'stage' => 'mapping',
            'preview' => null,
            'created_at' => now()->toIso8601String(),
        ];

        Storage::disk('local')->put("{$base}.csv", $contents);
        $this->saveState($token, $state);

        return $state;
    }

    /**
     * @return array<string, mixed>
     */
    public function loadState(string $token, int $schoolId, int $userId): array
    {
        if (! preg_match('/^[A-Za-z0-9]{20,80}$/', $token)) {
            abort(404);
        }

        $base = $this->basePath($schoolId, $token);
        $disk = Storage::disk('local');

        if (! $disk->exists("{$base}.csv") || ! $disk->exists("{$base}.json")) {
            abort(404);
        }

        $state = json_decode((string) $disk->get("{$base}.json"), true);

        if (! is_array($state)
            || (int) ($state['school_id'] ?? 0) !== $schoolId
            || (int) ($state['user_id'] ?? 0) !== $userId) {
            abort(404);
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function saveState(string $token, array $state): void
    {
        $base = $this->basePath((int) $state['school_id'], $token);
        Storage::disk('local')->put("{$base}.json", (string) json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function deleteState(string $token, int $schoolId): void
    {
        $base = $this->basePath($schoolId, $token);
        Storage::disk('local')->delete(["{$base}.csv", "{$base}.json"]);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function contentsForState(array $state): string
    {
        return (string) Storage::disk('local')->get($this->basePath((int) $state['school_id'], (string) $state['token']).'.csv');
    }

    /**
     * @return list<list<string>>
     */
    public function sampleRows(string $contents, int $columns, int $limit = 3): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $this->stripBom($contents));
        rewind($stream);
        fgetcsv($stream);
        $rows = [];

        while (count($rows) < $limit && ($row = fgetcsv($stream)) !== false) {
            $values = array_map(fn ($value) => trim((string) $value), $row);
            if (count(array_filter($values, fn ($value) => $value !== '')) === 0) {
                continue;
            }
            $rows[] = array_slice(array_pad($values, $columns, ''), 0, $columns);
        }

        fclose($stream);

        return $rows;
    }

    /**
     * Validate every row without writing any guardian records.
     *
     * @param  array<int, string|null>  $mapping
     * @return array{total: int, valid: int, invalid: int, rows: list<array<string, mixed>>, errors: list<array<string, mixed>>}
     */
    public function dryRun(string $contents, array $mapping, int $schoolId, ?int $limit = null): array
    {
        $context = ['students' => [], 'seen' => []];
        $total = 0;
        $valid = 0;
        $invalid = 0;
        $rows = [];
        $errorRows = [];

        foreach ($this->mappedRows($contents, $mapping) as $item) {
            $total++;
            $evaluation = $this->evaluateRow($item, $schoolId, $context);
            $errors = $evaluation['errors'];
            $isValid = $errors === [];
            if ($isValid) {
                $valid++;
            } else {
                $invalid++;
            }

            $rowSummary = $this->rowSummary($item, $evaluation['data'], $isValid, $errors);
            if ($limit === null || count($rows) < $limit) {
                $rows[] = $rowSummary;
            }
            if (! $isValid) {
                $errorRows[] = $rowSummary;
            }
        }

        return [
            'total' => $total,
            'valid' => $valid,
            'invalid' => $invalid,
            'rows' => $rows,
            'errors' => $errorRows,
        ];
    }

    /**
     * Import only validated rows and report per-row failures.
     *
     * @param  array<int, string|null>  $mapping
     * @return array{imported: int, errors: list<string>}
     */
    public function import(string $contents, array $mapping, int $schoolId): array
    {
        $context = ['students' => [], 'seen' => []];
        $imported = 0;
        $errors = [];

        foreach ($this->mappedRows($contents, $mapping) as $item) {
            $evaluation = $this->evaluateRow($item, $schoolId, $context);

            if ($evaluation['errors'] !== []) {
                $errors[] = "Row {$item['row']}: ".implode(' ', $evaluation['errors']);

                continue;
            }

            $data = $evaluation['data'];

            try {
                DB::transaction(function () use ($data, $schoolId) {
                    $student = Student::withoutGlobalScopes()
                        ->where('school_id', $schoolId)
                        ->where('status', 'active')
                        ->find($data['student_id']);

                    if ($student === null) {
                        throw new \RuntimeException('Student is no longer an active student in this school.');
                    }

                    $this->admissions->linkGuardian($student, [
                        'full_name' => $data['full_name'],
                        'phone' => $data['phone'],
                        'relationship' => $data['relationship'],
                        'alt_phone' => $data['alt_phone'],
                        'email' => $data['email'],
                        'address' => $data['address'],
                        'language' => $data['language'],
                        'preferred_channel' => $data['preferred_channel'],
                        'is_primary' => $data['is_primary'],
                        'is_emergency' => $data['is_emergency'],
                        'verified' => false,
                    ]);
                });

                $imported++;
            } catch (\Throwable $e) {
                $errors[] = "Row {$item['row']}: ".$e->getMessage();
            }
        }

        return ['imported' => $imported, 'errors' => $errors];
    }

    /**
     * @param  array{row: int, record: array<string, string>}  $item
     * @param  array{students: array<string, Student|null>, seen: array<string, int>}  $context
     * @return array{errors: list<string>, data: array<string, mixed>}
     */
    private function evaluateRow(array $item, int $schoolId, array &$context): array
    {
        $inspection = $this->inspectRecord($item['record'], $schoolId, $context);
        $errors = $inspection['errors'];
        $data = $inspection['data'];

        if ($errors === [] && $data['student_id'] !== null && $data['phone'] !== '') {
            $key = $data['student_id'].'|'.$data['phone'];

            if (isset($context['seen'][$key])) {
                $errors[] = "student {$data['student_number']} with guardian phone {$data['phone']} appears more than once in this CSV (first on row {$context['seen'][$key]}).";
            } else {
                $context['seen'][$key] = $item['row'];
            }
        }

        return ['errors' => $errors, 'data' => $data];
    }

    /**
     * @param  array{row: int, record: array<string, string>}  $item
     * @param  array<string, mixed>  $data
     * @param  list<string>  $errors
     * @return array<string, mixed>
     */
    private function rowSummary(array $item, array $data, bool $isValid, array $errors): array
    {
        return [
            'row' => $item['row'],
            'student_number' => $item['record']['student_number'] ?? '',
            'student_name' => $data['student_name'],
            'full_name' => $item['record']['full_name'] ?? '',
            'phone' => $item['record']['phone'] ?? '',
            'relationship' => $item['record']['relationship'] ?? '',
            'alt_phone' => $item['record']['alt_phone'] ?? '',
            'email' => $item['record']['email'] ?? '',
            'address' => $item['record']['address'] ?? '',
            'language' => $item['record']['language'] ?? '',
            'preferred_channel' => $item['record']['preferred_channel'] ?? '',
            'is_primary' => $item['record']['is_primary'] ?? '',
            'is_emergency' => $item['record']['is_emergency'] ?? '',
            'status' => $isValid ? 'valid' : 'error',
            'messages' => array_map(fn ($message) => "Row {$item['row']}: {$message}", $errors),
        ];
    }

    /**
     * @return \Generator<int, array{row: int, record: array<string, string>}>
     */
    private function mappedRows(string $contents, array $mapping): \Generator
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $this->stripBom($contents));
        rewind($stream);
        fgetcsv($stream);
        $rowNumber = 1;

        while (($row = fgetcsv($stream)) !== false) {
            $rowNumber++;
            $values = array_map(fn ($value) => trim((string) $value), $row);

            if (count(array_filter($values, fn ($value) => $value !== '')) === 0) {
                continue;
            }

            $record = array_fill_keys(array_keys(self::FIELDS), '');
            foreach ($mapping as $index => $field) {
                if ($field !== null && array_key_exists($field, $record)) {
                    $record[$field] = trim((string) ($row[$index] ?? ''));
                }
            }

            yield ['row' => $rowNumber, 'record' => $record];
        }

        fclose($stream);
    }

    /**
     * @param  array<string, string>  $record
     * @param  array{students: array<string, Student|null>, seen: array<string, int>}  $context
     * @return array{errors: list<string>, data: array<string, mixed>}
     */
    private function inspectRecord(array $record, int $schoolId, array &$context): array
    {
        $errors = [];
        $studentNumber = trim($record['student_number'] ?? '');
        $student = null;
        $studentName = '';

        if ($studentNumber === '') {
            $errors[] = 'student_number is required.';
        } elseif (mb_strlen($studentNumber) > 40) {
            $errors[] = 'student_number may not be greater than 40 characters.';
        } else {
            if (! array_key_exists($studentNumber, $context['students'])) {
                $context['students'][$studentNumber] = Student::withoutGlobalScopes()
                    ->where('school_id', $schoolId)
                    ->where('status', 'active')
                    ->where('student_number', $studentNumber)
                    ->first();
            }
            $student = $context['students'][$studentNumber];
            if ($student === null) {
                $errors[] = "student_number \"{$studentNumber}\" was not found among active students in this school.";
            } else {
                $studentName = $student->fullName();
            }
        }

        $fullName = trim($record['full_name'] ?? '');
        if ($fullName === '') {
            $errors[] = 'full_name is required.';
        } elseif (mb_strlen($fullName) > 150) {
            $errors[] = 'full_name may not be greater than 150 characters.';
        }

        $phoneRaw = trim($record['phone'] ?? '');
        $phone = $this->normalizePhone($phoneRaw);
        if ($phoneRaw === '') {
            $errors[] = 'phone is required.';
        } else {
            if (mb_strlen($phoneRaw) > 30) {
                $errors[] = 'phone may not be greater than 30 characters.';
            }
            if (! $this->isValidPhone($phone)) {
                $errors[] = 'phone is not a valid phone number.';
            }
        }

        $relationship = trim($record['relationship'] ?? '');
        if ($relationship === '') {
            $relationship = 'guardian';
        } elseif (mb_strlen($relationship) > 40) {
            $errors[] = 'relationship may not be greater than 40 characters.';
        }

        $altPhoneRaw = trim($record['alt_phone'] ?? '');
        $altPhone = '';
        if ($altPhoneRaw !== '') {
            $altPhone = $this->normalizePhone($altPhoneRaw);
            if (mb_strlen($altPhoneRaw) > 30 || ! $this->isValidPhone($altPhone)) {
                $errors[] = 'alt_phone is not a valid phone number.';
            }
        }

        $email = trim($record['email'] ?? '');
        if ($email !== '') {
            if (mb_strlen($email) > 150 || Validator::make(['email' => $email], ['email' => ['email']])->fails()) {
                $errors[] = 'email must be a valid email address.';
            }
        }

        $address = trim($record['address'] ?? '');
        if (mb_strlen($address) > 255) {
            $errors[] = 'address may not be greater than 255 characters.';
        }

        $language = trim($record['language'] ?? '');
        if (mb_strlen($language) > 40) {
            $errors[] = 'language may not be greater than 40 characters.';
        }

        $preferredChannel = strtolower(trim($record['preferred_channel'] ?? ''));
        if ($preferredChannel === '') {
            $preferredChannel = 'sms';
        } elseif (! in_array($preferredChannel, self::PREFERRED_CHANNELS, true)) {
            $errors[] = 'preferred_channel must be sms, email or both.';
        }

        $isPrimary = $this->parseBoolean($record['is_primary'] ?? '');
        if ($isPrimary === null) {
            $errors[] = 'is_primary must be yes/no or 1/0.';
            $isPrimary = false;
        }

        $isEmergency = $this->parseBoolean($record['is_emergency'] ?? '');
        if ($isEmergency === null) {
            $errors[] = 'is_emergency must be yes/no or 1/0.';
            $isEmergency = false;
        }

        return [
            'errors' => $errors,
            'data' => [
                'student_id' => $student?->id,
                'student_number' => $student?->student_number ?? $studentNumber,
                'student_name' => $studentName,
                'full_name' => $fullName,
                'phone' => $phone,
                'relationship' => $relationship,
                'alt_phone' => $altPhone !== '' ? $altPhone : null,
                'email' => $email !== '' ? $email : null,
                'address' => $address !== '' ? $address : null,
                'language' => $language !== '' ? $language : null,
                'preferred_channel' => $preferredChannel,
                'is_primary' => $isPrimary,
                'is_emergency' => $isEmergency,
            ],
        ];
    }

    private function normalizePhone(string $value): string
    {
        return preg_replace('/[^\d+]/', '', $value) ?? '';
    }

    private function isValidPhone(string $value): bool
    {
        return preg_match('/^\+?[0-9]{7,15}$/', $value) === 1;
    }

    private function parseBoolean(string $value): ?bool
    {
        $normalized = strtolower(trim($value));
        if (in_array($normalized, self::TRUTHY_VALUES, true)) {
            return true;
        }
        if (in_array($normalized, self::FALSY_VALUES, true)) {
            return false;
        }

        return null;
    }

    private function normalizeHeader(string $header): string
    {
        $value = strtolower(trim($header));
        $value = preg_replace('/[^a-z0-9]+/', '_', $value) ?? '';

        return trim($value, '_');
    }

    private function matchField(string $normalized): ?string
    {
        if (array_key_exists($normalized, self::FIELDS)) {
            return $normalized;
        }

        foreach (self::HEADER_ALIASES as $field => $aliases) {
            if (in_array($normalized, $aliases, true)) {
                return $field;
            }
        }

        return null;
    }

    private function stripBom(string $contents): string
    {
        return str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents;
    }

    private function basePath(int $schoolId, string $token): string
    {
        return "imports/{$schoolId}/guardians/{$token}";
    }

    private function pruneExpiredUploads(int $schoolId): void
    {
        $disk = Storage::disk('local');

        foreach ($disk->files("imports/{$schoolId}/guardians") as $file) {
            if (! str_ends_with($file, '.json')) {
                continue;
            }

            $state = json_decode((string) $disk->get($file), true);
            $created = is_array($state) ? strtotime((string) ($state['created_at'] ?? '')) : false;

            if ($created !== false && $created < now()->subDay()->getTimestamp()) {
                $base = substr($file, 0, -5);
                $disk->delete([$file, $base.'.csv']);
            }
        }
    }
}
