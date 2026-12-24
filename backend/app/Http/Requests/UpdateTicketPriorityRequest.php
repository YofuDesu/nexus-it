<?php

namespace App\Http\Requests;

use App\Enums\TicketPriority;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketPriorityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ticket = $this->route('ticket');

        return $ticket instanceof Ticket
            && ($this->user()?->can('updatePriority', $ticket) ?? false);
    }

    public function rules(): array
    {
        return [
            'priority' => [
                'bail',
                'required',
                'string',
                Rule::enum(TicketPriority::class),
            ],

            'requester_id' => ['missing'],
            'assigned_to' => ['missing'],
            'status' => ['missing'],
            'resolved_at' => ['missing'],
            'closed_at' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'priority.required' => 'Please select a ticket priority.',
            'priority.enum' => 'The selected ticket priority is invalid.',
        ];
    }
}
