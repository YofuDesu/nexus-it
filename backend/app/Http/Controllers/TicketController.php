<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTicketRequest;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;

class TicketController extends Controller
{
    public function store(StoreTicketRequest $request): JsonResponse
    {
        $data = $request->validated();

        $ticket = new Ticket([
            'subject' => $data['subject'],
            'description' => $data['description'],
            'category_id' => $data['category_id'],
        ]);

        $ticket->requester()->associate($request->user());
        $ticket->save();
        $ticket->refresh();

        return response()->json([
            'message' => 'Ticket created successfully.',
            'ticket' => [
                'id' => $ticket->id,
                'subject' => $ticket->subject,
                'description' => $ticket->description,
                'category_id' => $ticket->category_id,
                'requester_id' => $ticket->requester_id,
                'assigned_to' => $ticket->assigned_to,
                'status' => $ticket->status->value,
                'priority' => $ticket->priority->value,
                'created_at' => $ticket->created_at,
            ],
        ], 201);
    }
}