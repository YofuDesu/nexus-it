<?php

namespace App\Http\Resources;

use App\Enums\TicketActivityEvent;
use App\Models\Ticket;
use App\Models\TicketActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TicketActivity
 */
class TicketActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        $ticket = $request->route('ticket');
        $isStaff = $ticket instanceof Ticket
            && $this->ticket_id === $ticket->id
            && $user->can('viewStaffHistory', $ticket);

        $isActor = $this->actor_id === $user->id;

        return [
            'id' => $this->id,

            'event' => $this->event->value,

            'label' => $this->event->label(),

            'description' => $this->description(),

            'old_value' => $this->old_value,

            'new_value' => $this->new_value,

            'actor' => $isStaff
                ? [
                    'id' => $this->actor->id,
                    'name' => $this->actor->name,
                ]
                : [
                    'name' => $isActor ? 'You' : 'IT Support',
                ],

            'created_at' => $this->created_at,
        ];
    }

    private function description(): string
    {
        return match ($this->event) {
            TicketActivityEvent::Created =>
                'Ticket created.',

            TicketActivityEvent::AssignmentChanged =>
                $this->assignmentDescription(),

            TicketActivityEvent::StatusChanged =>
                sprintf(
                    'Status changed from %s to %s.',
                    $this->formatValue($this->old_value),
                    $this->formatValue($this->new_value),
                ),

            TicketActivityEvent::PriorityChanged =>
                sprintf(
                    'Priority changed from %s to %s.',
                    $this->formatValue($this->old_value),
                    $this->formatValue($this->new_value),
                ),
        };
    }

    private function assignmentDescription(): string
    {
        if ($this->new_value === null) {
            return 'Technician unassigned.';
        }

        if ($this->old_value === null) {
            return 'Technician assigned.';
        }

        return 'Ticket reassigned to another technician.';
    }

    private function formatValue(?string $value): string
    {
        if ($value === null) {
            return 'None';
        }

        return ucwords(str_replace('_', ' ', $value));
    }
}