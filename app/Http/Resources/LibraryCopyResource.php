<?php

namespace App\Http\Resources;

use App\Models\LibraryCopy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LibraryCopy
 */
class LibraryCopyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'library_title_id' => $this->library_title_id,
            'barcode' => $this->barcode,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'shelf_location' => $this->shelf_location,
            'title' => $this->whenLoaded('title', fn () => $this->title ? [
                'id' => $this->title->id,
                'title' => $this->title->title,
                'author' => $this->title->author,
                'isbn' => $this->title->isbn,
                'category' => $this->title->category,
                'loan_days' => (int) $this->title->loan_days,
                'max_renews' => (int) $this->title->max_renews,
                'fine_per_day' => (float) $this->title->fine_per_day,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
