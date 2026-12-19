<?php

namespace App\Services\Llm;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;

class GroqClient implements LlmClientInterface
{
    private const ALLOWED_ROLES = ['system', 'user', 'assistant', 'tool'];

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  string|array<string, mixed>|null  $toolChoice
     * @param  array<string, mixed>  $options
     */
    public function chat(
        array $messages,
        array $tools = [],
        string|array|null $toolChoice = null,
        array $options = [],
    ): LlmResponse {
        $apiKey = trim((string) config('groq.api_key', ''));
        $baseUrl = rtrim(trim((string) config('groq.base_url', '')), '/');
        $model = trim((string) ($options['model'] ?? config('groq.model', '')));

        if ($apiKey === '' || $baseUrl === '' || $model === '') {
            throw new LlmException(
                category: 'missing_configuration',
                message: 'Groq API configuration is incomplete. Ensure GROQ_API_KEY, GROQ_BASE_URL, and GROQ_MODEL are configured.',
            );
        }

        $this->validateMessages($messages);

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => (float) ($options['temperature'] ?? config('groq.temperature', 0.2)),
            'max_completion_tokens' => (int) ($options['max_completion_tokens'] ?? config('groq.max_completion_tokens', 1024)),
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = $toolChoice ?? 'auto';
        } elseif ($toolChoice !== null) {
            $payload['tool_choice'] = $toolChoice;
        }

        $timeout = (int) ($options['timeout'] ?? config('groq.timeout', 30));
        $connectTimeout = (int) ($options['connect_timeout'] ?? config('groq.connect_timeout', 10));
        $maxRetries = max(0, (int) ($options['max_retries'] ?? config('groq.max_retries', 2)));
        $maxRetryDelay = max(1, (int) config('groq.max_retry_delay_seconds', 3));

        $endpoint = "{$baseUrl}/chat/completions";
        $attempt = 0;

