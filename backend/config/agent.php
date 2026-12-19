<?php

return [
    'max_iterations' => (int) env('AGENT_MAX_ITERATIONS', 6),

    'max_tool_calls' => (int) env('AGENT_MAX_TOOL_CALLS', 10),

    'max_message_length' => (int) env('AGENT_MAX_MESSAGE_LENGTH', 4000),

    'max_tool_result_bytes' => (int) env('AGENT_MAX_TOOL_RESULT_BYTES', 16384),

    'max_history_messages' => (int) env('AGENT_MAX_HISTORY_MESSAGES', 24),

    'execution_timeout_seconds' => (int) env('AGENT_EXECUTION_TIMEOUT_SECONDS', 60),
];
