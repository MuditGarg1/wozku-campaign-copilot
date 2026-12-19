<?php

namespace App\Services;

use App\Enums\AuditActionSource;
use App\Enums\AuditLogStatus;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CampaignApprovalService
{
    public function __construct(
        private readonly TenantIntegrityValidator $tenantIntegrityValidator,
        private readonly AuditLogService $auditLogService,
    ) {
    }

    /**
     * Compute a deterministic SHA-256 revision fingerprint for a campaign's content and recipients.
     */
    public function computeRevision(Campaign $campaign): string
    {
        $recipientIds = CampaignRecipient::forBrand($campaign->brand_id)
            ->where('campaign_id', $campaign->id)
            ->orderBy('participant_id')
            ->pluck('participant_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $payload = [
            'name' => $campaign->name,
            'subject' => $campaign->subject,
            'message' => $campaign->message,
            'recipient_ids' => $recipientIds,
        ];

        return hash('sha256', (string) json_encode($payload));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPreviewPayload(Campaign $campaign): array
    {
        $recipientCount = CampaignRecipient::forBrand($campaign->brand_id)
            ->where('campaign_id', $campaign->id)
            ->count();

        return [
            'campaign_id' => $campaign->id,
            'name' => $campaign->name,
            'subject' => $campaign->subject,
            'message' => $campaign->message,
            'status' => $campaign->status->value,
            'recipient_count' => $recipientCount,
            'revision' => $this->computeRevision($campaign),
            'approved_at' => $campaign->approved_at?->toISOString(),
            'sent_at' => $campaign->sent_at?->toISOString(),
            'approval_required' => $campaign->status === CampaignStatus::Draft,
        ];
    }

    /**
     * Explicitly approve a draft campaign after validating tenant ownership and revision integrity.
     *
     * @return array<string, mixed>
     */
    public function approve(
        int $brandId,
        User $admin,
        int $campaignId,
        string $expectedRevision,
        ?int $conversationId = null,
    ): array {
        $this->tenantIntegrityValidator->assertAdminBelongsToBrand($brandId, $admin);

        return DB::transaction(function () use ($brandId, $admin, $campaignId, $expectedRevision, $conversationId): array {
            $campaign = Campaign::forBrand($brandId)
                ->whereKey($campaignId)
                ->lockForUpdate()
                ->first();

            if (! $campaign) {
                return [
                    'status' => 'error',
                    'code' => 'campaign_not_found',
                    'http_status' => 404,
                    'message' => 'Campaign not found.',
                ];
            }

            $previousStatus = $campaign->status->value;

            if ($campaign->status === CampaignStatus::Sent) {
                $this->recordAudit($brandId, $admin->id, 'admin_approve_campaign', AuditLogStatus::Rejected, [
                    'campaign_id' => $campaign->id,
                    'action' => 'approve',
                ], [
                    'code' => 'campaign_already_sent',
                    'previous_status' => $previousStatus,
                    'resulting_status' => $previousStatus,
                ]);

                return [
                    'status' => 'error',
                    'code' => 'campaign_already_sent',
                    'http_status' => 409,
                    'message' => 'This campaign has already been sent.',
                    'campaign' => $this->buildPreviewPayload($campaign),
                ];
            }

            if ($campaign->status === CampaignStatus::Approved) {
                $this->recordAudit($brandId, $admin->id, 'admin_approve_campaign', AuditLogStatus::Rejected, [
                    'campaign_id' => $campaign->id,
                    'action' => 'approve',
                ], [
                    'code' => 'campaign_already_approved',
                    'previous_status' => $previousStatus,
                    'resulting_status' => $previousStatus,
                ]);

                return [
                    'status' => 'error',
                    'code' => 'campaign_already_approved',
                    'http_status' => 409,
                    'message' => 'This campaign is already approved.',
                    'campaign' => $this->buildPreviewPayload($campaign),
                ];
            }

            if (trim($campaign->subject) === '' || trim($campaign->message) === '') {
                $this->recordAudit($brandId, $admin->id, 'admin_approve_campaign', AuditLogStatus::Rejected, [
                    'campaign_id' => $campaign->id,
                    'action' => 'approve',
                ], [
                    'code' => 'invalid_campaign_content',
                    'previous_status' => $previousStatus,
                    'resulting_status' => $previousStatus,
                ]);

                return [
                    'status' => 'error',
                    'code' => 'invalid_campaign_content',
                    'http_status' => 422,
                    'message' => 'Campaign subject and message must not be empty.',
                ];
            }

            $recipientCount = CampaignRecipient::forBrand($brandId)
                ->where('campaign_id', $campaign->id)
                ->count();

            if ($recipientCount === 0) {
                $this->recordAudit($brandId, $admin->id, 'admin_approve_campaign', AuditLogStatus::Rejected, [
                    'campaign_id' => $campaign->id,
                    'action' => 'approve',
                ], [
                    'code' => 'empty_recipient_selection',
                    'previous_status' => $previousStatus,
                    'resulting_status' => $previousStatus,
                ]);

                return [
                    'status' => 'error',
                    'code' => 'empty_recipient_selection',
                    'http_status' => 422,
                    'message' => 'Cannot approve a campaign with no recipients.',
                ];
            }

            $currentRevision = $this->computeRevision($campaign);
            if (! hash_equals($currentRevision, $expectedRevision)) {
                $freshPreview = $this->buildPreviewPayload($campaign);

                $this->recordAudit($brandId, $admin->id, 'admin_approve_campaign', AuditLogStatus::Rejected, [
                    'campaign_id' => $campaign->id,
                    'action' => 'approve',
                ], [
                    'code' => 'stale_revision',
                    'previous_status' => $previousStatus,
                    'resulting_status' => $previousStatus,
                ]);

                return [
                    'status' => 'error',
                    'code' => 'stale_revision',
                    'http_status' => 409,
                    'message' => 'Campaign content or recipients changed since you viewed this preview. Please review the updated preview before approving.',
                    'campaign' => $freshPreview,
                ];
            }

            $campaign->status = CampaignStatus::Approved;
            $campaign->approved_by = $admin->id;
            $campaign->approved_at = now();
            $campaign->save();

            $preview = $this->buildPreviewPayload($campaign);

            $this->recordAudit($brandId, $admin->id, 'admin_approve_campaign', AuditLogStatus::Success, [
                'campaign_id' => $campaign->id,
                'action' => 'approve',
                'revision' => $currentRevision,
            ], [
                'previous_status' => $previousStatus,
                'resulting_status' => CampaignStatus::Approved->value,
                'recipient_count' => $recipientCount,
            ]);

            if ($conversationId !== null) {
                $this->recordConversationOutcome($brandId, $admin->id, $conversationId, $preview, 'approved');
            }

            return [
                'status' => 'ok',
                'http_status' => 200,
                'message' => 'Campaign approved and ready for sending.',
                'campaign' => $preview,
            ];
        });
    }

    /**
     * Dismiss/reject an approval request while leaving the campaign in draft status.
     *
     * @return array<string, mixed>
     */
    public function reject(
        int $brandId,
        User $admin,
        int $campaignId,
        ?string $reason = null,
        ?int $conversationId = null,
    ): array {
        $this->tenantIntegrityValidator->assertAdminBelongsToBrand($brandId, $admin);

        return DB::transaction(function () use ($brandId, $admin, $campaignId, $reason, $conversationId): array {
            $campaign = Campaign::forBrand($brandId)
                ->whereKey($campaignId)
                ->lockForUpdate()
                ->first();

            if (! $campaign) {
                return [
                    'status' => 'error',
                    'code' => 'campaign_not_found',
                    'http_status' => 404,
                    'message' => 'Campaign not found.',
                ];
            }

            $previousStatus = $campaign->status->value;

            if ($campaign->status !== CampaignStatus::Draft) {
                $this->recordAudit($brandId, $admin->id, 'admin_reject_campaign', AuditLogStatus::Rejected, [
                    'campaign_id' => $campaign->id,
                    'action' => 'reject',
                ], [
                    'code' => 'campaign_not_draft',
                    'previous_status' => $previousStatus,
                    'resulting_status' => $previousStatus,
                ]);

                return [
                    'status' => 'error',
                    'code' => 'campaign_not_draft',
                    'http_status' => 409,
                    'message' => 'Only draft campaigns can be rejected.',
                ];
            }

            $preview = $this->buildPreviewPayload($campaign);

            $this->recordAudit($brandId, $admin->id, 'admin_reject_campaign', AuditLogStatus::Success, [
                'campaign_id' => $campaign->id,
                'action' => 'reject',
                'reason' => $reason ? mb_substr(trim($reason), 0, 200) : null,
            ], [
                'previous_status' => $previousStatus,
                'resulting_status' => CampaignStatus::Draft->value,
            ]);

            if ($conversationId !== null) {
                $this->recordConversationOutcome($brandId, $admin->id, $conversationId, $preview, 'rejected');
            }

            return [
                'status' => 'ok',
                'http_status' => 200,
                'message' => 'Approval dismissed. Campaign remains in draft status.',
                'campaign' => $preview,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $result
     */
    private function recordAudit(
        int $brandId,
        int $adminId,
        string $toolName,
        AuditLogStatus $status,
        array $arguments,
        array $result,
    ): void {
        $this->auditLogService->record(
            brandId: $brandId,
            adminId: $adminId,
            toolName: $toolName,
            status: $status,
            source: AuditActionSource::AdministratorAction,
            arguments: $arguments,
            result: $result,
            campaignId: isset($arguments['campaign_id']) ? (int) $arguments['campaign_id'] : null,
            errorCode: isset($result['code']) ? (string) $result['code'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    private function recordConversationOutcome(
        int $brandId,
        int $adminId,
        int $conversationId,
        array $preview,
        string $outcome,
    ): void {
        $conversation = Conversation::forBrand($brandId)
            ->where('user_id', $adminId)
            ->whereKey($conversationId)
            ->first();

        if (! $conversation) {
            return;
        }

        $text = $outcome === 'approved'
            ? "Administrator explicitly approved campaign \"{$preview['name']}\" ({$preview['recipient_count']} recipients). Sending will be available in Phase 12."
            : "Administrator dismissed approval for campaign \"{$preview['name']}\". The campaign remains in draft status.";

        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $text,
            'metadata' => [
                'status' => 'completed',
                'approval_action' => $outcome,
                'tool_executions' => [],
                'artifacts' => [
                    [
                        'type' => 'campaign_draft',
                        'data' => $preview,
                    ],
                ],
            ],
        ]);
        $conversation->last_message_at = now();
        $conversation->save();
    }
}
