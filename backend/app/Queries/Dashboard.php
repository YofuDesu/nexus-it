<?php

namespace App\Queries;

use App\Enums\AssetStatus;
use App\Enums\KnowledgeStatus;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\InboxNotification;
use App\Models\MaintenanceRecord;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class Dashboard
{
    private const ACTIVE = ['open', 'in_progress', 'pending'];

    public function summary(User $user): array
    {
        $tickets = VisibleTickets::forUser($user);
        $statuses = $this->counts($tickets, 'status', TicketStatus::cases());
        $priorities = $this->counts($tickets, 'priority', TicketPriority::cases());
        $assets = $this->counts(AssetInventory::visibleTo($user), 'status', AssetStatus::cases());
        $active = (clone $tickets)->whereIn('status', self::ACTIVE);

        $categories = (clone $tickets)->toBase()
            ->join('ticket_categories as c', 'c.id', '=', 'tickets.category_id')
            ->selectRaw('c.id, c.name, COUNT(*) AS total')
            ->groupBy('c.id', 'c.name')->orderByDesc('total')->orderBy('c.id')
            ->limit(10)->get()->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'total' => (int) $row->total,
            ])->all();

        $data = [
            'generated_at' => now()->toIso8601String(),
            'tickets' => [
                'total' => array_sum($statuses),
                'active' => array_sum(array_intersect_key($statuses, array_flip(self::ACTIVE))),
                'urgent_active' => (clone $active)->where('priority', TicketPriority::Urgent->value)->count(),
                'statuses' => $statuses,
                'priorities' => $priorities,
                'top_categories' => $categories,
            ],
            'assets' => ['total' => array_sum($assets), 'statuses' => $assets],
            'published_articles' => KnowledgeLibrary::visibleTo($user)
                ->where('status', KnowledgeStatus::Published->value)->count(),
            'unread_notifications' => InboxNotification::query()->visibleTo($user)->whereNull('read_at')->count(),
            'recent_tickets' => (clone $tickets)->toBase()->orderByDesc('updated_at')->orderByDesc('id')
                ->limit(5)->get(['id', 'subject', 'status', 'priority', 'updated_at'])
                ->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'subject' => $row->subject,
                    'status' => $row->status,
                    'priority' => $row->priority,
                    'updated_at' => $row->updated_at === null ? null : \Carbon\CarbonImmutable::parse($row->updated_at)->toIso8601String(),
                ])->all(),
        ];

        if ($user->role?->slug === 'administrator') {
            $data['pending_approvals'] = User::query()->where('approval_status', 'pending')
                ->whereHas('role', fn ($role) => $role->where('slug', 'requester'))->count();
        }

        $admin = $user->can('viewAll', Ticket::class);
        if ($admin) {
            $data['tickets']['unassigned_active'] = $active->whereNull('assigned_to')->count();
        }
        if ($user->can('listMaintenance', Asset::class)) {
            $work = MaintenanceRecord::query()->whereNull('completed_at');
            if (! $admin) {
                $work->where('technician_id', $user->id);
            }
            $data['open_maintenance'] = $work->count();
        }

        return $data;
    }

    // Only internal column names and enum cases are supplied here.
    private function counts(Builder $query, string $column, array $cases): array
    {
        $rows = (clone $query)->toBase()->select($column)->selectRaw('COUNT(*) AS quantity')
            ->groupBy($column)->pluck('quantity', $column);
        $result = [];
        foreach ($cases as $case) {
            $result[$case->value] = (int) $rows->get($case->value, 0);
        }

        return $result;
    }

    public function workload(int $perPage): array
    {
        // Aggregate each relationship before joining to avoid multiplying tickets by repairs.
        $tickets = Ticket::query()->whereIn('status', self::ACTIVE)->whereNotNull('assigned_to')
            ->selectRaw('assigned_to, COUNT(*) AS active, SUM(CASE WHEN priority = ? THEN 1 ELSE 0 END) AS urgent', ['urgent'])
            ->groupBy('assigned_to');
        $repairs = MaintenanceRecord::query()->whereNull('completed_at')
            ->selectRaw('technician_id, COUNT(*) AS repairs')->groupBy('technician_id');

        $page = User::query()->whereHas('role', fn (Builder $role) => $role->where('slug', 'technician'))
            ->leftJoinSub($tickets, 't', 't.assigned_to', '=', 'users.id')
            ->leftJoinSub($repairs, 'm', 'm.technician_id', '=', 'users.id')
            ->toBase()->select(['users.id', 'users.name'])
            ->selectRaw('COALESCE(t.active, 0) AS active_tickets, COALESCE(t.urgent, 0) AS urgent_active, COALESCE(m.repairs, 0) AS open_maintenance')
            ->orderByDesc('active_tickets')->orderByDesc('open_maintenance')->orderBy('users.id')
            ->paginate($perPage);

        return [
            'technicians' => $page->getCollection()->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'active_tickets' => (int) $row->active_tickets,
                'urgent_active' => (int) $row->urgent_active,
                'open_maintenance' => (int) $row->open_maintenance,
            ])->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ];
    }
}
