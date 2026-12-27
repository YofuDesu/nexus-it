<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Http\Requests\StoreTicketNoteRequest;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Services\TicketInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TicketNoteController extends Controller
{
    public function __construct(private readonly TicketInbox $inbox) {}

    public function index(Request $request, Ticket $ticket): JsonResponse
    {
        $filters = $request->validate([
            'page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:1000000',
            ],

            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:50',
            ],
        ]);

        $notes = $ticket->internalNotes()
            ->with('author:id,name')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => $notes->getCollection()->map(
                fn (TicketComment $note) => $this->noteData($note)
            ),

            'meta' => [
                'current_page' => $notes->currentPage(),
                'last_page' => $notes->lastPage(),
                'per_page' => $notes->perPage(),
                'total' => $notes->total(),
            ],
        ]);
    }

    public function store(
        StoreTicketNoteRequest $request,
        Ticket $ticket
    ): JsonResponse {
        $note = DB::transaction(function () use ($request, $ticket) {
            $ticket = Ticket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            Gate::authorize('createInternalNote', $ticket);

            if ($ticket->status === TicketStatus::Closed) {
                abort(409, 'Cannot add internal notes to a closed ticket.');
            }

            $note = new TicketComment([
                'body' => $request->validated()['body'],
            ]);

            $note->ticket()->associate($ticket);
            $note->author()->associate($request->user());
            $note->is_internal = true;
            if (! $note->save()) {
                throw new \RuntimeException('Unable to save ticket note.');
            }
            $this->inbox->comment($ticket, $note);

            return $note->load('author:id,name');
        });

        return response()->json([
            'message' => 'Internal note created successfully.',
            'data' => $this->noteData($note),
        ], 201);
    }

    private function noteData(TicketComment $note): array
    {
        return [
            'id' => $note->id,
            'ticket_id' => $note->ticket_id,
            'body' => $note->body,
            'is_internal' => $note->is_internal,

            'author' => [
                'id' => $note->author->id,
                'name' => $note->author->name,
            ],

            'created_at' => $note->created_at,
            'updated_at' => $note->updated_at,
        ];
    }
}
