<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignDispatch;
use App\Models\CampaignRecipient;

class CampaignStatsService
{
    /**
     * @return array<string, mixed>
     */
    public function getStats(int $brandId, int $campaignId): array
    {
        $campaign = Campaign::forBrand($brandId)
            ->whereKey($campaignId)
            ->first();

        if (! $campaign) {
            return [
                'status' => 'error',
                'code' => 'campaign_not_found',
                'message' => 'Campaign not found.',
            ];
        }

        return [
            'status' => 'ok',
            'stats' => $this->buildStatsPayload($brandId, $campaign),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getLatestSentStats(int $brandId): array
    {
        $campaign = Campaign::forBrand($brandId)
            ->where('status', CampaignStatus::Sent->value)
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->first();

        if (! $campaign) {
            return [
                'status' => 'error',
                'code' => 'campaign_not_found',
                'message' => 'No sent campaigns found for your brand.',
            ];
        }

        return [
            'status' => 'ok',
            'stats' => $this->buildStatsPayload($brandId, $campaign),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStatsPayload(int $brandId, Campaign $campaign): array
    {
        $totalRecipients = CampaignRecipient::forBrand($brandId)
            ->where('campaign_id', $campaign->id)
            ->count();

        $successfulDeliveries = CampaignDelivery::forBrand($brandId)
            ->where('campaign_id', $campaign->id)
            ->count();

        $undeliveredRecipients = max(0, $totalRecipients - $successfulDeliveries);
        $completionPercentage = $totalRecipients > 0
            ? round(($successfulDeliveries / $totalRecipients) * 100, 2)
            : 0.0;

        $dispatch = CampaignDispatch::forBrand($brandId)
            ->where('campaign_id', $campaign->id)
            ->first();

        $deliveryStatus = match (true) {
            $dispatch !== null => $dispatch->status->value,
            $campaign->status === CampaignStatus::Sent => 'completed',
            default => 'not_requested',
        };

        return [
            'campaign_id' => $campaign->id,
            'campaign_name' => $campaign->name,
            'campaign_status' => $campaign->status->value,
            'delivery_status' => $deliveryStatus,
            'is_simulated' => true,
            'total_recipients' => $totalRecipients,
            'successful_simulated_deliveries' => $successfulDeliveries,
            'undelivered_recipients' => $undeliveredRecipients,
            'remaining_recipients' => $undeliveredRecipients,
            'delivery_completion_percentage' => $completionPercentage,
            'created_at' => $campaign->created_at?->toISOString(),
            'approved_at' => $campaign->approved_at?->toISOString(),
            'sent_at' => $campaign->sent_at?->toISOString(),
        ];
    }
}
