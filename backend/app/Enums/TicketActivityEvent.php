<?php

namespace App\Enums;

enum TicketActivityEvent: string
{
    case Created = 'created';
    case AssignmentChanged = 'assignment_changed';
    case StatusChanged = 'status_changed';
    case PriorityChanged = 'priority_changed';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Ticket created',
            self::AssignmentChanged => 'Assignment changed',
            self::StatusChanged => 'Status changed',
            self::PriorityChanged => 'Priority changed',
        };
    }
}