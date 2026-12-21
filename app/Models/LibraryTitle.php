<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class LibraryTitle extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id', 'title', 'author', 'publisher', 'isbn', 'category',
        'description', 'loan_days', 'max_renews', 'fine_per_day', 'replacement_fee',
        'accrue_fines_daily',
    ];

    protected function casts(): array
    {
        return [
            'loan_days' => 'integer',
            'max_renews' => 'integer',
            'fine_per_day' => 'decimal:2',
            'replacement_fee' => 'decimal:2',
            'accrue_fines_daily' => 'boolean',
        ];
    }

    public function copies(): HasMany
    {
        return $this->hasMany(LibraryCopy::class, 'library_title_id');
    }

    public function loans(): HasManyThrough
    {
        return $this->hasManyThrough(LibraryLoan::class, LibraryCopy::class, 'library_title_id', 'library_copy_id');
    }
}
