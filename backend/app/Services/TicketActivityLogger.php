<?php

namespace App\Services;

use App\Enums\TicketActivityEvent;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use RuntimeException;

class TicketActivityLogger
{
    public function __construct(private readonly TicketInbox $inbox) {}

    public function created(Ticket $ticket, User $actor): void
    {
        $this->record(
            ticket: $ticket,
            actor: $actor,
            event: TicketActivityEvent::Created,
            oldValue: null,
            newValue: $ticket->status->value,
        );
    }

    public function assignmentChanged(
        Ticket $ticket,
        User $actor,
        ?int $previousTechnicianId,
    ): void {
        $currentTechnicianId = $ticket->assigned_to;

        $this->record(
            ticket: $ticket,
            actor: $actor,
            event: TicketActivityEvent::AssignmentChanged,
            oldValue: $previousTechnicianId === null
                ? null
                : (string) $previousTechnicianId,
            newValue: $currentTechnicianId === null
                ? null
                : (string) $currentTechnicianId,
        );
    }

    public function statusChanged(
        Ticket $ticket,
        User $actor,
        TicketStatus $previousStatus,
    ): void {
        $this->record(
            ticket: $ticket,
            actor: $actor,
            event: TicketActivityEvent::StatusChanged,
            oldValue: $previousStatus->value,
            newValue: $ticket->status->value,
        );
    }

    public function priorityChanged(
        Ticket $ticket,
        User $actor,
        TicketPriority $previousPriority,
    ): void {
        $this->record(
            ticket: $ticket,
            actor: $actor,
            event: TicketActivityEvent::PriorityChanged,
            oldValue: $previousPriority->value,
            newValue: $ticket->priority->value,
        );
    }

    private function record(
        Ticket $ticket,
        User $actor,
        TicketActivityEvent $event,
        ?string $oldValue,
        ?string $newValue,
    ): void {
        if ($oldValue === $newValue) {
            return;
        }

        $activity = new TicketActivity([
            'event' => $event,
            'old_value' => $oldValue,
            'new_value' => $newValue,
        ]);

        $activity->ticket()->associate($ticket);
        $activity->actor()->associate($actor);

        if (! $activity->save()) {
            throw new RuntimeException(
                'Unable to save the ticket activity.'
            );
        }

        $this->inbox->activity($ticket, $activity);
    }
}