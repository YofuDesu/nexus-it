<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Requests\UpdateTicketPriorityRequest;
use App\Models\Ticket;
use App\Services\TicketActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class UpdateTicketPriorityController extends Controller
{
    public function __construct(
        private readonly TicketActivityLogger $activityLogger,
    ) {}

    public function __invoke(
        UpdateTicketPriorityRequest $request,
        Ticket $ticket
    ): JsonResponse {
        $priority = TicketPriority::from(
            $request->validated()['priority']
        );

        $actor = $request->user();

        $ticket = DB::transaction(function () use (
            $ticket,
            $priority,
            $actor
        ) {
            $ticket = Ticket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            if (in_array($ticket->status, [
                TicketStatus::Resolved,
                TicketStatus::Closed,
            ], true)) {
                abort(
                    409,
                    'Cannot change the priority of a resolved or closed ticket.'
                );
            }

            $previousPriority = $ticket->priority;

            if ($previousPriority !== $priority) {
                $ticket->priority = $priority;
                $ticket->save();

                $this->activityLogger->priorityChanged(
                    $ticket,
                    $actor,
                    $previousPriority,
                );
            }

            return $ticket;
        });

        return response()->json([
            'message' => 'Ticket priority updated successfully.',

            'data' => [
                'id' => $ticket->id,
                'priority' => $ticket->priority->value,
                'status' => $ticket->status->value,
                'updated_at' => $ticket->updated_at,
            ],
        ]);
    }
}