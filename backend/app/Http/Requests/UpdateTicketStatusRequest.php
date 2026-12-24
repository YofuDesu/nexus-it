<?php

namespace App\Http\Requests;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ticket = $this->route('ticket');

        return $ticket instanceof Ticket
            && ($this->user()?->can('updateStatus', $ticket) ?? false);
    }

    public function rules(): array
    {
        return [
            'status' => [
                'bail',
                'required',
                'string',
                Rule::enum(TicketStatus::class),
            ],

            'requester_id' => ['missing'],
            'assigned_to' => ['missing'],
            'priority' => ['missing'],
            'resolved_at' => ['missing'],
            'closed_at' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'Please select a ticket status.',
            'status.enum' => 'The selected ticket status is invalid.',
        ];
    }
}
