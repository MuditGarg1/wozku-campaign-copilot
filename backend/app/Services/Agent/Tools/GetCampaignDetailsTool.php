<?php

namespace App\Services\Agent\Tools;

use App\Enums\AuditLogStatus;
use App\Models\Campaign;
use App\Services\Agent\ToolExecutionContext;
use App\Services\Agent\ToolExecutionResult;
use App\Services\Agent\ToolInterface;
use App\Services\CampaignApprovalService;
use App\Services\CampaignService;
use Illuminate\Support\Facades\Gate;

class GetCampaignDetailsTool implements ToolInterface
{
    public function __construct(
        private readonly CampaignService $campaignService,
        private readonly CampaignApprovalService $campaignApprovalService,
    ) {
    }

    public function name(): string
    {
        return 'get_campaign_details';
    }

    public function description(): string
    {
        return 'Retrieve details (name, subject, message, status, recipient count, preview) for a specific campaign ID belonging to the active brand.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'campaign_id' => [
                    'type' => 'integer',
                    'description' => 'Campaign ID to inspect.',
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

        $result = $this->campaignService->getCampaignDetails($context->brandId, $campaignId);
        /** @var Campaign $loaded */
        $loaded = $result['campaign'];

        $context->recordCampaignReference($loaded->id);
        $revision = $this->campaignApprovalService->computeRevision($loaded);

        return new ToolExecutionResult(
            toolName: $this->name(),
            status: AuditLogStatus::Success,
            summary: "Retrieved details for '{$loaded->name}' ({$loaded->status->value}).",
            llmPayload: [
                'status' => 'ok',
                'campaign_id' => $loaded->id,
                'name' => $loaded->name,
                'subject' => $loaded->subject,
                'message' => $loaded->message,
                'campaign_status' => $loaded->status->value,
                'recipient_count' => $loaded->campaign_recipients_count,
                'revision' => $revision,
                'approved_at' => $loaded->approved_at?->toISOString(),
                'sent_at' => $loaded->sent_at?->toISOString(),
            ],
            artifact: [
                'type' => 'campaign_draft',
                'data' => [
                    'campaign_id' => $loaded->id,
                    'name' => $loaded->name,
                    'subject' => $loaded->subject,
                    'message' => $loaded->message,
                    'status' => $loaded->status->value,
                    'recipient_count' => $loaded->campaign_recipients_count,
                    'revision' => $revision,
                    'approved_at' => $loaded->approved_at?->toISOString(),
                    'sent_at' => $loaded->sent_at?->toISOString(),
                    'approval_required' => $loaded->status->value === 'draft',
                ],
            ],
            sanitizedArguments: $validatedArguments,
            sanitizedResult: [
                'status' => 'ok',
                'campaign_id' => $loaded->id,
            ],
        );
    }
}
