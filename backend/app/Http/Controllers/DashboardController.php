<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Ticket;
use App\Queries\Dashboard;
use App\Queries\TicketTrends;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function summary(Request $request, Dashboard $dashboard): JsonResponse
    {
        Gate::authorize('viewAny', Ticket::class);
        Gate::authorize('viewAny', Asset::class);

        return $this->respond($dashboard->summary($request->user()));
    }

    public function trends(Request $request, TicketTrends $trends): JsonResponse
    {
        Gate::authorize('viewAny', Ticket::class);
        $filters = $request->validate(['days' => ['sometimes', 'integer', 'in:7,30,90']]);

        return $this->respond($trends->forUser($request->user(), (int) ($filters['days'] ?? 30)));
    }

    public function workload(Request $request, Dashboard $dashboard): JsonResponse
    {
        Gate::authorize('viewAll', Ticket::class);
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);

        return $this->respond($dashboard->workload((int) ($filters['per_page'] ?? 10)));
    }

    private function respond(array $data): JsonResponse
    {
        return response()->json(['data' => $data], 200, ['Cache-Control' => 'private, no-store']);
    }
}
