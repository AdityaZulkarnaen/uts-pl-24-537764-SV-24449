<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item' => [
                'id' => $this->item->id,
                'code' => $this->item->code,
                'name' => $this->item->name,
                'available' => $this->item->availableQuantity(),
            ],
            'borrower_name' => $this->borrower_name,
            'borrower_nim' => $this->borrower_nim,
            'quantity' => $this->quantity,
            'due_date' => $this->due_date?->toDateString(),
            'returned_at' => $this->returned_at?->toIso8601String(),
            'recorded_by' => $this->user?->name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
