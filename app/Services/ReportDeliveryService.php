<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Models\ReportDefinition;
use App\Models\School;
use App\Services\Email\EmailManager;
use App\Services\Email\EmailNotifier;
use App\Support\Audit;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ReportDeliveryService
{
    public function __construct(
        protected ReportBuilderService $builder,
        protected EmailNotifier $notifier,
        protected EmailManager $emailManager,
    ) {}

    public function offsiteDisk(): string
    {
        return trim((string) config('reports.offsite.disk', ''));
    }

    public function offsiteConfigured(): bool
    {
        return $this->offsiteDisk() !== '';
    }

    /**
     * Deliver a generated local snapshot through the definition's configured channels.
     *
     * Email is only reported as sent when the mail transport accepts it; queued email stays
     * queued until the worker runs. Off-site delivery is only reported when the configured
     * filesystem disk accepts both the snapshot file and its .sha256 checksum sidecar.
     *
     * @return array{status: string, errors: list<string>, email_log_id: ?int, email_status: ?string, offsite_disk: ?string, offsite_path: ?string}|null
     */
    public function deliver(ReportDefinition $definition): ?array
    {
        if (! $definition->hasDelivery()) {
            return null;
        }

        $errors = [];
        $attempted = 0;
        $succeeded = 0;
        $emailLogId = null;
        $emailStatus = null;
        $offsiteDisk = null;
        $offsitePath = null;
        $snapshotRelative = $this->builder->snapshotPath($definition);

        if (! Storage::disk('local')->exists($snapshotRelative)) {
            return $this->markDeliveryFailed($definition, 'Local snapshot file is missing; delivery was skipped.');
        }

        $localPath = Storage::disk('local')->path($snapshotRelative);

        $email = trim((string) $definition->delivery_email);

        if ($email !== '') {
            $attempted++;

            try {
                $school = School::query()->findOrFail((int) $definition->school_id);
                $subject = $this->emailSubject($definition);
                $body = $this->emailBody($definition, $school);
                $reason = $this->emailManager->unconfiguredReason();

                if ($reason !== null) {
                    $log = EmailLog::query()->create([
                        'school_id' => $school->id,
                        'to_email' => $email,
                        'subject' => $subject,
                        'status' => EmailLog::STATUS_UNCONFIGURED,
                        'error' => $reason,
                    ]);
                } else {
                    $log = $this->notifier->queueWithAttachment(
                        $school,
                        $email,
                        $subject,
                        $body,
                        $localPath,
                        $this->attachmentName($definition),
                        $this->builder->formatMeta($definition->snapshotFormat())['content_type'],
                    );
                    $log->refresh();
                }

                $emailLogId = (int) $log->id;
                $emailStatus = (string) $log->status;

                if (in_array($emailStatus, [
                    EmailLog::STATUS_QUEUED,
                    EmailLog::STATUS_SENDING,
                    EmailLog::STATUS_SENT,
                ], true)) {
                    $succeeded++;
                } else {
                    $errors[] = 'Email '.$emailStatus.': '.($log->error ?: 'delivery was not accepted.');
                }
            } catch (Throwable $exception) {
                $emailStatus = 'error';
                $errors[] = 'Email delivery could not be queued: '.$this->errorMessage($exception);
            }
        }

        if ((bool) $definition->delivery_offsite) {
            $attempted++;
            $offsiteDisk = $this->offsiteDisk();

            try {
                $offsitePath = $this->uploadOffsite($definition, $offsiteDisk, $localPath);
                $succeeded++;
            } catch (Throwable $exception) {
                $errors[] = 'Off-site upload failed: '.$this->errorMessage($exception);
            }
        }

        $status = match (true) {
            $attempted === 0 => 'failed',
            $errors === [] && $attempted === 1 && $email !== '' && $emailStatus === EmailLog::STATUS_SENT => 'sent',
            $errors === [] && $attempted === 1 && $email !== '' => 'queued',
            $errors === [] && $attempted === 1 => 'uploaded',
            $errors === [] => 'accepted',
            $succeeded > 0 => 'partial',
            default => 'failed',
        };

        $errorMessage = $errors === [] ? null : mb_substr(implode('; ', $errors), 0, 500);

        $definition->forceFill([
            'last_delivery_at' => now(),
            'last_delivery_status' => $status,
            'last_delivery_error' => $errorMessage,
        ])->save();

        $auditAction = match ($status) {
            'partial' => 'report.delivery_partial',
            'failed' => 'report.delivery_failed',
            default => 'report.delivery_completed',
        };

        Audit::log(
            $auditAction,
            $definition,
            "Report delivery {$status} for {$definition->name}",
            [],
            array_filter([
                'status' => $status,
                'email_log_id' => $emailLogId,
                'email_status' => $emailStatus,
                'offsite_disk' => $offsiteDisk,
                'offsite_path' => $offsitePath,
                'errors' => $errors,
            ], fn ($value) => $value !== null && $value !== []),
            (int) $definition->school_id,
        );

        return [
            'status' => $status,
            'errors' => $errors,
            'email_log_id' => $emailLogId,
            'email_status' => $emailStatus,
            'offsite_disk' => $offsiteDisk,
            'offsite_path' => $offsitePath,
        ];
    }

    /**
     * Record a delivery failure without claiming any channel succeeded.
     *
     * @param  array<string, mixed>  $context
     * @return array{status: string, errors: list<string>, email_log_id: null, email_status: null, offsite_disk: null, offsite_path: null}
     */
    public function markDeliveryFailed(ReportDefinition $definition, string $message, array $context = []): array
    {
        $message = trim($message) ?: 'Delivery failed.';
        $errors = [$message];

        $definition->forceFill([
            'last_delivery_at' => now(),
            'last_delivery_status' => 'failed',
            'last_delivery_error' => mb_substr($message, 0, 500),
        ])->save();

        Audit::log(
            'report.delivery_failed',
            $definition,
            "Report delivery failed for {$definition->name}",
            [],
            array_filter(array_merge(['status' => 'failed', 'errors' => $errors], $context), fn ($value) => $value !== null && $value !== ''),
            (int) $definition->school_id,
        );

        return [
            'status' => 'failed',
            'errors' => $errors,
            'email_log_id' => null,
            'email_status' => null,
            'offsite_disk' => null,
            'offsite_path' => null,
        ];
    }

    /**
     * Upload the local snapshot and its checksum sidecar, cleaning up on partial failure.
     */
    protected function uploadOffsite(ReportDefinition $definition, string $disk, string $localPath): string
    {
        if ($disk === '') {
            throw new RuntimeException('No off-site report disk is configured (set REPORT_OFFSITE_DISK).');
        }

        if (! is_file($localPath)) {
            throw new RuntimeException('Local snapshot file not found for off-site upload.');
        }

        $filename = $this->attachmentName($definition);
        $prefix = trim(str_replace('\\', '/', (string) config('reports.offsite.path', 'reports')), '/');
        $remote = ($prefix !== '' ? $prefix.'/' : '')
            ."{$definition->school_id}/definition-{$definition->id}/{$filename}";
        $sidecar = $remote.'.sha256';
        $filesystem = Storage::disk($disk);
        $archiveUploaded = false;

        try {
            $stream = fopen($localPath, 'rb');

            if ($stream === false) {
                throw new RuntimeException('Unable to open the local snapshot for off-site upload.');
            }

            try {
                $archiveUploaded = $filesystem->put($remote, $stream) === true;
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (! $archiveUploaded) {
                throw new RuntimeException("Unable to upload snapshot to disk {$disk}.");
            }

            $checksum = hash_file('sha256', $localPath);

            if ($checksum === false || $filesystem->put($sidecar, $checksum.'  '.$filename.PHP_EOL) !== true) {
                throw new RuntimeException("Unable to upload checksum sidecar to disk {$disk}.");
            }
        } catch (Throwable $exception) {
            if ($archiveUploaded) {
                try {
                    $filesystem->delete([$remote, $sidecar]);
                } catch (Throwable) {
                    // Preserve the original upload failure.
                }
            }

            throw $exception;
        }

        return $remote;
    }

    protected function emailSubject(ReportDefinition $definition): string
    {
        $stamp = ($definition->last_run_at ?? now())->format('Y-m-d H:i');

        return 'Scheduled report: '.$definition->name.' ('.$stamp.')';
    }

    protected function emailBody(ReportDefinition $definition, School $school): string
    {
        $stamp = ($definition->last_run_at ?? now())->format('Y-m-d H:i');
        $rows = number_format((int) ($definition->last_row_count ?? 0));

        $format = $definition->snapshotFormatLabel();

        return implode("\n", [
            "Scheduled report snapshot generated for {$school->name}.",
            '',
            'Report: '.$definition->name,
            'Type: '.$definition->typeLabel(),
            'Format: '.$format,
            'Rows: '.$rows,
            'Generated: '.$stamp,
            '',
            "The {$format} snapshot is attached. It can contain student or financial records; handle it according to your school data-protection policy.",
        ]);
    }

    protected function attachmentName(ReportDefinition $definition): string
    {
        $slug = str($definition->name)->slug()->limit(60, '')->toString() ?: 'report';
        $stamp = ($definition->last_run_at ?? now())->format('Ymd-His');
        $meta = $this->builder->formatMeta($definition->snapshotFormat());

        return $slug.'-snapshot-'.$stamp.'.'.$meta['extension'];
    }

    protected function errorMessage(Throwable $exception): string
    {
        return trim($exception->getMessage()) ?: $exception::class;
    }
}
