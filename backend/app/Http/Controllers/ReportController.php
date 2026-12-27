<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use App\Queries\ReportRows;
use App\Services\AuditLog;
use App\Services\ReportCsv;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store'];

    public function __construct(private readonly ReportRows $rows) {}

    public function activity(ReportRequest $request): JsonResponse
    {
        return $this->index($request, 'activity');
    }

    public function index(ReportRequest $request, string $report): JsonResponse
    {
        $filters = $request->validated();
        $query = $this->rows->query($report, $filters);
        $group = match ($report) {
            'activity' => 'module',
            'maintenance' => 'kind',
            default => 'status',
        };

        $counts = (clone $query)->select($group)->selectRaw('COUNT(*) AS quantity')
            ->groupBy($group)->pluck('quantity', $group)->map(fn ($count) => (int) $count);

        $page = $this->rows->ordered($query, $report)->paginate(
            (int) ($filters['per_page'] ?? 25), ['*'], 'page', (int) ($filters['page'] ?? 1), $counts->sum()
        );

        return response()->json([
            'data' => $page->items(),
            'summary' => ['group_by' => $group, 'counts' => (object) $counts->all()],
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'date_field' => ReportRows::DATE_FIELD[$report],
                'timezone' => config('app.timezone'),
                'export_limit' => ReportCsv::LIMIT,
            ],
        ], 200, self::HEADERS);
    }

    public function export(ReportRequest $request, ReportCsv $csv, string $report): StreamedResponse
    {
        $query = $this->rows->query($report, $request->validated());
        // Fetch one extra row before emitting headers. Never return a truncated file.
        $items = $this->rows->ordered($query, $report)->limit(ReportCsv::LIMIT + 1)->get();
        if ($items->count() > ReportCsv::LIMIT) {
            throw ValidationException::withMessages([
                'filters' => 'More than 5,000 rows matched. Narrow the filters and try again.',
            ]);
        }

        AuditLog::record($request->user(), 'report', $report.'_export_requested');

        return response()->streamDownload(function () use ($csv, $report, $items) {
            $output = fopen('php://output', 'wb');
            $csv->write($output, ReportRows::COLUMNS[$report], $items);
            fclose($output);
        }, 'nexus-'.$report.'-'.now()->format('Ymd-His').'.csv', self::HEADERS + [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
