<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Support\QrCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Certificate extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id', 'student_id', 'type', 'title', 'verification_number',
        'academic_year_id', 'issued_by', 'issued_at', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function reissues(): HasMany
    {
        return $this->hasMany(CertificateReissue::class, 'certificate_id')
            ->latest('reissued_at')
            ->latest('id');
    }

    public function originReissue(): HasOne
    {
        return $this->hasOne(CertificateReissue::class, 'replacement_certificate_id')
            ->latestOfMany('id');
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function verificationPayload(): string
    {
        $url = route('public.verify', $this->verification_number);

        if (strlen($url) <= 62) {
            return $url;
        }

        return $this->verification_number;
    }

    public function verificationQrSvg(int $moduleSize = 2): string
    {
        return QrCode::svg($this->verificationPayload(), $moduleSize);
    }
}
