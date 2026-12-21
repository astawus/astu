<?php

namespace App\Http\Resources;

use App\Models\LibraryTitle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LibraryTitle
 */
class LibraryTitleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'title' => $this->title,
            'author' => $this->author,
            'publisher' => $this->publisher,
            'isbn' => $this->isbn,
            'category' => $this->category,
            'description' => $this->description,
            'loan_days' => (int) $this->loan_days,
            'max_renews' => (int) $this->max_renews,
            'fine_per_day' => (float) $this->fine_per_day,
            'replacement_fee' => (float) $this->replacement_fee,
            'accrue_fines_daily' => (bool) $this->accrue_fines_daily,
            'copies_count' => $this->whenCounted('copies'),
            'available_copies_count' => $this->whenCounted('available_copies'),
            'copies' => LibraryCopyResource::collection($this->whenLoaded('copies')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
