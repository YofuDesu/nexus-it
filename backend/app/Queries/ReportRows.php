<?php

namespace App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ReportRows
{
    public const COLUMNS = [
        'activity' => ['source', 'id', 'module', 'event', 'subject_id', 'actor_id', 'actor_name', 'occurred_at'],
        'tickets' => ['id', 'subject', 'category_id', 'status', 'priority', 'requester_id', 'assigned_to', 'created_at', 'resolved_at', 'closed_at'],
        'assets' => ['id', 'asset_tag', 'name', 'category_id', 'location_id', 'status', 'condition', 'created_at', 'retired_at'],
        'maintenance' => ['id', 'asset_id', 'technician_id', 'kind', 'outcome', 'cost', 'started_at', 'completed_at'],
    ];

    public const DATE_FIELD = [
        'activity' => 'occurred_at',
        'tickets' => 'created_at',
        'assets' => 'created_at',
        'maintenance' => 'started_at',
    ];

    public function query(string $report, array $filters): Builder
    {
        $query = match ($report) {
            'activity' => $this->activity($filters),
            'tickets' => DB::table('tickets'),
            'assets' => DB::table('assets'),
            'maintenance' => DB::table('maintenance_records'),
        };

        $date = self::DATE_FIELD[$report];
        if ($report !== 'activity') {
            $this->dates($query, $date, $filters);
        }

        foreach (self::COLUMNS[$report] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        return $query;
    }

    public function ordered(Builder $query, string $report): Builder
    {
        $query->select(self::COLUMNS[$report])->orderByDesc(self::DATE_FIELD[$report]);
        if ($report === 'activity') {
            $query->orderBy('source');
        }

        return $query->orderByDesc('id');
    }

    private function dates(Builder $query, string $field, array $filters): void
    {
        if (isset($filters['from'])) {
            $query->where($field, '>=', $filters['from'].' 00:00:00');
        }
        if (isset($filters['to'])) {
            $query->where($field, '<', CarbonImmutable::parse($filters['to'])->addDay()->startOfDay());
        }
    }

    private function activity(array $filters): Builder
    {
        // Reuse the transactional histories. Never select comment text, changes or credentials.
        $sources = [
            'audit' => DB::table('audit_events')->selectRaw(
                "'audit' AS source, id, module, event, subject_id, actor_id, created_at AS occurred_at"
            ),
            'ticket' => DB::table('ticket_activities')->selectRaw(
                "'ticket', id, 'ticket', event, ticket_id, actor_id, created_at"
            ),
            'comment' => DB::table('ticket_comments')->selectRaw(
                "'comment', id, 'ticket', IF(is_internal, 'note_added', 'comment_added'), ticket_id, user_id, created_at"
            ),
            'asset' => DB::table('asset_activities')->selectRaw(
                "'asset', id, 'asset', event, asset_id, actor_id, created_at"
            ),
        ];

        foreach ($sources as $source) {
            $this->dates($source, 'created_at', $filters);
        }

        $events = $sources['audit']->unionAll($sources['ticket'])
            ->unionAll($sources['comment'])->unionAll($sources['asset']);

        $rows = DB::query()->fromSub($events, 'events')
            ->leftJoin('users', 'users.id', '=', 'events.actor_id')
            ->select('events.*', 'users.name as actor_name');

        return DB::query()->fromSub($rows, 'entries');
    }
}
