<?php

namespace App\Services\Agent;

use App\Models\User;

class ToolExecutionContext
{
    private int $selectionCounter = 0;

    /** @var array<string, array{participant_ids: array<int, int>, filters: array<string, mixed>, resolved_event: ?array<string, mixed>}> */
    private array $selections = [];

    /** @var array<string, ToolExecutionResult> */
    private array $executedWrites = [];

    public function __construct(
        public readonly User $admin,
        public readonly int $brandId,
        public readonly string $brandName,
        public readonly string $requestId,
    ) {
    }

    /**
     * @param  array<int, int>  $participantIds
     * @param  array<string, mixed>  $filters
     * @param  ?array<string, mixed>  $resolvedEvent
     */
    public function storeSelection(array $participantIds, array $filters = [], ?array $resolvedEvent = null): string
    {
        $this->selectionCounter++;
        $ref = 'sel_'.$this->selectionCounter;

        $this->selections[$ref] = [
            'participant_ids' => array_values(array_unique(array_map('intval', $participantIds))),
            'filters' => $filters,
            'resolved_event' => $resolvedEvent,
        ];

        return $ref;
    }

    /**
     * @return ?array{participant_ids: array<int, int>, filters: array<string, mixed>, resolved_event: ?array<string, mixed>}
     */
    public function getSelection(string $ref): ?array
    {
        return $this->selections[$ref] ?? null;
    }

    public function getRecordedWrite(string $fingerprint): ?ToolExecutionResult
    {
        return $this->executedWrites[$fingerprint] ?? null;
    }

    public function recordWrite(string $fingerprint, ToolExecutionResult $result): void
    {
        $this->executedWrites[$fingerprint] = $result;
    }
}
