<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Certificate;
use App\Models\CertificateReissue;
use App\Models\PromotionRecord;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CertificateService
{
    public const TYPE_PROMOTION = 'promotion';

    public function __construct(protected ResultService $results) {}

    /**
     * Find or issue a promotion certificate populated from published results.
     *
     * @return array{certificate: Certificate, created: bool}
     */
    public function issuePromotion(
        Student $student,
        ?AcademicYear $year,
        ?User $issuer,
        ?string $remarks = null,
        ?string $title = null,
    ): array {
        $school = School::withoutGlobalScopes()->find($student->school_id);

        if (! $school) {
            throw ValidationException::withMessages([
                'student_id' => 'The student does not belong to an active school.',
            ]);
        }

        $record = null;

        if ($year !== null) {
            if ((int) $year->school_id !== (int) $school->id) {
                throw ValidationException::withMessages([
                    'academic_year_id' => 'The selected academic year does not belong to the student school.',
                ]);
            }

            $record = PromotionRecord::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('student_id', $student->id)
                ->where('academic_year_id', $year->id)
                ->with(['fromGrade', 'toGrade'])
                ->first();
        } else {
            $record = PromotionRecord::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('student_id', $student->id)
                ->where('decision', 'promote')
                ->whereNotNull('to_grade_level_id')
                ->with(['fromGrade', 'toGrade'])
                ->latest('id')
                ->first();

            if ($record) {
                $year = AcademicYear::withoutGlobalScopes()
                    ->where('school_id', $school->id)
                    ->find($record->academic_year_id);
            }
        }

        $year ??= AcademicYear::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->orderByDesc('is_current')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();

        if (! $year || (int) $year->school_id !== (int) $school->id) {
            throw ValidationException::withMessages([
                'academic_year_id' => 'Select an academic year for the promotion certificate.',
            ]);
        }

        if (! $record || $record->decision !== 'promote' || ! $record->toGrade) {
            throw ValidationException::withMessages([
                'academic_year_id' => 'A promotion decision to the next grade is required before issuing a promotion certificate.',
            ]);
        }

        $existing = Certificate::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('student_id', $student->id)
            ->where('academic_year_id', $year->id)
            ->where('type', self::TYPE_PROMOTION)
            ->first();

        if ($existing) {
            return ['certificate' => $existing, 'created' => false];
        }

        $summary = $this->results->summary($student, $year->id);

        if ($summary['rows'] === [] || $summary['average'] === null) {
            throw ValidationException::withMessages([
                'academic_year_id' => 'Published results are required before issuing a promotion certificate.',
            ]);
        }

        $rank = $this->results->studentRank($student, $year->id);
        $attendance = $this->results->attendanceRate($student, $year);

        $subjects = array_map(fn (array $row): array => [
            'subject_name' => $row['subject_name'],
            'subject_code' => $row['subject_code'],
            'obtained' => round((float) $row['obtained'], 2),
            'maximum' => round((float) $row['maximum'], 2),
            'percentage' => $row['percentage'],
            'grade' => $row['grade']['grade'] ?? null,
            'remark' => $row['grade']['remark'] ?? null,
        ], $summary['rows']);

        $certificate = Certificate::withoutGlobalScopes()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'type' => self::TYPE_PROMOTION,
            'title' => filled($title) ? $title : 'Certificate of Promotion',
            'verification_number' => $this->uniqueVerificationNumber((string) ($school->code ?: 'IEMS')),
            'academic_year_id' => $year->id,
            'issued_by' => $issuer?->id,
            'issued_at' => now(),
            'meta' => [
                'remarks' => $remarks ?? $record->remarks,
                'student_name' => $student->fullName(),
                'student_number' => $student->student_number,
                'school_name' => $school->name,
                'issued_by_name' => $issuer?->name,
                'promotion_record_id' => $record->id,
                'decision' => $record->decision,
                'academic_year_name' => $year->name,
                'from_grade_level_id' => $record->from_grade_level_id,
                'from_grade_name' => $record->fromGrade?->name,
                'to_grade_level_id' => $record->to_grade_level_id,
                'to_grade_name' => $record->toGrade?->name,
                'average' => $summary['average'],
                'total_obtained' => $summary['total_obtained'],
                'total_maximum' => $summary['total_maximum'],
                'overall_grade' => $summary['grade']['grade'] ?? null,
                'overall_remark' => $summary['grade']['remark'] ?? null,
                'rank' => $rank['rank'],
                'rank_total' => $rank['total'],
                'attendance_rate' => $attendance,
                'subjects' => $subjects,
            ],
        ]);

        Audit::log(
            'certificate.issued',
            $certificate,
            "Promotion certificate {$certificate->verification_number} issued to {$student->fullName()}",
            [],
            [
                'type' => self::TYPE_PROMOTION,
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'to_grade_level_id' => $record->to_grade_level_id,
            ],
            (int) $school->id,
        );

        return ['certificate' => $certificate, 'created' => true];
    }

    public function uniqueVerificationNumber(string $schoolCode): string
    {
        do {
            $number = 'CERT-'.strtoupper($schoolCode).'-'.now()->format('y').'-'.strtoupper(Str::random(6));
        } while (Certificate::withoutGlobalScopes()->where('verification_number', $number)->exists());

        return $number;
    }

    /**
     * Issue a replacement certificate and record the reissuance against the original.
     */
    public function reissue(Certificate $certificate, User $issuer, string $reason): Certificate
    {
        $school = School::withoutGlobalScopes()->find($certificate->school_id);

        if (! $school) {
            throw ValidationException::withMessages([
                'reason' => 'The certificate does not belong to an active school.',
            ]);
        }

        if (CertificateReissue::withoutGlobalScopes()->where('certificate_id', $certificate->id)->exists()) {
            throw ValidationException::withMessages([
                'reason' => 'This certificate has already been reissued. Reissue the replacement certificate instead.',
            ]);
        }

        return DB::transaction(function () use ($certificate, $issuer, $reason, $school): Certificate {
            $reissuedAt = now();
            $originalMeta = is_array($certificate->meta) ? $certificate->meta : [];
            $meta = array_merge($originalMeta, [
                'reissued_from_id' => $certificate->id,
                'reissued_from_number' => $certificate->verification_number,
                'reissue_reason' => $reason,
                'reissued_on' => $reissuedAt->toDateString(),
                'issued_by_name' => $issuer->name,
                'student_name' => $certificate->student?->fullName() ?? ($originalMeta['student_name'] ?? null),
                'student_number' => $certificate->student?->student_number ?? ($originalMeta['student_number'] ?? null),
                'school_name' => $school->name,
            ]);

            $replacement = Certificate::withoutGlobalScopes()->create([
                'school_id' => $school->id,
                'student_id' => $certificate->student_id,
                'type' => $certificate->type,
                'title' => $certificate->title,
                'verification_number' => $this->uniqueVerificationNumber((string) ($school->code ?: 'IEMS')),
                'academic_year_id' => $certificate->academic_year_id,
                'issued_by' => $issuer->id,
                'issued_at' => $reissuedAt,
                'meta' => $meta,
            ]);

            CertificateReissue::withoutGlobalScopes()->create([
                'school_id' => $school->id,
                'certificate_id' => $certificate->id,
                'replacement_certificate_id' => $replacement->id,
                'reason' => $reason,
                'reissued_by' => $issuer->id,
                'reissued_at' => $reissuedAt,
            ]);

            Audit::log(
                'certificate.reissued',
                $replacement,
                "Certificate {$certificate->verification_number} reissued as {$replacement->verification_number}",
                [
                    'certificate_id' => $certificate->id,
                    'verification_number' => $certificate->verification_number,
                ],
                [
                    'replacement_certificate_id' => $replacement->id,
                    'replacement_verification_number' => $replacement->verification_number,
                    'reason' => $reason,
                ],
                (int) $school->id,
            );

            return $replacement;
        });
    }
}
