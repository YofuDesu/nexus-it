<?php

namespace App\Queries;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class VisibleTickets
{
    public static function forUser(User $user): Builder
    {
        $query = Ticket::query();
        if ($user->can('viewAll', Ticket::class)) {
            return $query;
        }

        return match ($user->role?->slug) {
            'technician' => $query->where('assigned_to', $user->id),
            'requester' => $query->where('requester_id', $user->id),
            default => abort(403),
        };
    }
}
