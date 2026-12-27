<?php

namespace App\Enums;

enum InboxEvent: string
{
    case AccountPending = 'account_pending';
    case Created = 'ticket_created';
    case Assigned = 'ticket_assigned';
    case Status = 'status_changed';
    case Priority = 'priority_changed';
    case Comment = 'public_comment';
    case Note = 'internal_note';

    public function message(?int $ticket, ?string $value): string
    {
        $label = str_replace('_', ' ', (string) $value);

        return match ($this) {
            self::AccountPending => 'A new requester account needs your approval.',
            self::Created => "Ticket #{$ticket} needs triage.",
            self::Assigned => "Ticket #{$ticket} was assigned to you.",
            self::Status => "Ticket #{$ticket} changed status to {$label}.",
            self::Priority => "Ticket #{$ticket} changed priority to {$label}.",
            self::Comment => "New public comment on ticket #{$ticket}.",
            self::Note => "New internal note on ticket #{$ticket}.",
        };
    }
}
