<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ExamMarkImportService
{
    /**
     * Canonical importable mark fields and their human labels.
     *
     * @var array<string, string>
     */
    public const FIELDS = [
        'student_number' => 'Student number',
        'roll_number' => 'Roll number',
        'marks_obtained' => 'Marks obtained',
        'absent' => 'Absent (yes/no or 1/0)',
        'remarks' => 'Remarks',
    ];

    /**
     * @var list<string>
     */
    public const REQUIRED_FIELDS = [];

    /**
     * @var list<string>
     */
    public const IDENTIFIER_FIELDS = ['student_number', 'roll_number'];

    /**
     * @var list<string>
     */
    public const MARK_FIELDS = ['marks_obtained', 'absent'];

    /**
     * Accepted header aliases after normalization.
     *
     * @var array<string, list<string>>
     */
    private const HEADER_ALIASES = [
        'student_number' => ['student_number', 'studentnumber', 'student_no', 'studentno', 'admission_number', 'admission_no', 'admissionnumber', 'student_code'],
        'roll_number' => ['roll_number', 'rollnumber', 'roll_no', 'rollno', 'roll'],
        'marks_obtained' => ['marks_obtained', 'marksobtained', 'marks', 'mark', 'score', 'mark_obtained'],
        'absent' => ['absent', 'is_absent', 'isabsent', 'absence', 'absent_flag'],
        'remarks' => ['remarks', 'remark', 'comment', 'comments', 'note', 'notes'],
    ];

    /**
     * @var list<string>
     */
    private const ABSENT_TRUTHY = ['1', 'yes', 'y', 'true', 't', 'absent', 'a'];

    /**
     * @var list<string>
     */
    private const ABSENT_FALSY = ['', '0', 'no', 'n', 'false', 'f', 'present', 'p'];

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

        if (array_intersect(self::IDENTIFIER_FIELDS, array_keys($used)) === []) {
            $errors[] = 'Map a CSV column to Student number or Roll number.';
        }

        if (array_intersect(self::MARK_FIELDS, array_keys($used)) === []) {
            $errors[] = 'Map a CSV column to Marks obtained or Absent.';
        }

        return $errors;
    }

    /**
     * Store an uploaded CSV temporarily for a single user, school and exam.
     *
     * @return array<string, mixed>
     */
    public function createUpload(string $contents, string $originalName, int $schoolId, int $userId, int $examId): array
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
            'exam_id' => $examId,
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
    public function loadState(string $token, int $schoolId, int $userId, int $examId): array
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
            || (int) ($state['user_id'] ?? 0) !== $userId
            || (int) ($state['exam_id'] ?? 0) !== $examId) {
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
     * Validate every row without writing any marks.
     *
     * @param  array<int, string|null>  $mapping
     * @return array{total: int, valid: int, invalid: int, rows: list<array<string, mixed>>, errors: list<array<string, mixed>>}
     */
    public function dryRun(string $contents, array $mapping, Exam $exam, ?int $limit = null): array
    {
        $roster = $this->buildRoster($exam);
        $seen = [];
        $total = 0;
        $valid = 0;
        $invalid = 0;
        $rows = [];
        $errorRows = [];

        foreach ($this->mappedRows($contents, $mapping) as $item) {
            $total++;
            $evaluation = $this->evaluateRow($item, $roster, $exam, $seen);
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
    public function import(string $contents, array $mapping, Exam $exam): array
    {
        $roster = $this->buildRoster($exam);
        $seen = [];
        $imported = 0;
        $errors = [];

        foreach ($this->mappedRows($contents, $mapping) as $item) {
            $evaluation = $this->evaluateRow($item, $roster, $exam, $seen);
            if ($evaluation['errors'] !== []) {
                $errors[] = "Row {$item['row']}: ".implode(' ', $evaluation['errors']);

                continue;
            }

            $data = $evaluation['data'];

            try {
                DB::transaction(function () use ($exam, $data) {
                    $existing = ExamMark::withoutGlobalScopes()
                        ->where('exam_id', $exam->id)
                        ->where('student_id', $data['student_id'])
                        ->first();

                    ExamMark::withoutGlobalScopes()->updateOrCreate(
                        ['exam_id' => $exam->id, 'student_id' => $data['student_id']],
                        [
                            'school_id' => $exam->school_id,
                            'marks_obtained' => $data['is_absent'] ? null : $data['marks_obtained'],
                            'is_absent' => $data['is_absent'],
                            'remarks' => $data['remarks'] !== '' ? $data['remarks'] : null,
                            'entered_by' => $existing?->entered_by ?? auth()->id(),
                            'updated_by' => auth()->id(),
                        ]
                    );
                });

                $imported++;
            } catch (\Throwable $e) {
                $errors[] = "Row {$item['row']}: ".$e->getMessage();
            }
        }

        return ['imported' => $imported, 'errors' => $errors];
    }

    /**
     * @return array{by_number: array<string, array{student_id: int, student_number: string, roll_number: string, name: string}>, by_roll: array<string, list<array{student_id: int, student_number: string, roll_number: string, name: string}>>}
     */
    private function buildRoster(Exam $exam): array
    {
        $enrollments = StudentEnrollment::withoutGlobalScopes()
            ->where('school_id', $exam->school_id)
            ->where('section_id', $exam->section_id)
            ->where('status', 'active')
            ->get();

        $students = Student::withoutGlobalScopes()
            ->where('school_id', $exam->school_id)
            ->where('status', 'active')
            ->whereIn('id', $enrollments->pluck('student_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $byNumber = [];
        $byRoll = [];
        $included = [];

        foreach ($enrollments as $enrollment) {
            $student = $students->get($enrollment->student_id);
            if (! $student || isset($included[$student->id])) {
                continue;
            }
            $included[$student->id] = true;

            $entry = [
                'student_id' => $student->id,
                'student_number' => (string) $student->student_number,
                'roll_number' => trim((string) $enrollment->roll_number),
                'name' => $student->fullName(),
            ];

            $byNumber[mb_strtoupper($entry['student_number'])] = $entry;

            if ($entry['roll_number'] !== '') {
                $byRoll[mb_strtoupper($entry['roll_number'])][] = $entry;
            }
        }

        return ['by_number' => $byNumber, 'by_roll' => $byRoll];
    }

    /**
     * @param  array{row: int, record: array<string, string>}  $item
     * @param  array{by_number: array<string, array{student_id: int, student_number: string, roll_number: string, name: string}>, by_roll: array<string, list<array{student_id: int, student_number: string, roll_number: string, name: string}>>}  $roster
     * @param  array<int, int>  $seen
     * @return array{errors: list<string>, data: array{student_id: int|null, student_number: string, roll_number: string, student_name: string, marks_obtained: string|null, is_absent: bool, remarks: string}}
     */
    private function evaluateRow(array $item, array $roster, Exam $exam, array &$seen): array
    {
        $inspection = $this->inspectRecord($item['record'], $roster, $exam);
        $errors = $inspection['errors'];

        if ($errors === [] && $inspection['data']['student_id'] !== null) {
            $studentId = (int) $inspection['data']['student_id'];
            if (isset($seen[$studentId])) {
                $errors[] = "student {$inspection['data']['student_number']} appears more than once in this CSV (first on row {$seen[$studentId]}).";
            } else {
                $seen[$studentId] = $item['row'];
            }
        }

        return ['errors' => $errors, 'data' => $inspection['data']];
    }

    /**
     * @param  array{row: int, record: array<string, string>}  $item
     * @param  array{student_id: int|null, student_number: string, roll_number: string, student_name: string, marks_obtained: string|null, is_absent: bool, remarks: string}  $data
     * @param  list<string>  $errors
     * @return array<string, mixed>
     */
    private function rowSummary(array $item, array $data, bool $isValid, array $errors): array
    {
        return [
            'row' => $item['row'],
            'student_number' => $data['student_number'] !== '' ? $data['student_number'] : ($item['record']['student_number'] ?? ''),
            'roll_number' => $data['roll_number'] !== '' ? $data['roll_number'] : ($item['record']['roll_number'] ?? ''),
            'student_name' => $data['student_name'],
            'marks_obtained' => $item['record']['marks_obtained'] ?? '',
            'absent' => $item['record']['absent'] ?? '',
            'remarks' => $item['record']['remarks'] ?? '',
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
     * @param  array{by_number: array<string, array{student_id: int, student_number: string, roll_number: string, name: string}>, by_roll: array<string, list<array{student_id: int, student_number: string, roll_number: string, name: string}>>}  $roster
     * @return array{errors: list<string>, data: array{student_id: int|null, student_number: string, roll_number: string, student_name: string, marks_obtained: string|null, is_absent: bool, remarks: string}}
     */
    private function inspectRecord(array $record, array $roster, Exam $exam): array
    {
        $errors = [];
        $studentNumberInput = trim($record['student_number'] ?? '');
        $rollNumberInput = trim($record['roll_number'] ?? '');
        $student = null;

        if ($studentNumberInput === '' && $rollNumberInput === '') {
            $errors[] = 'student_number or roll_number is required.';
        } else {
            if ($studentNumberInput !== '') {
                $entry = $roster['by_number'][mb_strtoupper($studentNumberInput)] ?? null;
                if ($entry === null) {
                    $errors[] = "student_number “{$studentNumberInput}” was not found among active students in this exam's section.";
                } else {
                    $student = $entry;
                }
            }

            if ($rollNumberInput !== '') {
                $entries = $roster['by_roll'][mb_strtoupper($rollNumberInput)] ?? [];
                if ($entries === []) {
                    $errors[] = "roll_number “{$rollNumberInput}” was not found among active students in this exam's section.";
                } elseif (count($entries) > 1) {
                    $errors[] = "roll_number “{$rollNumberInput}” matches more than one active student in this exam's section.";
                } else {
                    $rollEntry = $entries[0];
                    if ($student !== null && $student['student_id'] !== $rollEntry['student_id']) {
                        $errors[] = 'student_number and roll_number refer to different students.';
                    } elseif ($student === null) {
                        $student = $rollEntry;
                    }
                }
            }
        }

        $absentRaw = trim($record['absent'] ?? '');
        $absentNormalized = strtolower($absentRaw);
        $absentRecognized = in_array($absentNormalized, self::ABSENT_TRUTHY, true)
            || in_array($absentNormalized, self::ABSENT_FALSY, true);
        $isAbsent = in_array($absentNormalized, self::ABSENT_TRUTHY, true);

        if (! $absentRecognized) {
            $errors[] = 'absent must be yes/no or 1/0.';
        }

        $marksInput = trim($record['marks_obtained'] ?? '');
        $marksObtained = null;
        if ($absentRecognized) {
            if ($isAbsent) {
                if ($marksInput !== '') {
                    $errors[] = 'marks_obtained must be blank when absent is yes.';
                }
            } elseif ($marksInput === '') {
                $errors[] = 'marks_obtained is required unless the student is marked absent.';
            } else {
                $validator = Validator::make(
                    ['marks_obtained' => $marksInput],
                    ['marks_obtained' => ['numeric', 'min:0', 'lte:'.$exam->max_marks]]
                );
                if ($validator->fails()) {
                    $max = (float) $exam->max_marks;
                    $errors[] = "marks_obtained must be a number between 0 and {$max}.";
                } else {
                    $marksObtained = $marksInput;
                }
            }
        }

        $remarks = trim($record['remarks'] ?? '');
        if (mb_strlen($remarks) > 255) {
            $errors[] = 'remarks may not be greater than 255 characters.';
        }

        return [
            'errors' => $errors,
            'data' => [
                'student_id' => $student['student_id'] ?? null,
                'student_number' => $student['student_number'] ?? '',
                'roll_number' => $student['roll_number'] ?? '',
                'student_name' => $student['name'] ?? '',
                'marks_obtained' => $marksObtained,
                'is_absent' => $isAbsent,
                'remarks' => $remarks,
            ],
        ];
    }

    private function basePath(int $schoolId, string $token): string
    {
        return "imports/{$schoolId}/exam-marks/{$token}";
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

    private function pruneExpiredUploads(int $schoolId): void
    {
        $disk = Storage::disk('local');

        foreach ($disk->files("imports/{$schoolId}/exam-marks") as $file) {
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
