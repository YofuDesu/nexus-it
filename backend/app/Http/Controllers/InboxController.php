<?php

namespace App\Http\Controllers;

use App\Enums\InboxEvent;
use App\Models\InboxNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'filter' => ['sometimes', 'string', 'in:all,read,unread'],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);

        $query = $this->inbox($request);
        match ($filters['filter'] ?? 'all') {
            'unread' => $query->whereNull('read_at'),
            'read' => $query->whereNotNull('read_at'),
            default => null,
        };

        $page = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (InboxNotification $item) => [
                'id' => $item->id,
                'ticket_id' => $item->ticket_id,
                ...($item->event === InboxEvent::AccountPending
                    ? ['applicant_id' => $item->source_id] : []),
                'event' => $item->event->value,
                'message' => $item->event->message($item->ticket_id, $item->value),
                'created_at' => $item->created_at,
                'read_at' => $item->read_at,
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'unread_count' => $this->countUnread($request),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $this->countUnread($request)]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $query = $this->inbox($request)->whereKey($notification);
        $changed = (clone $query)->whereNull('read_at')->update(['read_at' => now()]);
        if (! $changed) {
            $query->firstOrFail();
        }

        return $this->receipt($request, $changed);
    }

    public function readAll(Request $request): JsonResponse
    {
        $changed = $this->inbox($request)->whereNull('read_at')->update(['read_at' => now()]);

        return $this->receipt($request, $changed);
    }

    private function receipt(Request $request, int $changed): JsonResponse
    {
        return response()->json([
            'updated' => $changed,
            'unread_count' => $this->countUnread($request),
        ]);
    }

    private function inbox(Request $request): Builder
    {
        return InboxNotification::query()->visibleTo($request->user());
    }

    private function countUnread(Request $request): int
    {
        return $this->inbox($request)->whereNull('read_at')->count();
    }
}
