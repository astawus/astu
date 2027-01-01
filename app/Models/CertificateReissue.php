<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CertificateReissue extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id', 'certificate_id', 'replacement_certificate_id',
        'reason', 'reissued_by', 'reissued_at',
    ];

    protected function casts(): array
    {
        return [
            'reissued_at' => 'datetime',
        ];
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class);
    }

    public function replacement(): BelongsTo
    {
        return $this->belongsTo(Certificate::class, 'replacement_certificate_id');
    }

    public function reissuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reissued_by');
    }
}
