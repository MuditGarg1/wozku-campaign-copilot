<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParticipantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'created_at' => $this->created_at?->toISOString(),
        ];

        if ($this->relationLoaded('attendances') || $this->relationLoaded('reviews')) {
            $attendance = $this->relationLoaded('attendances') ? $this->attendances->first() : null;
            $review = $this->relationLoaded('reviews') ? $this->reviews->first() : null;

            $data['event_status'] = [
                'attended' => $attendance ? (bool) $attendance->attended : null,
                'reviewed' => $review !== null,
                'review_date' => $review?->date?->toDateString(),
            ];
        }

        return $data;
    }
}
