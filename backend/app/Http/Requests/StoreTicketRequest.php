<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Models\Ticket;

class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Ticket::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'subject' => [
                'required',
                'string',
                'min:5',
                'max:255',
            ],

            'description' => [
                'required',
                'string',
                'min:10',
                'max:5000',
            ],

            'category_id' => [
                'bail',
                'required',
                'integer',
                Rule::exists('ticket_categories', 'id')
                    ->where('is_active', true),
            ],

            'requester_id' => ['missing'],
            'assigned_to' => ['missing'],
            'status' => ['missing'],
            'priority' => ['missing'],
            'resolved_at' => ['missing'],
            'closed_at' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'subject.required' => 'Please enter a ticket subject.',
            'subject.min' => 'The subject must contain at least 5 characters.',

            'description.required' => 'Please describe your IT issue.',
            'description.min' => 'The description must contain at least 10 characters.',

            'category_id.required' => 'Please select a ticket category.',
            'category_id.exists' => 'The selected category is unavailable.',
        ];
    }
}