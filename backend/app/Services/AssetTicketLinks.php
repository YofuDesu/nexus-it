<?php

namespace App\Services;

use App\Enums\AssetActivityEvent;
use App\Enums\AssetStatus;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class AssetTicketLinks
{
    use RecordsAssetEvents;

    public function link(User $actor, Ticket $ticket, array $ids): void
    {
        DB::transaction(function () use ($actor, $ticket, $ids) {
            // Use the same asset -> ticket -> user order as maintenance writes.
            $assets = Asset::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('linkAssets', $ticket);
            abort_if($ticket->status === TicketStatus::Closed, 409, 'Closed tickets are read-only.');

            // Give requesters the same response for inaccessible and missing devices.
            abort_if($assets->count() !== count($ids), 403, 'One or more assets are unavailable.');
            foreach ($assets as $asset) {
                if ($actor->role->slug === 'requester') {
                    abort_unless($asset->currentAssignment()->where('user_id', $actor->id)->exists(), 403);
                }
                abort_if($asset->status === AssetStatus::Retired, 409, 'Cannot link retired assets.');
            }

            $now = now('UTC');
            foreach ($assets as $asset) {
                $keys = ['asset_id' => $asset->id, 'ticket_id' => $ticket->id];
                $pair = DB::table('asset_ticket')->where($keys);
                $previous = $pair->lockForUpdate()->first();
                abort_if($previous && $previous->unlinked_at === null, 409, 'Asset is already linked.');

                $values = [
                    'linked_at' => $now->format('Y-m-d H:i:s.u'),
                    'linked_by' => $actor->id,
                    'unlinked_at' => null,
                    'unlinked_by' => null,
                ];
                if ($previous) {
                    $pair->update($values);
                } else {
                    DB::table('asset_ticket')->insert($keys + $values);
                }
                $this->log($asset, $actor, AssetActivityEvent::TicketLinked, ['ticket_id' => $ticket->id], $now);
            }
        }, 3);
    }

    public function unlink(User $actor, Ticket $ticket, Asset $asset): void
    {
        DB::transaction(function () use ($actor, $ticket, $asset) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('unlinkAsset', $ticket);
            abort_if($ticket->status === TicketStatus::Closed, 409, 'Closed tickets are read-only.');
            abort_if($asset->maintenanceRecords()->where('ticket_id', $ticket->id)->exists(),
                409, 'A maintenance record references this link.');

            $now = now('UTC');
            $count = DB::table('asset_ticket')->where('asset_id', $asset->id)
                ->where('ticket_id', $ticket->id)->whereNull('unlinked_at')
                ->update(['unlinked_at' => $now->format('Y-m-d H:i:s.u'), 'unlinked_by' => $actor->id]);
            abort_unless($count === 1, 404, 'No active link found.');
            $this->log($asset, $actor, AssetActivityEvent::TicketUnlinked, ['ticket_id' => $ticket->id], $now);
        }, 3);
    }
}
