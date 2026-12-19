<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CampaignResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'subject' => $this->subject,
            'message' => $this->message,
            'status' => $this->status?->value ?? $this->status,
            'recipients_count' => $this->whenCounted('campaignRecipients'),
            'deliveries_count' => $this->whenCounted('campaignDeliveries'),
            'creator' => $this->whenLoaded('creator', fn (): ?array => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'approver' => $this->whenLoaded('approver', fn (): ?array => $this->approver ? [
                'id' => $this->approver->id,
                'name' => $this->approver->name,
            ] : null),
            'recipients' => $this->whenLoaded('participants', fn (): array => $this->participants->map(fn ($p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'email' => $p->email,
            ])->values()->all()),
            'approved_at' => $this->approved_at?->toISOString(),
            'sent_at' => $this->sent_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
