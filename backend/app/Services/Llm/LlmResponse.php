<?php

namespace App\Services\Llm;

readonly class LlmResponse
{
    /**
     * @param  array<int, LlmToolCall>  $toolCalls
     */
    public function __construct(
        public ?string $content,
        public array $toolCalls = [],
        public ?string $finishReason = null,
        public ?string $model = null,
        public ?int $promptTokens = null,
        public ?int $completionTokens = null,
        public ?int $totalTokens = null,
        public ?string $providerResponseId = null,
    ) {
    }

    public function hasToolCalls(): bool
    {
        return $this->toolCalls !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'content' => $this->content,
            'tool_calls' => array_map(fn (LlmToolCall $tc): array => $tc->toArray(), $this->toolCalls),
            'finish_reason' => $this->finishReason,
            'model' => $this->model,
            'usage' => [
                'prompt_tokens' => $this->promptTokens,
                'completion_tokens' => $this->completionTokens,
                'total_tokens' => $this->totalTokens,
            ],
            'provider_response_id' => $this->providerResponseId,
        ];
    }
}
