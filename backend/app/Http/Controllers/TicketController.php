<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Http\Requests\AssignTicketRequest;
use App\Http\Requests\IndexTicketRequest;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\UpdateTicketStatusRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;


class TicketController extends Controller
{
    public function __construct(
    private readonly TicketActivityLogger $activityLogger,
    ) {}

    public function index(IndexTicketRequest $request): JsonResponse
    {
        $user = $request->user();
        $filters = $request->validated();

        $query = Ticket::query()
            ->with([
                'requester:id,name',
                'technician:id,name',
                'category:id,name,slug',
            ]);

        if (! $user->can('viewAll', Ticket::class)) {
            $column = match ($user->role?->slug) {
                'technician' => 'assigned_to',
                'requester' => 'requester_id',
                default => abort(403),
            };

            $query->where($column, $user->id);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        if (isset($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        if (isset($filters['search'])) {
            $search = $filters['search'];

            $query->where(function (Builder $query) use ($search) {
                $query->where('subject', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $tickets = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 10);

        return response()->json([
            'data' => $tickets->getCollection()->map(
                fn (Ticket $ticket) => [
                    'id' => $ticket->id,
                    'subject' => $ticket->subject,
                    'status' => $ticket->status->value,
                    'priority' => $ticket->priority->value,

                    'category' => [
                        'id' => $ticket->category->id,
                        'name' => $ticket->category->name,
                    ],

                    'requester' => [
                        'id' => $ticket->requester->id,
                        'name' => $ticket->requester->name,
                    ],

                    'technician' => $ticket->technician
                        ? [
                            'id' => $ticket->technician->id,
                            'name' => $ticket->technician->name,
                        ]
                        : null,

                    'created_at' => $ticket->created_at,
                    'updated_at' => $ticket->updated_at,
                ]
            ),

            'meta' => [
                'current_page' => $tickets->currentPage(),
                'last_page' => $tickets->lastPage(),
                'per_page' => $tickets->perPage(),
                'total' => $tickets->total(),
            ],
        ]);

    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();

        $ticket = DB::transaction(function () use ($data, $actor) {
            $ticket = new Ticket([
                'subject' => $data['subject'],
                'description' => $data['description'],
                'category_id' => $data['category_id'],
            ]);

            $ticket->requester()->associate($actor);
            $ticket->save();
            $ticket->refresh();

            $this->activityLogger->created($ticket, $actor);

            return $ticket;
        });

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

    public function show(Ticket $ticket): JsonResponse
    {
        $ticket->load([
            'requester:id,name',
            'technician:id,name',
            'category:id,name,slug',
        ]);

        return response()->json([
            'data' => [
                'id' => $ticket->id,
                'subject' => $ticket->subject,
                'description' => $ticket->description,
                'status' => $ticket->status->value,
                'priority' => $ticket->priority->value,

                'category' => [
                    'id' => $ticket->category->id,
                    'name' => $ticket->category->name,
                    'slug' => $ticket->category->slug,
                ],

                'requester' => [
                    'id' => $ticket->requester->id,
                    'name' => $ticket->requester->name,
                ],

                'technician' => $ticket->technician
                    ? [
                        'id' => $ticket->technician->id,
                        'name' => $ticket->technician->name,
                    ]
                    : null,

                'resolved_at' => $ticket->resolved_at,
                'closed_at' => $ticket->closed_at,
                'created_at' => $ticket->created_at,
                'updated_at' => $ticket->updated_at,

            ],
        ]);
    }

    public function assign(
        AssignTicketRequest $request,
        Ticket $ticket
    ): JsonResponse {
        $technicianId = $request->validated()['assigned_to'];
        $actor = $request->user();

        $ticket = DB::transaction(function () use (
            $ticket,
            $technicianId,
            $actor
        ) {
            $ticket = Ticket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            if ($ticket->status === TicketStatus::Closed) {
                abort(409, 'Closed tickets cannot be reassigned.');
            }

            $previousTechnicianId = $ticket->assigned_to;

            if ($technicianId === null) {
                $ticket->technician()->dissociate();
            } else {
                $technician = User::query()
                    ->whereKey($technicianId)
                    ->whereHas('role', function ($query) {
                        $query->where('slug', 'technician');
                    })
                    ->lockForUpdate()
                    ->first();

                if (! $technician) {
                    throw ValidationException::withMessages([
                        'assigned_to' => [
                            'The selected user must be an IT technician.',
                        ],
                    ]);
                }

                $ticket->technician()->associate($technician);
            }

            if ($ticket->isDirty('assigned_to')) {
                $ticket->save();

                $this->activityLogger->assignmentChanged(
                    $ticket,
                    $actor,
                    $previousTechnicianId,
                );
            }

            return $ticket->load('technician:id,name');
        });

        return response()->json([
            'message' => $ticket->assigned_to === null
                ? 'Ticket unassigned successfully.'
                : 'Ticket assigned successfully.',

            'data' => [
                'id' => $ticket->id,
                'status' => $ticket->status->value,
                'assigned_to' => $ticket->assigned_to,

                'technician' => $ticket->technician
                    ? [
                        'id' => $ticket->technician->id,
                        'name' => $ticket->technician->name,
                    ]
                    : null,

                'updated_at' => $ticket->updated_at,
            ],
        ]);
    }

    public function updateStatus(
        UpdateTicketStatusRequest $request,
        Ticket $ticket
    ): JsonResponse {
        $newStatus = TicketStatus::from(
            $request->validated()['status']
        );

        $actor = $request->user();

        $ticket = DB::transaction(function () use (
            $ticket,
            $newStatus,
            $actor
        ) {
            $ticket = Ticket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            // Assignment may have changed since the form request was authorized.
            Gate::authorize('updateStatus', $ticket);
            $currentStatus = $ticket->status;

            if (! $currentStatus->canTransitionTo($newStatus)) {
                abort(
                    409,
                    "Cannot transition from {$currentStatus->value} to {$newStatus->value}."
                );
            }

            Gate::authorize('transition', [$ticket, $newStatus]);

            $ticket->status = $newStatus;

            if ($newStatus === TicketStatus::Resolved) {
                $ticket->resolved_at = now();
            }

            if ($newStatus === TicketStatus::Closed) {
                $ticket->closed_at = now();
            }

            if (
                $currentStatus === TicketStatus::Resolved
                && $newStatus === TicketStatus::InProgress
            ) {
                $ticket->resolved_at = null;
            }

            $ticket->save();

            $this->activityLogger->statusChanged(
                $ticket,
                $actor,
                $currentStatus,
            );

            return $ticket;
        });

        return response()->json([
            'message' => 'Ticket status updated successfully.',

            'data' => [
                'id' => $ticket->id,
                'status' => $ticket->status->value,
                'resolved_at' => $ticket->resolved_at,
                'closed_at' => $ticket->closed_at,
                'updated_at' => $ticket->updated_at,
            ],
        ]);
    }
}
