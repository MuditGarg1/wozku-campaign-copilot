<?php

namespace App\Services\Agent\Tools;

use App\Enums\AuditLogStatus;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Services\Agent\ToolExecutionContext;
use App\Services\Agent\ToolExecutionResult;
use App\Services\Agent\ToolInterface;
use App\Services\CampaignApprovalService;
use Illuminate\Support\Facades\Gate;

/**
 * Guarded send_campaign boundary for Phase 11.
 * Does NOT dispatch jobs, create delivery records, or change campaign status.
 * Actual queued simulated delivery will be implemented in Phase 12.
 */
class SendCampaignTool implements ToolInterface
{
    public function __construct(
        private readonly CampaignApprovalService $campaignApprovalService,
    ) {
    }

    public function name(): string
    {
        return 'send_campaign';
    }

    public function description(): string
    {
        return 'Request sending of a campaign. Draft campaigns require explicit human administrator approval first. Never approves campaigns autonomously or bypasses approval.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'campaign_id' => [
                    'type' => 'integer',
                    'description' => 'ID of the campaign to send.',
                ],
            ],
            'required' => ['campaign_id'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'campaign_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function isWriteOperation(): bool
    {
        return false;
    }

    public function execute(ToolExecutionContext $context, array $validatedArguments): ToolExecutionResult
    {
        $campaignId = (int) $validatedArguments['campaign_id'];
        $campaign = Campaign::forBrand($context->brandId)->whereKey($campaignId)->first();

        if (! $campaign) {
            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Failed,
                summary: 'Campaign not found.',
                llmPayload: [
                    'status' => 'not_found',
                    'code' => 'campaign_not_found',
                    'message' => 'Campaign not found for your brand.',
                ],
                sanitizedArguments: $validatedArguments,
                sanitizedResult: ['code' => 'campaign_not_found'],
            );
        }

        Gate::forUser($context->admin)->authorize('view', $campaign);

        $context->recordCampaignReference($campaign->id);
        $preview = $this->campaignApprovalService->buildPreviewPayload($campaign);

        if ($campaign->status === CampaignStatus::Draft) {
            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Rejected,
                summary: "Explicit administrator approval is required before sending '{$campaign->name}'.",
                llmPayload: [
                    'status' => 'approval_required',
                    'code' => 'approval_required',
                    'message' => 'This campaign is still a draft and requires explicit administrator approval before sending. Use the Approve Campaign button shown below.',
                    'campaign' => $preview,
                ],
                artifact: [
                    'type' => 'campaign_draft',
                    'data' => $preview,
                ],
                sanitizedArguments: $validatedArguments,
                sanitizedResult: [
                    'code' => 'approval_required',
                    'campaign_id' => $campaign->id,
                    'campaign_status' => $campaign->status->value,
                ],
            );
        }

        if ($campaign->status === CampaignStatus::Approved) {
            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Rejected,
                summary: "Campaign '{$campaign->name}' is approved, but queued sending is not enabled until Phase 12.",
                llmPayload: [
                    'status' => 'sending_unavailable',
                    'code' => 'sending_unavailable',
                    'message' => 'This campaign is approved and ready for sending. Simulated delivery execution will be enabled in Phase 12. No messages were sent.',
                    'campaign' => $preview,
                ],
                artifact: [
                    'type' => 'campaign_draft',
                    'data' => $preview,
                ],
                sanitizedArguments: $validatedArguments,
                sanitizedResult: [
                    'code' => 'sending_unavailable',
                    'campaign_id' => $campaign->id,
                    'campaign_status' => $campaign->status->value,
                ],
            );
        }

        return new ToolExecutionResult(
            toolName: $this->name(),
            status: AuditLogStatus::Rejected,
            summary: "Campaign '{$campaign->name}' has already been sent.",
            llmPayload: [
                'status' => 'already_sent',
                'code' => 'campaign_already_sent',
                'message' => 'This campaign has already been sent.',
                'campaign' => $preview,
            ],
            artifact: [
                'type' => 'campaign_draft',
                'data' => $preview,
            ],
            sanitizedArguments: $validatedArguments,
            sanitizedResult: [
                'code' => 'campaign_already_sent',
                'campaign_id' => $campaign->id,
            ],
        );
    }
}
