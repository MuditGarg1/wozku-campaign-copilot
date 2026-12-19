<?php

namespace App\Services\Agent\Tools;

use App\Enums\AuditLogStatus;
use App\Models\Campaign;
use App\Services\Agent\ToolExecutionContext;
use App\Services\Agent\ToolExecutionResult;
use App\Services\Agent\ToolInterface;
use App\Services\CampaignStatsService;
use Illuminate\Support\Facades\Gate;

class GetCampaignStatsTool implements ToolInterface
{
    public function __construct(
        private readonly CampaignStatsService $campaignStatsService,
    ) {
    }

    public function name(): string
    {
        return 'get_campaign_stats';
    }

    public function description(): string
    {
        return 'Retrieve simulated delivery statistics for a specific campaign ID or the latest sent campaign belonging to the active brand.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'campaign_id' => [
                    'type' => 'integer',
                    'description' => 'Specific campaign ID. Omit or set latest_sent=true to get the latest sent campaign.',
                ],
                'latest_sent' => [
                    'type' => 'boolean',
                    'description' => 'Set to true to retrieve statistics for the most recently sent campaign.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'campaign_id' => ['nullable', 'integer', 'min:1'],
            'latest_sent' => ['nullable', 'boolean'],
        ];
    }

    public function isWriteOperation(): bool
    {
        return false;
    }

    public function execute(ToolExecutionContext $context, array $validatedArguments): ToolExecutionResult
    {
        Gate::forUser($context->admin)->authorize('viewAny', Campaign::class);

        $campaignId = isset($validatedArguments['campaign_id'])
            ? (int) $validatedArguments['campaign_id']
            : null;

        if ($campaignId !== null) {
            $campaign = Campaign::forBrand($context->brandId)->whereKey($campaignId)->first();
            if ($campaign !== null) {
                Gate::forUser($context->admin)->authorize('view', $campaign);
            }

            $result = $this->campaignStatsService->getStats($context->brandId, $campaignId);
        } else {
            $result = $this->campaignStatsService->getLatestSentStats($context->brandId);
        }

        if ($result['status'] !== 'ok') {
            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Failed,
                summary: $result['message'] ?? 'Campaign statistics not found.',
                llmPayload: [
                    'status' => 'not_found',
                    'code' => $result['code'] ?? 'campaign_not_found',
                    'message' => $result['message'] ?? 'Campaign not found.',
                ],
                sanitizedArguments: $validatedArguments,
                sanitizedResult: ['code' => $result['code'] ?? 'campaign_not_found'],
            );
        }

        $stats = $result['stats'];
        $context->recordCampaignReference((int) $stats['campaign_id']);

        return new ToolExecutionResult(
            toolName: $this->name(),
            status: AuditLogStatus::Success,
            summary: "Retrieved stats for '{$stats['campaign_name']}' ({$stats['successful_simulated_deliveries']}/{$stats['total_recipients']} delivered).",
            llmPayload: [
                'status' => 'ok',
                'stats' => $stats,
            ],
            artifact: [
                'type' => 'campaign_stats',
                'data' => $stats,
            ],
            sanitizedArguments: $validatedArguments,
            sanitizedResult: [
                'status' => 'ok',
                'campaign_id' => $stats['campaign_id'],
                'total_recipients' => $stats['total_recipients'],
                'successful_simulated_deliveries' => $stats['successful_simulated_deliveries'],
            ],
        );
    }
}
