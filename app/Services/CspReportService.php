<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class CspReportService
{
    /**
     * Validate, sanitize and log a browser CSP report payload.
     *
     * Supports legacy `application/csp-report` objects and Reporting API
     * `application/reports+json` arrays. Only whitelisted, length-capped scalar
     * fields are logged.
     *
     * @return array{http_status: int, message: ?string}
     */
    public function handle(?string $contentType, string $rawBody, ?string $clientIp = null): array
    {
        $maxBytes = max(1, (int) config('security.csp.max_body_bytes', 65536));

        if (strlen($rawBody) > $maxBytes) {
            return $this->error(413, 'CSP report payload is too large.');
        }

        $mediaType = strtolower(trim(explode(';', (string) $contentType, 2)[0]));
        $mode = match ($mediaType) {
            'application/csp-report' => 'legacy',
            'application/reports+json' => 'reporting',
            default => null,
        };

        if ($mode === null) {
            return $this->error(415, 'Unsupported CSP report content type.');
        }

        if (trim($rawBody) === '') {
            return $this->error(400, 'Invalid CSP report payload.');
        }

        $data = json_decode($rawBody, true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($data)) {
            return $this->error(400, 'Invalid CSP report payload.');
        }

        if ($mode === 'legacy') {
            $report = $data['csp-report'] ?? null;

            if (! is_array($report) || $report === []) {
                return $this->error(400, 'Invalid CSP report payload.');
            }

            $reports = [$this->normalizeLegacy($report)];
        } else {
            if (! array_is_list($data)) {
                return $this->error(400, 'Invalid CSP report payload.');
            }

            if (count($data) > max(1, (int) config('security.csp.max_reports_per_payload', 20))) {
                return $this->error(413, 'CSP report payload contains too many entries.');
            }

            $reports = $this->normalizeReportingPayload($data);

            if ($reports === null) {
                return $this->error(400, 'Invalid CSP report payload.');
            }
        }

        if ($reports === []) {
            return ['http_status' => 204, 'message' => null];
        }

        $channel = (string) config('security.csp.log_channel', 'csp');

        Log::channel($channel)->warning('csp.violation', [
            'ip' => $clientIp,
            'count' => count($reports),
            'reports' => $reports,
        ]);

        return ['http_status' => 204, 'message' => null];
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, array<string, string|int|null>>|null
     */
    protected function normalizeReportingPayload(array $items): ?array
    {
        $reports = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                return null;
            }

            if (($item['type'] ?? null) !== 'csp-violation') {
                continue;
            }

            $body = $item['body'] ?? null;

            if (! is_array($body) || $body === []) {
                return null;
            }

            $reports[] = [
                'type' => 'csp-violation',
                'document_uri' => $this->cleanString($body['documentURL'] ?? null),
                'referrer' => $this->cleanString($body['referrer'] ?? null),
                'blocked_uri' => $this->cleanString($body['blockedURL'] ?? null),
                'effective_directive' => $this->cleanString($body['effectiveDirective'] ?? null, 120),
                'original_policy' => $this->cleanString($body['originalPolicy'] ?? null, 1024),
                'source_file' => $this->cleanString($body['sourceFile'] ?? null),
                'line_number' => $this->cleanInteger($body['lineNumber'] ?? null),
                'column_number' => $this->cleanInteger($body['columnNumber'] ?? null),
                'status_code' => $this->cleanInteger($body['statusCode'] ?? null),
                'sample' => $this->cleanString($body['sample'] ?? null, 200),
                'disposition' => $this->cleanString($body['disposition'] ?? null, 40),
            ];
        }

        return $reports;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string|int|null>
     */
    protected function normalizeLegacy(array $report): array
    {
        return [
            'type' => 'csp-violation',
            'document_uri' => $this->cleanString($report['document-uri'] ?? null),
            'referrer' => $this->cleanString($report['referrer'] ?? null),
            'blocked_uri' => $this->cleanString($report['blocked-uri'] ?? null),
            'effective_directive' => $this->cleanString($report['effective-directive'] ?? $report['violated-directive'] ?? null, 120),
            'original_policy' => $this->cleanString($report['original-policy'] ?? null, 1024),
            'source_file' => $this->cleanString($report['source-file'] ?? null),
            'line_number' => $this->cleanInteger($report['line-number'] ?? null),
            'column_number' => $this->cleanInteger($report['column-number'] ?? null),
            'status_code' => $this->cleanInteger($report['status-code'] ?? null),
            'sample' => $this->cleanString($report['script-sample'] ?? null, 200),
            'disposition' => $this->cleanString($report['disposition'] ?? null, 40),
        ];
    }

    protected function cleanString(mixed $value, int $maxLength = 512): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value) ?? '';
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, $maxLength);
    }

    protected function cleanInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        if (is_float($value) && $value >= 0 && floor($value) === $value) {
            return (int) $value;
        }

        return null;
    }

    /**
     * @return array{http_status: int, message: string}
     */
    protected function error(int $status, string $message): array
    {
        return ['http_status' => $status, 'message' => $message];
    }
}
