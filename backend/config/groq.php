<?php

return [
    'api_key' => env('GROQ_API_KEY'),

    'base_url' => env('GROQ_BASE_URL', 'https://api.groq.com/openai/v1'),

    /*
    |--------------------------------------------------------------------------
    | Default Model
    |--------------------------------------------------------------------------
    | Must be a currently supported Groq model with native function calling
    | (e.g., llama-3.3-70b-versatile).
    */
    'model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),

    'timeout' => (int) env('GROQ_TIMEOUT', 30),

    'connect_timeout' => (int) env('GROQ_CONNECT_TIMEOUT', 10),

    'temperature' => (float) env('GROQ_TEMPERATURE', 0.2),

    'max_completion_tokens' => (int) env('GROQ_MAX_COMPLETION_TOKENS', 1024),

    /*
    |--------------------------------------------------------------------------
    | Bounded Transient Retries
    |--------------------------------------------------------------------------
    | Retries apply only to transient failures (429, 5xx, connection/timeout).
    | Note: Retried requests may consume additional tokens and provider quota.
    */
    'max_retries' => (int) env('GROQ_MAX_RETRIES', 2),

    'max_retry_delay_seconds' => 3,
];
