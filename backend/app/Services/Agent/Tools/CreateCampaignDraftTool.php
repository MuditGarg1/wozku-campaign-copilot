<?php

namespace App\Services\Agent\Tools;

use App\Enums\AuditLogStatus;
use App\Models\Campaign;
use App\Services\Agent\ToolExecutionContext;
use App\Services\Agent\ToolExecutionResult;
use App\Services\Agent\ToolInterface;
use App\Services\CampaignApprovalService;
use App\Services\CampaignService;
use App\Support\DateRangeHelper;
use Illuminate\Support\Facades\Gate;

class CreateCampaignDraftTool implements ToolInterface
{
    public function __construct(
        private readonly CampaignService $campaignService,
        private readonly CampaignApprovalService $campaignApprovalService,
    ) {
    }

    public function name(): string
    {
        return 'create_campaign_draft';
    }

    public function description(): string
    {
        return 'Create a campaign draft in the database with name, subject, message, and exactly one recipient source (selection_ref from search_participants, explicit recipient_ids, or recipient_filters). Never approves or sends campaigns.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => [
                    'type' => 'string',
                    'description' => 'Internal campaign name.',
                ],
                'subject' => [
                    'type' => 'string',
                    'description' => 'Campaign email subject line.',
                ],
                'message' => [
                    'type' => 'string',
                    'description' => 'Campaign message body.',
                ],
                'selection_ref' => [
                    'type' => 'string',
                    'description' => 'Selection reference returned by search_participants in this request (e.g. sel_1).',
                ],
                'recipient_ids' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer'],
                    'description' => 'Explicit list of participant IDs belonging to the active brand.',
                ],
                'recipient_filters' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string'],
                        'event_id' => ['type' => 'integer'],
                        'event_title' => ['type' => 'string'],
                        'event_period' => ['type' => 'string', 'enum' => ['last_week']],
                        'event_date_from' => ['type' => 'string'],
                        'event_date_to' => ['type' => 'string'],
                        'attendance_status' => ['type' => 'string', 'enum' => ['attended', 'not_attended', 'any']],
                        'review_status' => ['type' => 'string', 'enum' => ['reviewed', 'not_reviewed', 'any']],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'required' => ['name', 'subject', 'message'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:5000'],
            'selection_ref' => ['nullable', 'string', 'max:40'],
            'recipient_ids' => ['nullable', 'array', 'min:1'],
            'recipient_ids.*' => ['integer', 'min:1'],
            'recipient_filters' => ['nullable', 'array'],
            'recipient_filters.search' => ['nullable', 'string', 'max:120'],
            'recipient_filters.event_id' => ['nullable', 'integer', 'min:1'],
            'recipient_filters.event_title' => ['nullable', 'string', 'max:150'],
            'recipient_filters.event_period' => ['nullable', 'in:last_week'],
            'recipient_filters.event_date_from' => ['nullable', 'date_format:Y-m-d'],
            'recipient_filters.event_date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:recipient_filters.event_date_from'],
            'recipient_filters.attendance_status' => ['nullable', 'in:attended,not_attended,any'],
            'recipient_filters.review_status' => ['nullable', 'in:reviewed,not_reviewed,any'],
        ];
    }

    public function isWriteOperation(): bool
    {
        return true;
    }

    public function execute(ToolExecutionContext $context, array $validatedArguments): ToolExecutionResult
    {
        Gate::forUser($context->admin)->authorize('create', Campaign::class);

        $sources = array_filter([
            'selection_ref' => ! empty($validatedArguments['selection_ref']),
            'recipient_ids' => ! empty($validatedArguments['recipient_ids']),
            'recipient_filters' => ! empty($validatedArguments['recipient_filters']),
        ]);

        if (count($sources) !== 1) {
            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Rejected,
                summary: 'Exactly one recipient selection source is required.',
                llmPayload: [
                    'status' => 'rejected',
                    'code' => 'invalid_recipient_source',
                    'message' => 'Provide exactly one of selection_ref, recipient_ids, or recipient_filters.',
                ],
                sanitizedArguments: $this->sanitizeArgs($validatedArguments),
                sanitizedResult: ['code' => 'invalid_recipient_source'],
            );
        }

        $fingerprint = hash('sha256', (string) json_encode($validatedArguments));
        if ($existing = $context->getRecordedWrite($fingerprint)) {
            return $existing;
        }

        $serviceInput = [
            'name' => $validatedArguments['name'],
            'subject' => $validatedArguments['subject'],
            'message' => $validatedArguments['message'],
        ];

        if (! empty($validatedArguments['selection_ref'])) {
            $selection = $context->getSelection((string) $validatedArguments['selection_ref']);
            if ($selection === null || $selection['participant_ids'] === []) {
                return new ToolExecutionResult(
                    toolName: $this->name(),
                    status: AuditLogStatus::Rejected,
                    summary: 'Invalid or empty recipient selection reference.',
                    llmPayload: [
                        'status' => 'rejected',
                        'code' => 'invalid_selection_ref',
                        'message' => 'The provided selection_ref was not found or contains no participants.',
                    ],
                    sanitizedArguments: $this->sanitizeArgs($validatedArguments),
                    sanitizedResult: ['code' => 'invalid_selection_ref'],
                );
            }

            $serviceInput['recipient_ids'] = $selection['participant_ids'];
        } elseif (! empty($validatedArguments['recipient_ids'])) {
            $serviceInput['recipient_ids'] = $validatedArguments['recipient_ids'];
        } else {
            $filters = $validatedArguments['recipient_filters'];
            if (($filters['event_period'] ?? null) === 'last_week') {
                $week = DateRangeHelper::previousCalendarWeek();
                $filters['event_date_from'] = $filters['event_date_from'] ?? $week['from'];
                $filters['event_date_to'] = $filters['event_date_to'] ?? $week['to'];
            }
            unset($filters['event_period']);
            $serviceInput['recipient_filters'] = $filters;
        }

        $result = $this->campaignService->createDraft($context->brandId, $context->admin, $serviceInput);

        if ($result['status'] !== 'ok') {
            $isAmbiguous = ($result['code'] ?? '') === 'ambiguous_event';

            return new ToolExecutionResult(
                toolName: $this->name(),
                status: $isAmbiguous ? AuditLogStatus::Rejected : AuditLogStatus::Failed,
                summary: $result['message'] ?? 'Campaign draft creation failed.',
                llmPayload: array_filter([
                    'status' => $isAmbiguous ? 'clarification_required' : 'error',
                    'code' => $result['code'] ?? 'draft_creation_failed',
                    'message' => $result['message'] ?? 'Unable to create campaign draft.',
                    'candidates' => $result['candidates'] ?? null,
                ]),
                artifact: $isAmbiguous ? [
                    'type' => 'clarification',
                    'data' => [
                        'message' => $result['message'],
                        'options' => $result['candidates'] ?? [],
                    ],
                ] : null,
                sanitizedArguments: $this->sanitizeArgs($validatedArguments),
                sanitizedResult: ['code' => $result['code'] ?? 'draft_creation_failed'],
            );
        }

        $previewForLlm = array_map(fn (array $p): array => [
            'id' => $p['id'],
            'name' => $p['name'],
        ], $result['recipient_preview']);

        $context->recordCampaignReference((int) $result['campaign_id']);
        $revision = $this->campaignApprovalService->computeRevision($result['campaign']);

        $toolResult = new ToolExecutionResult(
            toolName: $this->name(),
            status: AuditLogStatus::Success,
            summary: "Created campaign draft '{$result['name']}' with {$result['recipient_count']} recipients.",
            llmPayload: [
                'status' => 'ok',
                'campaign_id' => $result['campaign_id'],
                'name' => $result['name'],
                'subject' => $result['subject'],
                'message' => $result['message'],
                'campaign_status' => $result['campaign_status'],
                'recipient_count' => $result['recipient_count'],
                'recipient_preview' => $previewForLlm,
                'revision' => $revision,
                'approval_required' => true,
            ],
            artifact: [
                'type' => 'campaign_draft',
                'data' => [
                    'campaign_id' => $result['campaign_id'],
                    'name' => $result['name'],
                    'subject' => $result['subject'],
                    'message' => $result['message'],
                    'status' => $result['campaign_status'],
                    'recipient_count' => $result['recipient_count'],
                    'recipient_preview' => $result['recipient_preview'],
                    'revision' => $revision,
                    'approval_required' => true,
                ],
            ],
            sanitizedArguments: $this->sanitizeArgs($validatedArguments),
            sanitizedResult: [
                'status' => 'ok',
                'campaign_id' => $result['campaign_id'],
                'recipient_count' => $result['recipient_count'],
            ],
        );

        $context->recordWrite($fingerprint, $toolResult);

        return $toolResult;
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
