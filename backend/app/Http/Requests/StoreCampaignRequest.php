<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:5000'],
            'recipient_ids' => ['nullable', 'array', 'min:1'],
            'recipient_ids.*' => ['integer', 'min:1'],
            'recipient_filters' => ['nullable', 'array'],
            'recipient_filters.search' => ['nullable', 'string', 'max:120'],
            'recipient_filters.event_id' => ['nullable', 'integer', 'min:1'],
            'recipient_filters.event_title' => ['nullable', 'string', 'max:150'],
            'recipient_filters.event_date_from' => ['nullable', 'date_format:Y-m-d'],
            'recipient_filters.event_date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:recipient_filters.event_date_from'],
            'recipient_filters.attendance_status' => ['nullable', 'in:attended,not_attended,any'],
            'recipient_filters.review_status' => ['nullable', 'in:reviewed,not_reviewed,any'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('recipient_ids') && ! $this->filled('recipient_filters')) {
                $validator->errors()->add(
                    'recipient_ids',
                    'Either recipient_ids or recipient_filters must be provided.',
                );
            }
        });
    }
}
