<?php

namespace App\Services\Llm;

readonly class LlmToolCall
{
    /**
     * @param  array<string, mixed>  $arguments
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $arguments,
        public string $rawArguments,
        public bool $malformedArguments = false,
        public ?string $argumentError = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'arguments' => $this->arguments,
            'malformed_arguments' => $this->malformedArguments,
            'argument_error' => $this->argumentError,
        ];
    }
}
