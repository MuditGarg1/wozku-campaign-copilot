<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class TenantIntegrityValidator
{
    public function assertParticipantAndEvent(int $brandId, Participant $participant, Event $event): void
    {
        if ($participant->brand_id !== $brandId || $event->brand_id !== $brandId) {
            throw new AuthorizationException('Participant and event must belong to the active brand.');
        }
    }

    public function assertCampaignAndParticipant(int $brandId, Campaign $campaign, Participant $participant): void
    {
        if ($campaign->brand_id !== $brandId || $participant->brand_id !== $brandId) {
            throw new AuthorizationException('Campaign and participant must belong to the active brand.');
        }
    }

    public function assertCampaignActors(int $brandId, User $creator, ?User $approver = null): void
    {
        if ($creator->brand_id !== $brandId) {
            throw new AuthorizationException('Campaign creator must belong to the active brand.');
        }

        if ($approver !== null && $approver->brand_id !== $brandId) {
            throw new AuthorizationException('Campaign approver must belong to the active brand.');
        }
    }

    public function assertDeliveryIntegrity(int $brandId, Campaign $campaign, Participant $participant): void
    {
        $this->assertCampaignAndParticipant($brandId, $campaign, $participant);

        $isRecipient = CampaignRecipient::forBrand($brandId)
            ->where('campaign_id', $campaign->id)
            ->where('participant_id', $participant->id)
            ->exists();

        if (! $isRecipient) {
            throw new AuthorizationException('Delivery target must be a selected recipient of the campaign.');
        }
    }

    public function assertAdminBelongsToBrand(int $brandId, User $admin): void
    {
        if ($admin->brand_id !== $brandId) {
            throw new AuthorizationException('Administrator must belong to the active brand.');
        }
    }
}
