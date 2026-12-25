<?php

namespace App\Http\Controllers;

use App\Enums\AssetActivityEvent;
use App\Http\Resources\AssetActivityResource;
use App\Models\Asset;
use App\Models\AssetActivity;
use App\Models\AssetAssignment;
use App\Models\AssetTransfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AssetHistoryController extends Controller
{
    use PaginatesAssetRecords;

    public function activities(Request $request, Asset $asset): JsonResponse
    {
        Gate::authorize('view', $asset);
        $user = $request->user();
        $query = $asset->activities();

        // Scope rows before pagination so hidden events cannot leak through totals.
        if ($user->can('viewFullHistory', $asset)) {
            $query->with('actor:id,name');
        } else {
            $loanId = $asset->currentAssignment()->where('user_id', $user->id)->value('id');
            $support = $user->can('viewServiceHistory', $asset);

            $query->where(function ($events) use ($loanId, $support) {
                if ($support) {
                    $events->whereIn('event', [
                        AssetActivityEvent::MaintenanceStarted->value,
                        AssetActivityEvent::MaintenanceCompleted->value,
                    ]);
                }
                if ($loanId !== null) {
                    $events->orWhere(fn ($own) => $own
                        ->where('event', AssetActivityEvent::Assigned->value)
                        ->where('changes->assignment_id', (int) $loanId));
                }
                if (! $support && $loanId === null) {
                    $events->whereRaw('1 = 0');
                }
            });
        }

        return $this->page($request, $query, fn (AssetActivity $entry) =>
            (new AssetActivityResource($entry))->resolve($request));
    }

    public function assignments(Request $request, Asset $asset): JsonResponse
    {
        Gate::authorize('viewFullHistory', $asset);
        $query = $asset->assignments()->with(['user:id,name', 'issuer:id,name', 'receiver:id,name'])
            ->orderByDesc('assigned_at')->orderByDesc('id');

        return $this->page($request, $query, fn (AssetAssignment $loan) => [
            'id' => $loan->id,
            'custodian' => $loan->user->only(['id', 'name']),
            'issuer' => $loan->issuer->only(['id', 'name']),
            'receiver' => $loan->receiver?->only(['id', 'name']),
            'assigned_at' => $loan->assigned_at,
            'due_on' => $loan->due_on?->toDateString(),
            'returned_at' => $loan->returned_at,
            'condition_out' => $loan->condition_out->value,
            'condition_in' => $loan->condition_in?->value,
        ]);
    }

    public function transfers(Request $request, Asset $asset): JsonResponse
    {
        Gate::authorize('viewFullHistory', $asset);
        $query = $asset->transfers()->with(['origin:id,name,code', 'destination:id,name,code', 'actor:id,name'])
            ->orderByDesc('transferred_at')->orderByDesc('id');

        return $this->page($request, $query, fn (AssetTransfer $move) => [
            'id' => $move->id,
            'from' => $move->origin->only(['id', 'name', 'code']),
            'to' => $move->destination->only(['id', 'name', 'code']),
            'actor' => $move->actor->only(['id', 'name']),
            'reason' => $move->reason,
            'transferred_at' => $move->transferred_at,
        ]);
    }
}
