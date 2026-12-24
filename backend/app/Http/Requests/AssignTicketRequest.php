<?php

namespace App\Http\Requests;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;

class AssignTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ticket = $this->route('ticket');

        return $ticket instanceof Ticket
            && ($this->user()?->can('assign', $ticket) ?? false);
    }

    public function rules(): array
    {
        return [
            'assigned_to' => [
                'bail',
                'present',
                'nullable',
                'integer',
                'min:1',
            ],

            'requester_id' => ['missing'],
            'status' => ['missing'],
            'priority' => ['missing'],
            'resolved_at' => ['missing'],
            'closed_at' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'assigned_to.present' => 'The assignment field is required.',
            'assigned_to.integer' => 'The technician ID must be an integer.',
            'assigned_to.min' => 'Please select a valid technician.',
        ];
    }
}
