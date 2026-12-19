<?php

namespace App\Services\Agent\Tools;

use App\Enums\AuditLogStatus;
use App\Models\Participant;
use App\Services\Agent\ToolExecutionContext;
use App\Services\Agent\ToolExecutionResult;
use App\Services\Agent\ToolInterface;
use App\Services\ParticipantSearchService;
use App\Support\DateRangeHelper;
use Illuminate\Support\Facades\Gate;

class SearchParticipantsTool implements ToolInterface
{
    private const PREVIEW_LIMIT = 10;

    public function __construct(
        private readonly ParticipantSearchService $participantSearchService,
    ) {
    }

    public function name(): string
    {
        return 'search_participants';
    }

    public function description(): string
    {
        return 'Search participants in the active brand by name/email, event ID or title, relative event period (last_week), date range, attendance status, and review status.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => [
                    'type' => 'string',
                    'description' => 'Optional participant name or email substring.',
                ],
                'event_id' => [
                    'type' => 'integer',
                    'description' => 'Exact event ID.',
                ],
                'event_title' => [
                    'type' => 'string',
                    'description' => 'Event title or partial title.',
                ],
                'event_period' => [
                    'type' => 'string',
                    'enum' => ['last_week'],
                    'description' => 'Relative event period. Use last_week for the previous Monday-to-Sunday calendar week.',
                ],
                'event_date_from' => [
                    'type' => 'string',
                    'description' => 'Start date (YYYY-MM-DD).',
                ],
                'event_date_to' => [
                    'type' => 'string',
                    'description' => 'End date (YYYY-MM-DD).',
                ],
                'attendance_status' => [
                    'type' => 'string',
                    'enum' => ['attended', 'not_attended', 'any'],
                    'description' => 'Filter by event attendance status.',
                ],
                'review_status' => [
                    'type' => 'string',
                    'enum' => ['reviewed', 'not_reviewed', 'any'],
                    'description' => 'Filter by event review submission status.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'event_id' => ['nullable', 'integer', 'min:1'],
            'event_title' => ['nullable', 'string', 'max:150'],
            'event_period' => ['nullable', 'in:last_week'],
            'event_date_from' => ['nullable', 'date_format:Y-m-d'],
            'event_date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:event_date_from'],
            'attendance_status' => ['nullable', 'in:attended,not_attended,any'],
            'review_status' => ['nullable', 'in:reviewed,not_reviewed,any'],
        ];
    }

    public function isWriteOperation(): bool
    {
        return false;
    }

    public function execute(ToolExecutionContext $context, array $validatedArguments): ToolExecutionResult
    {
        Gate::forUser($context->admin)->authorize('viewAny', Participant::class);

        $filters = $validatedArguments;
        if (($filters['event_period'] ?? null) === 'last_week') {
            $week = DateRangeHelper::previousCalendarWeek();
            $filters['event_date_from'] = $filters['event_date_from'] ?? $week['from'];
            $filters['event_date_to'] = $filters['event_date_to'] ?? $week['to'];
        }
        unset($filters['event_period']);

        $result = $this->participantSearchService->searchMatchingRecipients($context->brandId, $filters);

        if ($result['status'] === 'ambiguous_event') {
            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Success,
                summary: 'Event selection was ambiguous; clarification options returned.',
                llmPayload: [
                    'status' => 'clarification_required',
                    'code' => $result['code'],
                    'message' => $result['message'],
                    'candidates' => $result['candidates'],
                ],
                artifact: [
                    'type' => 'clarification',
                    'data' => [
                        'message' => $result['message'],
                        'options' => $result['candidates'],
                    ],
                ],
                sanitizedArguments: $validatedArguments,
                sanitizedResult: [
                    'status' => 'ambiguous_event',
                    'candidate_count' => count($result['candidates']),
                ],
            );
        }

        if ($result['status'] !== 'ok') {
            return new ToolExecutionResult(
                toolName: $this->name(),
                status: AuditLogStatus::Failed,
                summary: $result['message'] ?? 'Participant search could not be completed.',
                llmPayload: [
                    'status' => 'error',
                    'code' => $result['code'] ?? 'search_error',
                    'message' => $result['message'] ?? 'Participant search failed.',
                ],
                sanitizedArguments: $validatedArguments,
                sanitizedResult: [
                    'status' => $result['status'],
                    'code' => $result['code'] ?? 'search_error',
                ],
            );
        }

        $total = (int) $result['total'];
        $participantIds = $result['participant_ids'];
        $selectionRef = $total > 0
            ? $context->storeSelection($participantIds, $result['applied_filters'], $result['resolved_event'])
            : null;

        $previewForFrontend = array_slice($result['participants'], 0, self::PREVIEW_LIMIT);
        $previewForLlm = array_map(fn (array $p): array => [
            'id' => $p['id'],
            'name' => $p['name'],
        ], $previewForFrontend);

        return new ToolExecutionResult(
            toolName: $this->name(),
            status: AuditLogStatus::Success,
            summary: "Found {$total} matching ".($total === 1 ? 'participant' : 'participants').'.',
            llmPayload: array_filter([
                'status' => 'ok',
                'total' => $total,
                'selection_ref' => $selectionRef,
                'resolved_event' => $result['resolved_event'],
                'applied_filters' => $result['applied_filters'],
                'preview_count' => count($previewForLlm),
                'participant_preview' => $previewForLlm,
            ], fn ($v) => $v !== null),
            artifact: [
                'type' => 'participant_results',
                'data' => [
                    'total' => $total,
                    'resolved_event' => $result['resolved_event'],
                    'applied_filters' => $result['applied_filters'],
                    'preview' => $previewForFrontend,
                    'has_more' => $total > count($previewForFrontend),
                ],
            ],
            sanitizedArguments: $validatedArguments,
            sanitizedResult: [
                'status' => 'ok',
                'total' => $total,
                'resolved_event_id' => $result['resolved_event']['id'] ?? null,
            ],
        );
    }
}
