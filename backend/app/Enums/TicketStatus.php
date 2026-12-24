<?php

namespace App\Enums;

enum TicketStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Pending = 'pending';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Open => [
                self::InProgress,
            ],

            self::InProgress => [
                self::Pending,
                self::Resolved,
            ],

            self::Pending => [
                self::InProgress,
            ],

            self::Resolved => [
                self::Closed,
                self::InProgress,
            ],

            self::Closed => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array(
            $status,
            $this->allowedTransitions(),
            true
        );
    }
}
