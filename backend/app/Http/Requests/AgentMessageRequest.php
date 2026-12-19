<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AgentMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $maxLength = max(100, (int) config('agent.max_message_length', 4000));

        return [
            'message' => ['required', 'string', 'min:1', "max:{$maxLength}"],
            'conversation_id' => ['nullable', 'integer', 'min:1'],
            'client_message_id' => ['nullable', 'string', 'max:64'],
        ];
    }
}
