<?php

namespace App\Services;

use App\Models\School;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

class StudentNumberGenerator
{
    public const DEFAULT_FORMAT = '{CODE}-{YEAR}-{SEQ:4}';

    /**
     * Generate the next unique, permanent student number using the school's configured format.
     *
     * Supported placeholders: {CODE} school code, {YEAR} current year, {SEQ:N} zero-padded sequence.
     */
    public function next(School $school): string
    {
        return DB::transaction(function () use ($school) {
            $fresh = School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $settings = $fresh->settings ?? [];
            $sequence = (int) ($settings['student_number_seq'] ?? 0);

            do {
                $sequence++;
                $number = $this->format(
                    (string) ($settings['student_number_format'] ?? self::DEFAULT_FORMAT),
                    $fresh->code,
                    $sequence,
                );
            } while (Student::withTrashed()->where('student_number', $number)->exists());

            $settings['student_number_seq'] = $sequence;
            $fresh->settings = $settings;
            $fresh->save();

            return $number;
        });
    }

    /**
     * Validate a school's student number format and return a readable error, or null when valid.
     */
    public function formatError(string $format): ?string
    {
        if ($format === '') {
            return 'Enter a student number format.';
        }

        if (strlen($format) > 60) {
            return 'The student number format may not be longer than 60 characters.';
        }

        if (preg_match('/[^A-Z0-9_\-\/.:{}]/', $format) === 1) {
            return 'The format may only contain letters, numbers and these characters: - _ / . : { }';
        }

        if (preg_match('/\{SEQ(?::\d+)?\}/', $format) !== 1) {
            return 'The format must include {SEQ} or {SEQ:N} so every student number is unique.';
        }

        preg_match_all('/\{SEQ:(\d+)\}/', $format, $matches);

        foreach ($matches[1] as $padding) {
            $padding = (int) $padding;

            if ($padding < 1 || $padding > 10) {
                return 'Sequence padding must be between 1 and 10 digits.';
            }
        }

        $remaining = str_replace(['{CODE}', '{YEAR}'], '', $format);
        $remaining = (string) preg_replace('/\{SEQ(?::\d+)?\}/', '', $remaining);

        if (str_contains($remaining, '{') || str_contains($remaining, '}')) {
            return 'Unknown placeholder. Supported placeholders are {CODE}, {YEAR}, {SEQ} and {SEQ:N}.';
        }

        return null;
    }

    /**
     * Build a sample number for preview purposes without consuming a sequence value.
     */
    public function preview(string $format, string $code, int $sequence = 1): string
    {
        return $this->format(strtoupper($format), $code, $sequence);
    }

    public function format(string $format, string $code, int $sequence): string
    {
        $number = str_replace('{CODE}', strtoupper($code), $format);
        $number = str_replace('{YEAR}', date('Y'), $number);

        return (string) preg_replace_callback('/\{SEQ(?::(\d+))?\}/', function ($matches) use ($sequence) {
            $padding = isset($matches[1]) ? (int) $matches[1] : 4;

            return str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT);
        }, $number);
    }
}
