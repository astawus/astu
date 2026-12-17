<?php

namespace App\Console\Commands\Concerns;

use App\Models\School;

trait InteractsWithSandbox
{
    /**
     * Resolve the school from --school=<id|code>, or automatically when only one school exists.
     */
    protected function resolveSchoolOption(): ?School
    {
        $option = $this->option('school');

        if ($option !== null && $option !== '') {
            $option = trim((string) $option);

            $school = ctype_digit($option)
                ? School::query()->find((int) $option)
                : School::query()->whereRaw('UPPER(code) = ?', [strtoupper($option)])->first();

            if (! $school) {
                $this->error("School not found: {$option}");
            }

            return $school;
        }

        $schools = School::query()->orderBy('id')->get();

        if ($schools->count() === 1) {
            return $schools->first();
        }

        $this->error($schools->isEmpty()
            ? 'No schools exist yet.'
            : 'Multiple schools exist; pass --school=<id|code>.');

        return null;
    }

    /**
     * Load a JSON fixture and substitute {{token}} placeholders in the raw text.
     *
     * @param  array<string, mixed>  $replacements
     * @return array{raw: string, data: array<string, mixed>}|null
     */
    protected function loadFixtureJson(string $path, array $replacements = []): ?array
    {
        $resolved = is_file($path) ? $path : base_path('database/fixtures/'.ltrim($path, '/\\'));

        if (! is_file($resolved)) {
            $this->error("Fixture not found: {$path}");

            return null;
        }

        $raw = (string) file_get_contents($resolved);

        foreach ($replacements as $key => $value) {
            $raw = str_replace('{{'.$key.'}}', (string) $value, $raw);
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            $this->error("Fixture is not valid JSON after placeholder substitution: {$path}");

            return null;
        }

        return ['raw' => $raw, 'data' => $decoded];
    }

    /**
     * Build the signed callback header array.
     *
     * @return array<string, array<int, string>>
     */
    protected function callbackHeaders(string $rawBody, string $secret, bool $badSignature = false): array
    {
        $signature = $badSignature
            ? 'sha256='.hash_hmac('sha256', $rawBody, 'deliberately-wrong-secret')
            : 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        return ['x-iems-signature' => [$signature]];
    }
}
