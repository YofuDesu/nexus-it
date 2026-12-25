<?php

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role?->slug, [
            'administrator',
            'technician',
            'requester',
        ], true);
    }

    public function viewAll(User $user): bool
    {
        return $this->isAdministrator($user);
    }

    public function view(User $user, Ticket $ticket): bool
    {
        return $this->viewStaffHistory($user, $ticket)
            || ($user->role?->slug === 'requester' && $ticket->requester_id === $user->id);
    }

    public function viewStaffHistory(User $user, Ticket $ticket): bool
    {
        return $this->isAdministrator($user) || $this->isAssignee($user, $ticket);
    }

    public function comment(User $user, Ticket $ticket): bool
    {
        return $this->view($user, $ticket);
    }

    public function viewInternalNotes(User $user, Ticket $ticket): bool
    {
        return $this->viewStaffHistory($user, $ticket);
    }

    public function createInternalNote(User $user, Ticket $ticket): bool
    {
        return $this->viewInternalNotes($user, $ticket);
    }

    public function create(User $user): bool
    {
        return $user->role?->slug === 'requester';
    }

    public function linkAssets(User $user, Ticket $ticket): bool
    {
        return $this->isAdministrator($user)
            || ($user->role?->slug === 'requester'
                && $ticket->requester_id === $user->id
                && $ticket->status === TicketStatus::Open);
    }

    public function unlinkAsset(User $user, Ticket $ticket): bool
    {
        return $this->isAdministrator($user);
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        return $this->isAdministrator($user);
    }

    public function updateStatus(User $user, Ticket $ticket): bool
    {
        return $this->isAdministrator($user) || $this->isAssignee($user, $ticket);
    }

    public function transition(User $user, Ticket $ticket, TicketStatus $next): bool
    {
        if (! $ticket->status->canTransitionTo($next)) {
            return false;
        }

        if ($ticket->status === TicketStatus::Resolved) {
            return $this->isAdministrator($user)
                && in_array($next, [TicketStatus::Closed, TicketStatus::InProgress], true);
        }

        return $this->isAssignee($user, $ticket)
            && in_array($next, [
                TicketStatus::InProgress,
                TicketStatus::Pending,
                TicketStatus::Resolved,
            ], true);
    }

    public function updatePriority(User $user, Ticket $ticket): bool
    {
        return $this->isAdministrator($user);
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return false;
    }

    private function isAdministrator(User $user): bool
    {
        return $user->role?->slug === 'administrator';
    }

    private function isAssignee(User $user, Ticket $ticket): bool
    {
        return $user->role?->slug === 'technician'
            && $ticket->assigned_to !== null
            && $ticket->assigned_to === $user->id;
    }
}
