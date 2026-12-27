<?php

namespace App\Services;

use App\Enums\InboxEvent;
use App\Enums\TicketActivityEvent;
use App\Enums\TicketStatus;
use App\Models\InboxNotification;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketComment;
use App\Models\User;
use RuntimeException;

class TicketInbox
{
    public function activity(Ticket $ticket, TicketActivity $activity): void
    {
        $event = match ($activity->event) {
            TicketActivityEvent::Created => InboxEvent::Created,
            TicketActivityEvent::AssignmentChanged => InboxEvent::Assigned,
            TicketActivityEvent::PriorityChanged => InboxEvent::Priority,
            TicketActivityEvent::StatusChanged => InboxEvent::Status,
        };

        if ($event === InboxEvent::Assigned && $activity->old_value !== null) {
            // Never revive old notifications if the ticket is assigned back later.
            InboxNotification::query()->where('ticket_id', $ticket->id)
                ->where('recipient_id', (int) $activity->old_value)
                ->where('audience', 'technician')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        }

        $value = in_array($event, [InboxEvent::Status, InboxEvent::Priority], true)
            ? $activity->new_value : null;

        $this->deliver($ticket, $event, $activity->id, $activity->actor_id, $value);
    }

    public function comment(Ticket $ticket, TicketComment $comment): void
    {
        $this->deliver(
            $ticket,
            $comment->is_internal ? InboxEvent::Note : InboxEvent::Comment,
            $comment->id,
            $comment->user_id,
        );
    }

    private function deliver(
        Ticket $ticket,
        InboxEvent $event,
        int $sourceId,
        int $actorId,
        ?string $value = null,
    ): void {
        $admins = $event === InboxEvent::Created || $event === InboxEvent::Note
            || ($event === InboxEvent::Comment && $ticket->assigned_to === null)
            || ($event === InboxEvent::Status && $value === TicketStatus::Resolved->value);

        $ids = array_filter([$ticket->requester_id, $ticket->assigned_to]);
        $users = User::query()->with('role:id,slug')->where('id', '!=', $actorId)
            ->where(function ($query) use ($ids, $admins) {
                $query->whereIn('id', $ids);
                if ($admins) {
                    $query->orWhereHas('role', fn ($role) => $role->where('slug', 'administrator'));
                }
            })->get(['id', 'role_id']);

        $rows = [];
        foreach ($users as $user) {
            $role = $user->role?->slug;
            $send = match ($role) {
                'administrator' => $admins,
                'technician' => $ticket->assigned_to === $user->id && $event !== InboxEvent::Created,
                'requester' => $ticket->requester_id === $user->id
                    && in_array($event, [InboxEvent::Comment, InboxEvent::Priority, InboxEvent::Status], true),
                default => false,
            };
            if ($send) {
                $rows[] = [
                    'recipient_id' => $user->id,
                    'audience' => $role,
                    'ticket_id' => $ticket->id,
                    'event' => $event->value,
                    'source_id' => $sourceId,
                    'value' => $value,
                    'created_at' => now(),
                ];
            }
        }

        if ($rows && ! InboxNotification::query()->insert($rows)) {
            throw new RuntimeException('Unable to save ticket notifications.');
        }
    }
}
