<?php

namespace App\Queries;

use App\Models\User;
use Carbon\CarbonImmutable;

final class TicketTrends
{
    public function forUser(User $user, int $days): array
    {
        $now = now()->toImmutable();
        $start = $now->startOfDay()->subDays($days - 1);
        $tickets = VisibleTickets::forUser($user);
        $series = self::emptySeries($start, $days);
        $totals = ['created' => 0, 'resolved' => 0, 'closed' => 0];

        // Each event uses its own timestamp so older tickets can still contribute a resolution.
        foreach (array_keys($totals) as $event) {
            $column = $event.'_at';
            $rows = (clone $tickets)->toBase()->whereBetween($column, [$start, $now])
                ->selectRaw("DATE({$column}) AS bucket, COUNT(*) AS quantity")
                ->groupByRaw("DATE({$column})")->get();
            foreach ($rows as $row) {
                $series[$row->bucket][$event] = (int) $row->quantity;
                $totals[$event] += (int) $row->quantity;
            }
        }

        $duration = (clone $tickets)->toBase()->whereBetween('resolved_at', [$start, $now])
            ->whereColumn('created_at', '<=', 'resolved_at')
            ->selectRaw('COUNT(*) AS samples, AVG(TIMESTAMPDIFF(SECOND, created_at, resolved_at)) AS mean_seconds')
            ->first();

        return [
            'days' => $days,
            'timezone' => $now->getTimezone()->getName(),
            'from' => $start->toDateString(),
            'through' => $now->toIso8601String(),
            'totals' => $totals,
            'resolution_samples' => (int) $duration->samples,
            'average_resolution_minutes' => $duration->mean_seconds === null
                ? null : round((float) $duration->mean_seconds / 60, 2),
            'daily' => array_values($series),
        ];
    }

    private static function emptySeries(CarbonImmutable $start, int $days): array
    {
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $start->addDays($i)->toDateString();
            $series[$date] = ['date' => $date, 'created' => 0, 'resolved' => 0, 'closed' => 0];
        }

        return $series;
    }
}
