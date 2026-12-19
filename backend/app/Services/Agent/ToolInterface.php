<?php

namespace App\Services\Agent;

interface ToolInterface
{
    public function name(): string;

    public function description(): string;

    /**
     * JSON Schema for Groq native function calling parameters.
     *
     * @return array<string, mixed>
     */
    public function parametersSchema(): array;

    /**
     * Laravel validation rules for tool arguments.
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    public function isWriteOperation(): bool;

    /**
     * Execute the validated tool within a trusted tenant context.
     *
     * @param  array<string, mixed>  $validatedArguments
     */
    public function execute(ToolExecutionContext $context, array $validatedArguments): ToolExecutionResult;
}
