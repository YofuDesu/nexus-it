<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TicketManagementOptionsController extends Controller
{
    public function __invoke(Ticket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless(Gate::any(['assign', 'updateStatus', 'updatePriority'], $ticket), 403);

        $canAssign = Gate::allows('assign', $ticket)
            && $ticket->status !== TicketStatus::Closed;

        $canPrioritize = Gate::allows('updatePriority', $ticket)
            && ! in_array($ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true);

        $technicians = $canAssign
            ? User::query()
                ->whereHas('role', fn ($query) => $query->where('slug', 'technician'))
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name'])
                ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            : [];

        $statuses = Gate::allows('updateStatus', $ticket)
            ? collect(TicketStatus::cases())
                ->filter(fn (TicketStatus $status) => $ticket->status->canTransitionTo($status))
                ->pluck('value')->values()
            : [];

        return response()->json([
            'data' => [
                'can_assign' => $canAssign,
                'technicians' => $technicians,
                'statuses' => $statuses,
                'priorities' => $canPrioritize ? array_column(TicketPriority::cases(), 'value') : [],
            ],
        ]);
    }
}
