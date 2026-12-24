<?php

namespace App\Policies;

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
        return $this->isStaff($user);
    }

    public function view(User $user, Ticket $ticket): bool
    {
        return $this->isStaff($user)
            || (
                $user->role?->slug === 'requester'
                && $ticket->requester_id === $user->id
            );
    }

    public function comment(User $user, Ticket $ticket): bool
    {
        return $this->view($user, $ticket);
    }

    public function viewInternalNotes(User $user, Ticket $ticket): bool
    {
        return $this->isStaff($user);
    }

    public function createInternalNote(User $user, Ticket $ticket): bool
    {
        return $this->isStaff($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        return $this->isStaff($user);
    }

    public function updateStatus(User $user, Ticket $ticket): bool
    {
        return $this->isStaff($user);
    }

    public function updatePriority(User $user, Ticket $ticket): bool
    {
        return $this->isStaff($user);
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return false;
    }

    private function isStaff(User $user): bool
    {
        return in_array($user->role?->slug, [
            'administrator',
            'technician',
        ], true);
    }
}
