<?php

namespace App\Services\Agent\Tools;

use App\Enums\AuditActionSource;
use App\Enums\AuditLogStatus;
use App\Models\Campaign;
use App\Services\Agent\ToolExecutionContext;
use App\Services\Agent\ToolExecutionResult;
use App\Services\Agent\ToolInterface;
use App\Services\CampaignDeliveryService;
use Illuminate\Support\Facades\Gate;

class SendCampaignTool implements ToolInterface
{
    public function __construct(
        private readonly CampaignDeliveryService $deliveryService,
    ) {
    }

    public function name(): string
    {
        return 'send_campaign';
    }

    public function description(): string
    {
        return 'Request simulated background delivery of an explicitly approved campaign. Never sends real emails, never approves drafts, and never accepts brand_id or approval bypass flags. Returns approval_required for drafts, queued for approved campaigns, or already_sent for completed campaigns.';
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
        return false; // Auditing is handled inside CampaignDeliveryService to avoid duplicate audit records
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
                campaignId: $campaignId,
                errorCode: 'campaign_not_found',
            );
        }

        Gate::forUser($context->admin)->authorize('send', $campaign);
        $context->recordCampaignReference($campaign->id);

        $result = $this->deliveryService->queueDelivery(
            brandId: $context->brandId,
            admin: $context->admin,
            campaignId: $campaign->id,
            conversationId: $context->conversationId,
            source: AuditActionSource::AiTool,
            requestId: $context->requestId,
        );

        $code = (string) ($result['code'] ?? 'send_failed');

        if ($result['status'] !== 'ok') {
            $artifact = null;
            if ($code === 'approval_required' && ! empty($result['campaign'])) {
                $artifact = ['type' => 'campaign_draft', 'data' => $result['campaign']];
            } elseif (! empty($result['delivery'])) {
                $artifact = ['type' => 'campaign_stats', 'data' => $result['delivery']];
            }

            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Rejected,
                summary: $result['message'] ?? 'Campaign cannot be sent.',
                llmPayload: array_filter([
                    'status' => $code,
                    'code' => $code,
                    'message' => $result['message'],
                    'campaign' => $result['campaign'] ?? null,
                    'delivery' => $result['delivery'] ?? null,
                ]),
                artifact: $artifact,
                sanitizedArguments: $validatedArguments,
                sanitizedResult: ['code' => $code, 'campaign_id' => $campaign->id],
                campaignId: $campaign->id,
                errorCode: $code,
                skipRegistryAudit: in_array($code, ['approval_required'], true),
            );
        }

        $delivery = $result['delivery'];

        return new ToolExecutionResult(
            toolName: $this->name(),
            status: AuditLogStatus::Success,
            summary: $code === 'already_queued'
                ? "Campaign '{$campaign->name}' delivery is already {$delivery['delivery_status']}."
                : "Queued simulated delivery for '{$campaign->name}' ({$delivery['total_recipients']} recipients).",
            llmPayload: [
                'status' => $code,
                'code' => $code,
                'message' => $result['message'],
                'delivery' => $delivery,
            ],
            artifact: [
                'type' => 'campaign_delivery',
                'data' => $delivery,
            ],
            sanitizedArguments: $validatedArguments,
            sanitizedResult: [
                'code' => $code,
                'campaign_id' => $campaign->id,
                'dispatch_id' => $delivery['dispatch_id'] ?? null,
                'delivery_status' => $delivery['delivery_status'] ?? null,
            ],
            campaignId: $campaign->id,
            skipRegistryAudit: $code === 'queued',
        );
    }
}
