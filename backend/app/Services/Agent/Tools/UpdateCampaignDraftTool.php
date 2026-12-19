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

class UpdateCampaignDraftTool implements ToolInterface
{
    public function __construct(
        private readonly CampaignService $campaignService,
        private readonly CampaignApprovalService $campaignApprovalService,
    ) {
    }

    public function name(): string
    {
        return 'update_campaign_draft';
    }

    public function description(): string
    {
        return 'Update an existing draft campaign (name, subject, message, or recipients). Only draft campaigns can be modified; approved or sent campaigns cannot be edited.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'campaign_id' => [
                    'type' => 'integer',
                    'description' => 'ID of the draft campaign to update.',
                ],
                'name' => [
                    'type' => 'string',
                    'description' => 'Updated campaign name.',
                ],
                'subject' => [
                    'type' => 'string',
                    'description' => 'Updated email subject.',
                ],
                'message' => [
                    'type' => 'string',
                    'description' => 'Updated message body.',
                ],
                'selection_ref' => [
                    'type' => 'string',
                    'description' => 'Optional selection_ref from search_participants to replace recipients.',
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
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'subject' => ['sometimes', 'required', 'string', 'max:200'],
            'message' => ['sometimes', 'required', 'string', 'max:5000'],
            'selection_ref' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }

    public function isWriteOperation(): bool
    {
        return true;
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
                sanitizedArguments: $this->sanitizeArgs($validatedArguments),
                sanitizedResult: ['code' => 'campaign_not_found'],
            );
        }

        Gate::forUser($context->admin)->authorize('update', $campaign);

        $input = array_intersect_key($validatedArguments, array_flip(['name', 'subject', 'message']));

        if (! empty($validatedArguments['selection_ref'])) {
            $selection = $context->getSelection((string) $validatedArguments['selection_ref']);
            if ($selection === null || $selection['participant_ids'] === []) {
                return new ToolExecutionResult(
                    toolName: $this->name(),
                    status: AuditLogStatus::Rejected,
                    summary: 'Invalid selection reference for draft update.',
                    llmPayload: [
                        'status' => 'rejected',
                        'code' => 'invalid_selection_ref',
                        'message' => 'The provided selection_ref was not found in this conversation.',
                    ],
                    sanitizedArguments: $this->sanitizeArgs($validatedArguments),
                    sanitizedResult: ['code' => 'invalid_selection_ref'],
                );
            }
            $input['recipient_ids'] = $selection['participant_ids'];
        }

        if ($input === []) {
            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Rejected,
                summary: 'No fields provided to update.',
                llmPayload: [
                    'status' => 'rejected',
                    'code' => 'validation_failed',
                    'message' => 'Provide at least one field (name, subject, message, or selection_ref) to update.',
                ],
                sanitizedArguments: $this->sanitizeArgs($validatedArguments),
                sanitizedResult: ['code' => 'validation_failed'],
            );
        }

        $result = $this->campaignService->updateDraft($context->brandId, $campaignId, $input);

        if ($result['status'] !== 'ok') {
            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Failed,
                summary: $result['message'] ?? 'Campaign update failed.',
                llmPayload: [
                    'status' => 'error',
                    'code' => $result['code'] ?? 'update_failed',
                    'message' => $result['message'] ?? 'Unable to update campaign.',
                ],
                sanitizedArguments: $this->sanitizeArgs($validatedArguments),
                sanitizedResult: ['code' => $result['code'] ?? 'update_failed'],
            );
        }

        $context->recordCampaignReference($campaignId);

        /** @var Campaign $updated */
        $updated = $result['campaign'];
        $revision = $this->campaignApprovalService->computeRevision($updated);

        return new ToolExecutionResult(
            toolName: $this->name(),
            status: AuditLogStatus::Success,
            summary: "Updated draft '{$updated->name}'.",
            llmPayload: [
                'status' => 'ok',
                'campaign_id' => $updated->id,
                'name' => $updated->name,
                'subject' => $updated->subject,
                'message' => $updated->message,
                'campaign_status' => $updated->status->value,
                'recipient_count' => $updated->campaign_recipients_count,
                'revision' => $revision,
                'approval_required' => true,
            ],
            artifact: [
                'type' => 'campaign_draft',
                'data' => [
                    'campaign_id' => $updated->id,
                    'name' => $updated->name,
                    'subject' => $updated->subject,
                    'message' => $updated->message,
                    'status' => $updated->status->value,
                    'recipient_count' => $updated->campaign_recipients_count,
                    'revision' => $revision,
                    'approval_required' => true,
                ],
            ],
            sanitizedArguments: $this->sanitizeArgs($validatedArguments),
            sanitizedResult: [
                'status' => 'ok',
                'campaign_id' => $updated->id,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function sanitizeArgs(array $args): array
    {
        $copy = $args;
        if (isset($copy['message']) && is_string($copy['message'])) {
            $copy['message'] = mb_substr($copy['message'], 0, 200);
        }

        return $copy;
    }
}