        while (true) {
            $attempt++;
            $startedAt = microtime(true);

            try {
                $response = Http::withToken($apiKey)
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout($connectTimeout)
                    ->timeout($timeout)
                    ->post($endpoint, $payload);

                $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

                if ($response->successful()) {
                    $normalized = $this->normalizeResponse($response);

                    Log::info('Groq chat completion succeeded', [
                        'duration_ms' => $durationMs,
                        'model' => $normalized->model ?? $model,
                        'http_status' => $response->status(),
                        'prompt_tokens' => $normalized->promptTokens,
                        'completion_tokens' => $normalized->completionTokens,
                        'total_tokens' => $normalized->totalTokens,
                        'provider_request_id' => $normalized->providerResponseId,
                    ]);

                    return $normalized;
                }

                $status = $response->status();
                $category = $this->categorizeHttpError($status);

                Log::warning('Groq chat completion HTTP error', [
                    'duration_ms' => $durationMs,
                    'model' => $model,
                    'http_status' => $status,
                    'error_category' => $category,
                    'attempt' => $attempt,
                ]);

                if ($this->shouldRetryHttpStatus($status) && $attempt <= $maxRetries) {
                    $this->sleepBeforeRetry($response, $attempt, $maxRetryDelay);
                    continue;
                }

                throw new LlmException(
                    category: $category,
                    message: $this->safeErrorMessage($category, $status),
                    httpStatus: $status,
                );
            } catch (ConnectionException $e) {
                $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
                $isTimeout = str_contains(strtolower($e->getMessage()), 'timed out')
                    || str_contains(strtolower($e->getMessage()), 'timeout');
                $category = $isTimeout ? 'timeout' : 'connection_error';

                Log::warning('Groq chat completion connection failure', [
                    'duration_ms' => $durationMs,
                    'model' => $model,
                    'error_category' => $category,
                    'attempt' => $attempt,
                ]);

                if ($attempt <= $maxRetries) {
                    usleep(200_000 * $attempt);
                    continue;
                }

                throw new LlmException(
                    category: $category,
                    message: $isTimeout
                        ? 'The AI provider request timed out. Please try again.'
                        : 'Unable to reach the AI provider. Please try again.',
                    previous: $e,
                );
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     */
    private function validateMessages(array $messages): void
    {
        if ($messages === []) {
            throw new LlmException('validation_error', 'Conversation messages cannot be empty.');
        }

        foreach ($messages as $index => $message) {
            $role = $message['role'] ?? null;

            if (! is_string($role) || ! in_array($role, self::ALLOWED_ROLES, true)) {
                throw new LlmException(
                    'validation_error',
                    "Invalid message role at index {$index}.",
                );
            }

            if ($role === 'tool' && empty($message['tool_call_id'])) {
                throw new LlmException(
                    'validation_error',
                    "Tool result message at index {$index} must include tool_call_id.",
                );
            }

            $hasContent = array_key_exists('content', $message);
            $hasToolCalls = $role === 'assistant' && ! empty($message['tool_calls']) && is_array($message['tool_calls']);

            if (! $hasContent && ! $hasToolCalls) {
                throw new LlmException(
                    'validation_error',
                    "Message at index {$index} must include content or tool_calls.",
                );
            }
        }
    }

    private function normalizeResponse(Response $response): LlmResponse
    {
        $data = $response->json();

        if (! is_array($data) || ! isset($data['choices'][0]['message']) || ! is_array($data['choices'][0]['message'])) {
            throw new LlmException(
                category: 'invalid_response',
                message: 'The AI provider returned an unexpected response structure.',
                httpStatus: $response->status(),
            );
        }

        $choice = $data['choices'][0];
        $message = $choice['message'];

        $content = isset($message['content']) && is_string($message['content'])
            ? $message['content']
            : null;

        $toolCalls = [];
        if (isset($message['tool_calls']) && is_array($message['tool_calls'])) {
            foreach ($message['tool_calls'] as $rawCall) {
                if (! is_array($rawCall) || ! isset($rawCall['function']) || ! is_array($rawCall['function'])) {
                    continue;
                }

                $callId = (string) ($rawCall['id'] ?? '');
                $functionName = (string) ($rawCall['function']['name'] ?? '');
                $rawArguments = $rawCall['function']['arguments'] ?? '{}';
                $rawArgumentsString = is_string($rawArguments) ? $rawArguments : json_encode($rawArguments);

                [$parsedArgs, $malformed, $argError] = $this->parseToolArguments($rawArguments);

                $toolCalls[] = new LlmToolCall(
                    id: $callId,
                    name: $functionName,
                    arguments: $parsedArgs,
                    rawArguments: (string) $rawArgumentsString,
                    malformedArguments: $malformed,
                    argumentError: $argError,
                );
            }
        }

        $usage = isset($data['usage']) && is_array($data['usage']) ? $data['usage'] : [];

        return new LlmResponse(
            content: $content,
            toolCalls: $toolCalls,
            finishReason: isset($choice['finish_reason']) ? (string) $choice['finish_reason'] : null,
            model: isset($data['model']) ? (string) $data['model'] : null,
            promptTokens: isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null,
            completionTokens: isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null,
            totalTokens: isset($usage['total_tokens']) ? (int) $usage['total_tokens'] : null,
            providerResponseId: isset($data['id']) ? (string) $data['id'] : null,
        );
    }

    /**
     * @return array{0: array<string, mixed>, 1: bool, 2: ?string}
     */
    private function parseToolArguments(mixed $rawArguments): array
    {
        if (is_array($rawArguments)) {
            return [$rawArguments, false, null];
        }

        if (! is_string($rawArguments)) {
            return [[], true, 'Tool arguments must be a JSON string or object.'];
        }

        $trimmed = trim($rawArguments);
        if ($trimmed === '') {
            return [[], false, null];
        }

        try {
            $decoded = json_decode($trimmed, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [[], true, 'Malformed JSON in tool arguments.'];
        }

        if (! is_array($decoded)) {
            return [[], true, 'Decoded tool arguments must be a JSON object.'];
        }

        return [$decoded, false, null];
    }

    private function categorizeHttpError(int $status): string
    {
        return match (true) {
            $status === 400 => 'validation_error',
            $status === 401 => 'authentication_error',
            $status === 403 => 'permission_error',
            $status === 404 => 'model_unavailable',
            $status === 429 => 'rate_limited',
            $status >= 500 => 'provider_error',
            default => 'provider_error',
        };
    }

    private function shouldRetryHttpStatus(int $status): bool
    {
        return $status === 429 || $status >= 500;
    }

    private function sleepBeforeRetry(Response $response, int $attempt, int $maxDelaySeconds): void
    {
        $retryAfter = $response->header('Retry-After');
        if ($retryAfter !== '' && is_numeric($retryAfter)) {
            $seconds = min(max((int) $retryAfter, 1), $maxDelaySeconds);
            sleep($seconds);

            return;
        }

        usleep(250_000 * $attempt);
    }

    private function safeErrorMessage(string $category, int $status): string
    {
        return match ($category) {
            'authentication_error' => 'AI provider authentication failed. Please check server API credentials.',
            'permission_error' => 'AI provider access was denied.',
            'model_unavailable' => 'The configured AI model is unavailable or unsupported.',
            'validation_error' => 'The AI provider rejected the request payload.',
            'rate_limited' => 'The AI provider rate limit was exceeded. Please try again shortly.',
            default => "The AI provider encountered an error (HTTP {$status}).",
        };
    }
}
