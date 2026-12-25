<?php

namespace App\Http\Controllers;

use App\Enums\AssetStatus;
use App\Enums\TicketStatus;
use App\Http\Requests\IndexAssetRequest;
use App\Models\Asset;
use App\Models\Ticket;
use App\Queries\AssetInventory;
use App\Services\AssetTicketLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AssetTicketController extends Controller
{
    use PaginatesAssetRecords;

    public function options(IndexAssetRequest $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('linkAssets', $ticket);
        abort_if($ticket->status === TicketStatus::Closed, 409, 'Closed tickets are read-only.');

        $query = AssetInventory::filtered($request->user(), $request->validated())
            ->where('assets.status', '!=', AssetStatus::Retired->value)
            ->whereDoesntHave('tickets', fn ($tickets) => $tickets->where('tickets.id', $ticket->id));

        return $this->page($request, $query, fn (Asset $asset) => [
            'id' => $asset->id,
            'asset_tag' => $asset->asset_tag,
            'name' => $asset->name,
            'status' => $asset->status->value,
        ]);
    }

    public function assets(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);
        $query = AssetInventory::visibleTo($request->user())
            ->whereHas('tickets', fn ($tickets) => $tickets->where('tickets.id', $ticket->id))
            ->orderBy('asset_tag');

        return $this->page($request, $query, fn (Asset $asset) => [
            'id' => $asset->id,
            'asset_tag' => $asset->asset_tag,
            'name' => $asset->name,
            'status' => $asset->status->value,
        ]);
    }

    public function tickets(Request $request, Asset $asset): JsonResponse
    {
        Gate::authorize('view', $asset);
        $user = $request->user();
        $query = $asset->tickets()->orderByDesc('tickets.id');
        if (! $user->can('viewAll', Ticket::class)) {
            $column = match ($user->role?->slug) {
                'technician' => 'tickets.assigned_to',
                'requester' => 'tickets.requester_id',
                default => abort(403),
            };
            $query->where($column, $user->id);
        }

        return $this->page($request, $query, fn (Ticket $ticket) => [
            'id' => $ticket->id,
            'subject' => $ticket->subject,
            'status' => $ticket->status->value,
            'priority' => $ticket->priority->value,
        ]);
    }

    public function store(Request $request, Ticket $ticket, AssetTicketLinks $links): JsonResponse
    {
        Gate::authorize('linkAssets', $ticket);
        $data = $request->validate([
            'asset_ids' => ['required', 'array', 'list', 'min:1', 'max:25'],
            'asset_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'linked_by' => ['missing'],
            'linked_at' => ['missing'],
            'ticket_id' => ['missing'],
        ]);
        $ids = array_map('intval', $data['asset_ids']);
        $links->link($request->user(), $ticket, $ids);

        return response()->json(['data' => ['ticket_id' => $ticket->id, 'asset_ids' => $ids]], 201);
    }

    public function destroy(Request $request, Ticket $ticket, Asset $asset, AssetTicketLinks $links): JsonResponse
    {
        Gate::authorize('unlinkAsset', $ticket);
        $links->unlink($request->user(), $ticket, $asset);

        return response()->json(['message' => 'Equipment unlinked.']);
    }
}
