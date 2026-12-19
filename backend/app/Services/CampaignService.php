<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CampaignService
{
    public function __construct(
        private readonly ParticipantSearchService $participantSearchService,
        private readonly TenantIntegrityValidator $tenantIntegrityValidator,
    ) {
    }

    public function listCampaigns(int $brandId, ?string $status = null, int $perPage = 15): LengthAwarePaginator
    {
        $query = Campaign::forBrand($brandId)
            ->with(['creator:id,name', 'approver:id,name'])
            ->withCount(['campaignRecipients', 'campaignDeliveries'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($status !== null && $status !== '') {
            $enumStatus = CampaignStatus::tryFrom($status);
            if ($enumStatus !== null) {
                $query->where('status', $enumStatus->value);
            }
        }

        return $query->paginate(min(max($perPage, 1), 50));
    }

    /**
     * @return array<string, mixed>
     */
    public function getCampaignDetails(int $brandId, int $campaignId): array
    {
        $campaign = Campaign::forBrand($brandId)
            ->with(['creator:id,name', 'approver:id,name', 'participants:id,name,email'])
            ->withCount(['campaignRecipients', 'campaignDeliveries'])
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
            'campaign' => $campaign,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createDraft(int $brandId, User $admin, array $input): array
    {
        $this->tenantIntegrityValidator->assertAdminBelongsToBrand($brandId, $admin);

        $recipientResolution = $this->resolveRecipients($brandId, $input, required: true);
        if ($recipientResolution['status'] !== 'ok') {
            return $recipientResolution;
        }

        /** @var Collection<int, Participant> $participants */
        $participants = $recipientResolution['participants'];

        $campaign = DB::transaction(function () use ($brandId, $admin, $input, $participants): Campaign {
            $campaign = new Campaign([
                'name' => trim((string) $input['name']),
                'subject' => trim((string) $input['subject']),
                'message' => trim((string) $input['message']),
            ]);
            $campaign->brand_id = $brandId;
            $campaign->created_by = $admin->id;
            $campaign->status = CampaignStatus::Draft;
            $campaign->save();

            foreach ($participants as $participant) {
                $recipient = new CampaignRecipient([
                    'campaign_id' => $campaign->id,
                    'participant_id' => $participant->id,
                ]);
                $recipient->brand_id = $brandId;
                $recipient->save();
            }

            return $campaign;
        });

        $campaign->load(['creator:id,name', 'participants:id,name,email'])
            ->loadCount(['campaignRecipients', 'campaignDeliveries']);

        return [
            'status' => 'ok',
            'campaign_id' => $campaign->id,
            'name' => $campaign->name,
            'subject' => $campaign->subject,
            'message' => $campaign->message,
            'campaign_status' => $campaign->status->value,
            'recipient_count' => $participants->count(),
            'recipient_preview' => $participants->take(5)->map(fn (Participant $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'email' => $p->email,
            ])->values()->all(),
            'approval_required' => true,
            'campaign' => $campaign,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateDraft(int $brandId, int $campaignId, array $input): array
    {
        $hasRecipientUpdate = array_key_exists('recipient_ids', $input) || array_key_exists('recipient_filters', $input);
        $participants = null;

        if ($hasRecipientUpdate) {
            $recipientResolution = $this->resolveRecipients($brandId, $input, required: true);
            if ($recipientResolution['status'] !== 'ok') {
                return $recipientResolution;
            }
            $participants = $recipientResolution['participants'];
        }

        $result = DB::transaction(function () use ($brandId, $campaignId, $input, $participants): array {
            $campaign = Campaign::forBrand($brandId)
                ->whereKey($campaignId)
                ->lockForUpdate()
                ->first();

            if (! $campaign) {
                return [
                    'status' => 'error',
                    'code' => 'campaign_not_found',
                    'message' => 'Campaign not found.',
                ];
            }

            if ($campaign->status !== CampaignStatus::Draft) {
                return [
                    'status' => 'error',
                    'code' => 'campaign_not_editable',
                    'message' => 'Only campaigns in draft status can be edited.',
                ];
            }

            if (array_key_exists('name', $input)) {
                $campaign->name = trim((string) $input['name']);
            }
            if (array_key_exists('subject', $input)) {
                $campaign->subject = trim((string) $input['subject']);
            }
            if (array_key_exists('message', $input)) {
                $campaign->message = trim((string) $input['message']);
            }
            $campaign->save();

            if ($participants !== null) {
                CampaignRecipient::forBrand($brandId)
                    ->where('campaign_id', $campaign->id)
                    ->delete();

                foreach ($participants as $participant) {
                    $recipient = new CampaignRecipient([
                        'campaign_id' => $campaign->id,
                        'participant_id' => $participant->id,
                    ]);
                    $recipient->brand_id = $brandId;
                    $recipient->save();
                }
            }

            return [
                'status' => 'ok',
                'campaign' => $campaign,
            ];
        });

        if ($result['status'] !== 'ok') {
            return $result;
        }

        /** @var Campaign $campaign */
        $campaign = $result['campaign'];
        $campaign->load(['creator:id,name', 'participants:id,name,email'])
            ->loadCount(['campaignRecipients', 'campaignDeliveries']);

        return [
            'status' => 'ok',
            'campaign_id' => $campaign->id,
            'name' => $campaign->name,
            'subject' => $campaign->subject,
            'message' => $campaign->message,
            'campaign_status' => $campaign->status->value,
            'recipient_count' => $campaign->campaign_recipients_count,
            'approval_required' => true,
            'campaign' => $campaign,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function resolveRecipients(int $brandId, array $input, bool $required): array
    {
        $recipientIds = $input['recipient_ids'] ?? null;
        $recipientFilters = $input['recipient_filters'] ?? null;

        if ($recipientIds !== null) {
            $uniqueIds = array_values(array_unique(array_map('intval', (array) $recipientIds)));

            if ($uniqueIds === []) {
                return [
                    'status' => 'error',
                    'code' => 'empty_recipient_selection',
                    'message' => 'At least one recipient must be selected.',
                ];
            }

            $participants = Participant::forBrand($brandId)
                ->select(['id', 'brand_id', 'name', 'email'])
                ->whereIn('id', $uniqueIds)
                ->orderBy('id')
                ->get();

            if ($participants->count() !== count($uniqueIds)) {
                return [
                    'status' => 'error',
                    'code' => 'invalid_recipients',
                    'message' => 'One or more selected recipients are invalid or do not belong to your brand.',
                ];
            }

            return [
                'status' => 'ok',
                'participants' => $participants,
            ];
        }

        if ($recipientFilters !== null && is_array($recipientFilters)) {
            $searchResult = $this->participantSearchService->searchMatchingRecipients($brandId, $recipientFilters);

            if ($searchResult['status'] === 'ambiguous_event') {
                return [
                    'status' => 'error',
                    'code' => 'ambiguous_event',
                    'message' => $searchResult['message'],
                    'candidates' => $searchResult['candidates'],
                ];
            }

            if ($searchResult['status'] !== 'ok') {
                return [
                    'status' => 'error',
                    'code' => strtolower((string) ($searchResult['code'] ?? 'validation_failed')),
                    'message' => $searchResult['message'] ?? 'Unable to resolve recipients from filters.',
                ];
            }

            if ($searchResult['participant_ids'] === []) {
                return [
                    'status' => 'error',
                    'code' => 'empty_recipient_selection',
                    'message' => 'No participants matched the selected criteria.',
                ];
            }

            $participants = Participant::forBrand($brandId)
                ->select(['id', 'brand_id', 'name', 'email'])
                ->whereIn('id', $searchResult['participant_ids'])
                ->orderBy('id')
                ->get();

            return [
                'status' => 'ok',
                'participants' => $participants,
            ];
        }

        if ($required) {
            return [
                'status' => 'error',
                'code' => 'empty_recipient_selection',
                'message' => 'Recipient IDs or participant search filters must be provided.',
            ];
        }

        return [
            'status' => 'ok',
            'participants' => collect(),
        ];
    }
}
