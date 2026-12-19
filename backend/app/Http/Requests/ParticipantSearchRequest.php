<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ParticipantSearchRequest extends FormRequest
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
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'event_id' => ['nullable', 'integer', 'min:1'],
            'event_title' => ['nullable', 'string', 'max:150'],
            'event_date_from' => ['nullable', 'date_format:Y-m-d'],
            'event_date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:event_date_from'],
            'attendance_status' => ['nullable', 'in:attended,not_attended,any'],
            'review_status' => ['nullable', 'in:reviewed,not_reviewed,any'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $attendance = $this->input('attendance_status', 'any');
            $review = $this->input('review_status', 'any');

            $requiresEvent = ($attendance && $attendance !== 'any') || ($review && $review !== 'any');

            $hasEventFilter = $this->filled('event_id')
                || $this->filled('event_title')
                || $this->filled('event_date_from')
                || $this->filled('event_date_to');

            if ($requiresEvent && ! $hasEventFilter) {
                $validator->errors()->add(
                    'event_id',
                    'An event filter (event_id, event_title, or event date range) is required when filtering by attendance or review status.',
                );
            }
        });
    }
}
