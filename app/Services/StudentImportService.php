<?php

namespace App\Services;

use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class StudentImportService
{
    /**
     * Canonical importable student fields and their human labels.
     *
     * @var array<string, string>
     */
    public const FIELDS = [
        'first_name' => 'First name',
        'middle_name' => 'Middle name',
        'last_name' => 'Last name',
        'registration_number' => 'Registration number',
        'gender' => 'Gender (male / female / other)',
        'date_of_birth' => 'Date of birth (YYYY-MM-DD)',
        'grade' => 'Grade name or level',
        'section' => 'Section name',
        'admission_category' => 'Admission category',
        'roll_number' => 'Roll number',
        'guardian_name' => 'Guardian full name',
        'guardian_phone' => 'Guardian phone',
        'guardian_relationship' => 'Guardian relationship',
    ];

    /**
     * @var list<string>
     */
    public const REQUIRED_FIELDS = ['first_name', 'last_name', 'gender', 'grade'];

    /**
     * Accepted header aliases after normalization.
     *
     * @var array<string, list<string>>
     */
    private const HEADER_ALIASES = [
        'first_name' => ['first_name', 'firstname', 'given_name', 'givenname'],
        'middle_name' => ['middle_name', 'middlename'],
        'last_name' => ['last_name', 'lastname', 'surname', 'family_name'],
        'registration_number' => ['registration_number', 'registration_no', 'registrationno', 'reg_no', 'regno', 'registration'],
        'gender' => ['gender', 'sex'],
        'date_of_birth' => ['date_of_birth', 'dob', 'birth_date', 'birthdate'],
        'grade' => ['grade', 'grade_level', 'level', 'class_grade'],
        'section' => ['section', 'section_name'],
        'admission_category' => ['admission_category', 'category'],
        'roll_number' => ['roll_number', 'roll', 'roll_no'],
        'guardian_name' => ['guardian_name', 'guardian', 'guardian_full_name'],
        'guardian_phone' => ['guardian_phone', 'guardian_phone_number', 'guardian_mobile'],
        'guardian_relationship' => ['guardian_relationship', 'relationship'],
    ];

    public function __construct(
        protected StudentAdmissionService $admissions,
        protected XlsxReaderService $xlsx,
    ) {}

    /**
     * Normalize an uploaded CSV/text or XLSX file into CSV text.
     *
     * @return array{contents: string, source_format: string}
     */
    public function normalizeUploadContents(string $contents, string $originalName): array
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($extension === 'xlsx') {
            return [
                'contents' => $this->xlsxContentsToCsv($contents),
                'source_format' => 'xlsx',
            ];
        }

        return [
            'contents' => $this->stripBom($contents),
            'source_format' => 'csv',
        ];
    }

    /**
     * Parse and normalize the header row of an import file.
     *
     * @return list<string>
     */
    public function parseHeaders(string $contents): array
    {
        $contents = $this->stripBom($contents);

        if (trim($contents) === '') {
            throw new \InvalidArgumentException('The import file is empty or has no header row.');
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $header = fgetcsv($stream);
        fclose($stream);

        if (! is_array($header) || count(array_filter($header, fn ($value) => trim((string) $value) !== '')) === 0) {
            throw new \InvalidArgumentException('The import file is empty or has no header row.');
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
            $errors[] = 'Map a column to the required field: '.self::FIELDS[$field].'.';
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
     * Store an uploaded CSV or XLSX file temporarily for a single user and school.
     *
     * @return array<string, mixed>
     */
    public function createUpload(string $contents, string $originalName, int $schoolId, int $userId, int $yearId): array
    {
        $normalized = $this->normalizeUploadContents($contents, $originalName);
        $contents = $normalized['contents'];
        $headers = $this->parseHeaders($contents);
        $this->pruneExpiredUploads($schoolId);

        $token = Str::random(48);
        $base = "imports/{$schoolId}/{$token}";
        $state = [
            'token' => $token,
            'school_id' => $schoolId,
            'user_id' => $userId,
            'academic_year_id' => $yearId,
            'original_name' => $originalName,
            'source_format' => $normalized['source_format'],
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

        $base = "imports/{$schoolId}/{$token}";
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
        $base = 'imports/'.(int) $state['school_id']."/{$token}";
        Storage::disk('local')->put("{$base}.json", (string) json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function deleteState(string $token, int $schoolId): void
    {
        $base = "imports/{$schoolId}/{$token}";
        Storage::disk('local')->delete(["{$base}.csv", "{$base}.json"]);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function contentsForState(array $state): string
    {
        return (string) Storage::disk('local')->get('imports/'.(int) $state['school_id']."/{$state['token']}.csv");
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
     * Validate every row without writing any records.
     *
     * @param  array<int, string|null>  $mapping
     * @return array{total: int, valid: int, invalid: int, rows: list<array<string, mixed>>, errors: list<array<string, mixed>>}
     */
    public function dryRun(string $contents, array $mapping, int $schoolId, int $yearId, ?int $limit = null): array
    {
        $context = ['grades' => [], 'sections' => [], 'capacity' => [], 'registration_numbers' => []];
        $plannedBySection = [];
        $total = 0;
        $valid = 0;
        $invalid = 0;
        $rows = [];
        $errorRows = [];

        foreach ($this->mappedRows($contents, $mapping) as $item) {
            $total++;
            $inspection = $this->inspectRecord($item['record'], $schoolId, $context);
            $errors = $this->applyCapacityCheck($inspection['errors'], $inspection['data'], $schoolId, $yearId, $context, $plannedBySection);
            $data = $inspection['data'];

            $isValid = $errors === [];
            if ($isValid) {
                $valid++;
            } else {
                $invalid++;
            }

            $rowSummary = [
                'row' => $item['row'],
                'first_name' => $item['record']['first_name'] ?? '',
                'middle_name' => $item['record']['middle_name'] ?? '',
                'last_name' => $item['record']['last_name'] ?? '',
                'registration_number' => $item['record']['registration_number'] ?? '',
                'gender' => $item['record']['gender'] ?? '',
                'date_of_birth' => $item['record']['date_of_birth'] ?? '',
                'grade' => $item['record']['grade'] ?? '',
                'section' => $item['record']['section'] ?? '',
                'guardian_name' => $item['record']['guardian_name'] ?? '',
                'guardian_phone' => $item['record']['guardian_phone'] ?? '',
                'status' => $isValid ? 'valid' : 'error',
                'messages' => array_map(fn ($message) => "Row {$item['row']}: {$message}", $errors),
            ];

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
    public function import(string $contents, array $mapping, int $schoolId, int $yearId): array
    {
        $context = ['grades' => [], 'sections' => [], 'capacity' => [], 'registration_numbers' => []];
        $plannedBySection = [];
        $imported = 0;
        $errors = [];

        foreach ($this->mappedRows($contents, $mapping) as $item) {
            $inspection = $this->inspectRecord($item['record'], $schoolId, $context);
            $inspection['errors'] = $this->applyCapacityCheck(
                $inspection['errors'],
                $inspection['data'],
                $schoolId,
                $yearId,
                $context,
                $plannedBySection
            );

            if ($inspection['errors'] !== []) {
                $errors[] = "Row {$item['row']}: ".implode(' ', $inspection['errors']);

                continue;
            }

            $data = $inspection['data'];

            try {
                DB::transaction(function () use ($data, $schoolId, $yearId) {
                    $student = $this->admissions->admit([
                        'first_name' => $data['first_name'],
                        'middle_name' => $data['middle_name'],
                        'last_name' => $data['last_name'],
                        'registration_number' => $data['registration_number'],
                        'gender' => $data['gender'],
                        'date_of_birth' => $data['date_of_birth'],
                        'academic_year_id' => $yearId,
                        'grade_level_id' => $data['grade_level_id'],
                        'section_id' => $data['section_id'],
                        'roll_number' => $data['roll_number'] ?: null,
                        'admission_category' => $data['admission_category'],
                    ], $schoolId);

                    if ($data['guardian_name'] !== '' && $data['guardian_phone'] !== '') {
                        $this->admissions->linkGuardian($student, [
                            'full_name' => $data['guardian_name'],
                            'phone' => $data['guardian_phone'],
                            'relationship' => $data['guardian_relationship'] !== '' ? $data['guardian_relationship'] : 'guardian',
                            'is_primary' => true,
                            'verified' => false,
                        ]);
                    }
                });

                $imported++;
            } catch (\Throwable $e) {
                if (! empty($data['section_id'])) {
                    $sectionId = (int) $data['section_id'];
                    $plannedBySection[$sectionId] = max(0, ($plannedBySection[$sectionId] ?? 1) - 1);
                }
                if (! empty($data['registration_number'])) {
                    unset($context['registration_numbers'][mb_strtolower(trim((string) $data['registration_number']))]);
                }
                $errors[] = "Row {$item['row']}: ".$e->getMessage();
            }
        }

        return ['imported' => $imported, 'errors' => $errors];
    }

    /**
     * Reject rows that would exceed the configured section capacity.
     *
     * @param  list<string>  $errors
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     * @param  array<int, int>  $plannedBySection
     * @return list<string>
     */
    private function applyCapacityCheck(
        array $errors,
        array $data,
        int $schoolId,
        int $yearId,
        array &$context,
        array &$plannedBySection
    ): array {
        if ($errors !== []) {
            return $errors;
        }

        $registrationNumber = mb_strtolower(trim((string) ($data['registration_number'] ?? '')));
        if ($registrationNumber !== '' && isset($context['registration_numbers'][$registrationNumber])) {
            $errors[] = 'registration_number appears more than once in this file.';

            return $errors;
        }

        if (! empty($data['section_id'])) {
            $sectionId = (int) $data['section_id'];
            if (! isset($context['capacity'][$sectionId])) {
                $section = Section::query()->where('school_id', $schoolId)->find($sectionId);
                $context['capacity'][$sectionId] = [
                    'capacity' => $section?->capacity,
                    'current' => StudentEnrollment::withoutGlobalScopes()
                        ->where('school_id', $schoolId)
                        ->where('academic_year_id', $yearId)
                        ->where('section_id', $sectionId)
                        ->where('status', 'active')
                        ->count(),
                ];
            }

            $capacity = $context['capacity'][$sectionId]['capacity'];
            $used = $context['capacity'][$sectionId]['current'] + ($plannedBySection[$sectionId] ?? 0);
            if ($capacity && $used >= (int) $capacity) {
                $errors[] = 'The selected section has reached its configured capacity.';

                return $errors;
            }

            $plannedBySection[$sectionId] = ($plannedBySection[$sectionId] ?? 0) + 1;
        }

        if ($registrationNumber !== '') {
            $context['registration_numbers'][$registrationNumber] = true;
        }

        return $errors;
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
     * @param  array<string, mixed>  $context
     * @return array{errors: list<string>, data: array<string, mixed>}
     */
    private function inspectRecord(array $record, int $schoolId, array &$context): array
    {
        $errors = [];
        $firstName = trim($record['first_name'] ?? '');
        $lastName = trim($record['last_name'] ?? '');
        $middleName = trim($record['middle_name'] ?? '');
        $gender = strtolower(trim($record['gender'] ?? ''));
        $registrationNumber = trim($record['registration_number'] ?? '');

        if ($firstName === '') {
            $errors[] = 'first_name is required.';
        } elseif (mb_strlen($firstName) > 100) {
            $errors[] = 'first_name may not be greater than 100 characters.';
        }
        if (mb_strlen($middleName) > 100) {
            $errors[] = 'middle_name may not be greater than 100 characters.';
        }
        if ($lastName === '') {
            $errors[] = 'last_name is required.';
        } elseif (mb_strlen($lastName) > 100) {
            $errors[] = 'last_name may not be greater than 100 characters.';
        }
        if (mb_strlen($registrationNumber) > 40) {
            $errors[] = 'registration_number may not be greater than 40 characters.';
        } elseif ($registrationNumber !== '' && Student::withoutGlobalScopes()
            ->withTrashed()
            ->where('school_id', $schoolId)
            ->where('registration_number', $registrationNumber)
            ->exists()) {
            $errors[] = 'registration_number has already been taken for this school.';
        }
        if (! in_array($gender, ['male', 'female', 'other'], true)) {
            $errors[] = 'gender must be male, female or other.';
        }

        $dob = null;
        $dobInput = trim($record['date_of_birth'] ?? '');
        if ($dobInput !== '') {
            $validator = Validator::make(
                ['date_of_birth' => $dobInput],
                ['date_of_birth' => ['date', 'before:today']]
            );
            if ($validator->fails()) {
                $errors[] = 'date_of_birth must be a valid date before today.';
            } else {
                $dob = Carbon::parse($dobInput)->toDateString();
            }
        }

        $gradeInput = trim($record['grade'] ?? '');
        $grade = null;
        if ($gradeInput === '') {
            $errors[] = 'grade is required.';
        } else {
            if (! array_key_exists($gradeInput, $context['grades'])) {
                $context['grades'][$gradeInput] = GradeLevel::query()
                    ->where('school_id', $schoolId)
                    ->where(fn ($query) => $query->where('name', $gradeInput)->orWhere('level', $gradeInput))
                    ->first();
            }
            $grade = $context['grades'][$gradeInput];
            if (! $grade) {
                $errors[] = "grade “{$gradeInput}” was not found.";
            }
        }

        $section = null;
        $sectionInput = trim($record['section'] ?? '');
        if ($sectionInput !== '' && $grade) {
            $cacheKey = $grade->id.'|'.$sectionInput;
            if (! array_key_exists($cacheKey, $context['sections'])) {
                $context['sections'][$cacheKey] = Section::query()
                    ->where('school_id', $schoolId)
                    ->where('grade_level_id', $grade->id)
                    ->where('name', $sectionInput)
                    ->first();
            }
            $section = $context['sections'][$cacheKey];
            if (! $section) {
                $errors[] = "section “{$sectionInput}” was not found in grade “{$grade->name}”.";
            }
        }

        $guardianName = trim($record['guardian_name'] ?? '');
        $guardianPhoneRaw = trim($record['guardian_phone'] ?? '');
        $guardianPhone = preg_replace('/[^\d+]/', '', $guardianPhoneRaw) ?? '';
        if (($guardianName !== '') !== ($guardianPhoneRaw !== '')) {
            $errors[] = 'guardian_name and guardian_phone must both be provided.';
        } else {
            $digits = strlen(preg_replace('/\D/', '', $guardianPhoneRaw) ?? '');
            if ($guardianPhoneRaw !== '' && ($digits < 7 || $digits > 15)) {
                $errors[] = 'guardian_phone is not a valid phone number.';
            }
            if (mb_strlen($guardianPhoneRaw) > 30) {
                $errors[] = 'guardian_phone may not be greater than 30 characters.';
            }
        }
        if (mb_strlen($guardianName) > 150) {
            $errors[] = 'guardian_name may not be greater than 150 characters.';
        }
        if (mb_strlen(trim($record['guardian_relationship'] ?? '')) > 40) {
            $errors[] = 'guardian_relationship may not be greater than 40 characters.';
        }

        $admissionCategory = trim($record['admission_category'] ?? '');
        if ($admissionCategory === '') {
            $admissionCategory = 'regular';
        }
        if (mb_strlen($admissionCategory) > 40) {
            $errors[] = 'admission_category may not be greater than 40 characters.';
        }

        $rollNumber = trim($record['roll_number'] ?? '');
        if (mb_strlen($rollNumber) > 40) {
            $errors[] = 'roll_number may not be greater than 40 characters.';
        }

        return [
            'errors' => $errors,
            'data' => [
                'first_name' => $firstName,
                'middle_name' => $middleName !== '' ? $middleName : null,
                'last_name' => $lastName,
                'registration_number' => $registrationNumber !== '' ? $registrationNumber : null,
                'gender' => $gender,
                'date_of_birth' => $dob,
                'grade_level_id' => $grade?->id,
                'section_id' => $section?->id,
                'roll_number' => $rollNumber,
                'admission_category' => $admissionCategory,
                'guardian_name' => $guardianName,
                'guardian_phone' => $guardianPhone,
                'guardian_relationship' => trim($record['guardian_relationship'] ?? ''),
            ],
        ];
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

    private function xlsxContentsToCsv(string $contents): string
    {
        $rows = $this->xlsx->parse($contents);

        if ($rows === []) {
            throw new \InvalidArgumentException('The Excel file is empty or has no header row.');
        }

        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    private function stripBom(string $contents): string
    {
        return str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents;
    }

    private function pruneExpiredUploads(int $schoolId): void
    {
        $disk = Storage::disk('local');

        foreach ($disk->files("imports/{$schoolId}") as $file) {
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
