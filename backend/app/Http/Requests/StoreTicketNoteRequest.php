<?php

namespace App\Http\Requests;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;

class StoreTicketNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ticket = $this->route('ticket');

        return $ticket instanceof Ticket
            && ($this->user()?->can('createInternalNote', $ticket) ?? false);
    }

    public function rules(): array
    {
        return [
            'body' => [
                'bail',
                'required',
                'string',
                'max:5000',
            ],

            'ticket_id' => ['missing'],
            'user_id' => ['missing'],
            'is_internal' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'body.required' => 'Please enter an internal note.',
            'body.max' => 'Internal notes cannot exceed 5,000 characters.',
        ];
    }
}
