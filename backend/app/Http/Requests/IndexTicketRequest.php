<?php

namespace App\Http\Requests;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Ticket::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => [
                'sometimes',
                'string',
                'max:100',
            ],

            'status' => [
                'sometimes',
                'string',
                Rule::enum(TicketStatus::class),
            ],

            'priority' => [
                'sometimes',
                'string',
                Rule::enum(TicketPriority::class),
            ],

            'category_id' => [
                'sometimes',
                'integer',
                'exists:ticket_categories,id',
            ],

            'page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:1000000',
            ],

            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:50',
            ],
        ];
    }
}