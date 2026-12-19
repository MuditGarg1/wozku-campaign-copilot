<?php

namespace App\Services\Llm;

interface LlmClientInterface
{
    /**
     * Send a chat completion request with optional native tool definitions.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  string|array<string, mixed>|null  $toolChoice
     * @param  array<string, mixed>  $options
     *
     * @throws LlmException
     */
    public function chat(
        array $messages,
        array $tools = [],
        string|array|null $toolChoice = null,
        array $options = [],
    ): LlmResponse;
}
