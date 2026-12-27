<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Http\Requests\StoreTicketCommentRequest;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Services\TicketInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TicketCommentController extends Controller
{
    public function __construct(private readonly TicketInbox $inbox) {}

    public function index(Request $request, Ticket $ticket): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $comments = $ticket->publicComments()
            ->with('author:id,name')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => $comments->getCollection()->map(
                fn (TicketComment $comment) => $this->commentData($comment)
            ),

            'meta' => [
                'current_page' => $comments->currentPage(),
                'last_page' => $comments->lastPage(),
                'per_page' => $comments->perPage(),
                'total' => $comments->total(),
            ],
        ]);
    }

    public function store(
        StoreTicketCommentRequest $request,
        Ticket $ticket
    ): JsonResponse {
        $comment = DB::transaction(function () use ($request, $ticket) {
            $ticket = Ticket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            Gate::authorize('comment', $ticket);

            if ($ticket->status === TicketStatus::Closed) {
                abort(409, 'Cannot comment on a closed ticket.');
            }

            $comment = new TicketComment([
                'body' => $request->validated()['body'],
            ]);

            $comment->ticket()->associate($ticket);
            $comment->author()->associate($request->user());
            $comment->is_internal = false;
            if (! $comment->save()) {
                throw new \RuntimeException('Unable to save ticket comment.');
            }
            $this->inbox->comment($ticket, $comment);

            return $comment->load('author:id,name');
        });

        return response()->json([
            'message' => 'Comment posted successfully.',
            'data' => $this->commentData($comment),
        ], 201);
    }

    private function commentData(TicketComment $comment): array
    {
        return [
            'id' => $comment->id,
            'ticket_id' => $comment->ticket_id,
            'body' => $comment->body,

            'author' => [
                'id' => $comment->author->id,
                'name' => $comment->author->name,
            ],

            'created_at' => $comment->created_at,
            'updated_at' => $comment->updated_at,
        ];
    }
}
