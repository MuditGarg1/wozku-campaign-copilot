<?php

namespace App\Services\Agent;

use App\Models\User;

class ToolExecutionContext
{
    private int $selectionCounter = 0;

    /** @var array<string, array{participant_ids: array<int, int>, filters: array<string, mixed>, resolved_event: ?array<string, mixed>}> */
    private array $selections = [];

    /** @var array<int, int> */
    private array $campaignIds = [];

    private ?int $latestCampaignId = null;

    private ?string $latestSelectionRef = null;

    /** @var array<string, ToolExecutionResult> */
    private array $executedWrites = [];

    /**
     * @param  array<string, mixed>  $persistedContext
     */
    public function __construct(
        public readonly User $admin,
        public readonly int $brandId,
        public readonly string $brandName,
        public readonly string $requestId,
        array $persistedContext = [],
        public readonly ?int $conversationId = null,
    ) {
        if (isset($persistedContext['selections']) && is_array($persistedContext['selections'])) {
            $this->selections = $persistedContext['selections'];
            $this->selectionCounter = count($this->selections);
        }

        if (isset($persistedContext['campaign_ids']) && is_array($persistedContext['campaign_ids'])) {
            $this->campaignIds = array_values(array_unique(array_map('intval', $persistedContext['campaign_ids'])));
        }

        if (isset($persistedContext['latest_campaign_id']) && is_numeric($persistedContext['latest_campaign_id'])) {
            $this->latestCampaignId = (int) $persistedContext['latest_campaign_id'];
        }

        if (isset($persistedContext['latest_selection_ref']) && is_string($persistedContext['latest_selection_ref'])) {
            $this->latestSelectionRef = $persistedContext['latest_selection_ref'];
        }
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

        while (isset($this->selections[$ref])) {
            $this->selectionCounter++;
            $ref = 'sel_'.$this->selectionCounter;
        }

        $this->selections[$ref] = [
            'participant_ids' => array_values(array_unique(array_map('intval', $participantIds))),
            'filters' => $filters,
            'resolved_event' => $resolvedEvent,
        ];
        $this->latestSelectionRef = $ref;

        return $ref;
    }

    /**
     * @return ?array{participant_ids: array<int, int>, filters: array<string, mixed>, resolved_event: ?array<string, mixed>}
     */
    public function getSelection(string $ref): ?array
    {
        return $this->selections[$ref] ?? null;
    }

    public function latestSelectionRef(): ?string
    {
        return $this->latestSelectionRef;
    }

    public function recordCampaignReference(int $campaignId): void
    {
        if (! in_array($campaignId, $this->campaignIds, true)) {
            $this->campaignIds[] = $campaignId;
        }
        $this->latestCampaignId = $campaignId;
    }

    public function latestCampaignId(): ?int
    {
        return $this->latestCampaignId;
    }

    /**
     * @return array<int, int>
     */
    public function referencedCampaignIds(): array
    {
        return $this->campaignIds;
    }

    public function getRecordedWrite(string $fingerprint): ?ToolExecutionResult
    {
        return $this->executedWrites[$fingerprint] ?? null;
    }

    public function recordWrite(string $fingerprint, ToolExecutionResult $result): void
    {
        $this->executedWrites[$fingerprint] = $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function exportContext(): array
    {
        // Keep only the last 5 selections in persisted conversation context to bound JSON size
        $selections = count($this->selections) > 5
            ? array_slice($this->selections, -5, null, true)
            : $this->selections;

        return [
            'selections' => $selections,
            'latest_selection_ref' => $this->latestSelectionRef,
            'campaign_ids' => array_slice($this->campaignIds, -10),
            'latest_campaign_id' => $this->latestCampaignId,
        ];
    }
}
