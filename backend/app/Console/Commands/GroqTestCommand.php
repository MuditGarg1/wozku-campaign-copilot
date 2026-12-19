<?php

namespace App\Console\Commands;

use App\Services\Llm\LlmClientInterface;
use App\Services\Llm\LlmException;
use Illuminate\Console\Command;

class GroqTestCommand extends Command
{
    protected $signature = 'groq:test {--tools : Include a harmless read-only sample tool definition to test native tool calling}';

    protected $description = 'Development command to test live Groq API connectivity (consumes API quota)';

    public function handle(LlmClientInterface $llmClient): int
    {
        $this->warn('Making a live request to the Groq API (this may consume provider quota).');

        if (trim((string) config('groq.api_key', '')) === '') {
            $this->error('GROQ_API_KEY is not configured in backend/.env.');

            return self::FAILURE;
        }

        $useTools = (bool) $this->option('tools');

        $messages = [
            ['role' => 'system', 'content' => 'You are a concise assistant.'],
            [
                'role' => 'user',
                'content' => $useTools
                    ? 'Call get_current_time with timezone UTC.'
                    : 'Reply with: Groq connectivity OK.',
            ],
        ];

        $tools = $useTools ? [[
            'type' => 'function',
            'function' => [
                'name' => 'get_current_time',
                'description' => 'Read-only sample tool that returns the current time for a timezone.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'timezone' => [
                            'type' => 'string',
                            'description' => 'IANA timezone name such as UTC',
                        ],
                    ],
                    'required' => ['timezone'],
                ],
            ],
        ]] : [];

        try {
            $response = $llmClient->chat(
                messages: $messages,
                tools: $tools,
                toolChoice: $useTools ? 'auto' : null,
                options: ['max_completion_tokens' => 128],
            );

            $this->info('Groq API connectivity succeeded.');
            $this->line('Model: '.($response->model ?? config('groq.model')));
            $this->line('Finish reason: '.($response->finishReason ?? 'n/a'));

            if ($response->content !== null && $response->content !== '') {
                $this->line('Assistant content: '.$response->content);
            }

            if ($response->hasToolCalls()) {
                $this->line('Tool calls received (not executed):');
                foreach ($response->toolCalls as $toolCall) {
                    $this->line(sprintf(
                        '  - %s (%s): %s',
                        $toolCall->name,
                        $toolCall->id,
                        json_encode($toolCall->arguments),
                    ));
                }
            }

            if ($response->totalTokens !== null) {
                $this->line(sprintf(
                    'Tokens: prompt=%d, completion=%d, total=%d',
                    $response->promptTokens ?? 0,
                    $response->completionTokens ?? 0,
                    $response->totalTokens,
                ));
            }

            return self::SUCCESS;
        } catch (LlmException $e) {
            $this->error("Groq request failed [{$e->category}]: {$e->getMessage()}");

            return self::FAILURE;
        }
    }
}
