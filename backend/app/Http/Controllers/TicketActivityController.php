<?php

namespace App\Http\Controllers;

use App\Enums\TicketActivityEvent;
use App\Http\Requests\IndexTicketActivityRequest;
use App\Http\Resources\TicketActivityResource;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;

class TicketActivityController extends Controller
{
    public function index(
        IndexTicketActivityRequest $request,
        Ticket $ticket
    ): JsonResponse {
        $user = $request->user();

        $filters = $request->validated();

        $isStaff = $user->can('viewStaffHistory', $ticket);

        $query = $ticket->activities();

        if ($isStaff) {
            $query->with('actor:id,name');
        } else {
            $query->whereIn('event', [
                TicketActivityEvent::Created->value,
                TicketActivityEvent::StatusChanged->value,
                TicketActivityEvent::PriorityChanged->value,
            ]);
        }

        $activities = $query->paginate(
            $filters['per_page'] ?? 20
        );

        return response()->json([
            'data' => TicketActivityResource::collection(
                $activities->getCollection()
            )->resolve($request),

            'meta' => [
                'current_page' => $activities->currentPage(),
                'last_page' => $activities->lastPage(),
                'per_page' => $activities->perPage(),
                'total' => $activities->total(),
            ],
        ]);
    }
}