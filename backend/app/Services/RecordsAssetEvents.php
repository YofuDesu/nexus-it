<?php

namespace App\Services;

use App\Enums\AssetActivityEvent;
use App\Models\Asset;
use App\Models\AssetActivity;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

trait RecordsAssetEvents
{
    private function revision(Asset $asset): int
    {
        return (int) AssetActivity::where('asset_id', $asset->id)->max('id');
    }

    private function move(Asset $asset, User $actor, Location $destination, string $reason, CarbonInterface $now): void
    {
        $move = new AssetTransfer();
        $move->asset_id = $asset->id;
        $move->from_location_id = $asset->location_id;
        $move->to_location_id = $destination->id;
        $move->transferred_by = $actor->id;
        $move->transferred_at = $now;
        $move->reason = $reason;
        $this->persist($move);

        $asset->location_id = $destination->id;
        $this->log($asset, $actor, AssetActivityEvent::Transferred, [
            'transfer_id' => $move->id,
            'from_location_id' => $move->from_location_id,
            'to_location_id' => $move->to_location_id,
        ], $now);
    }

    private function log(Asset $asset, User $actor, AssetActivityEvent $event, array $changes, CarbonInterface $now): void
    {
        $entry = new AssetActivity();
        $entry->asset_id = $asset->id;
        $entry->actor_id = $actor->id;
        $entry->event = $event;
        $entry->changes = $changes;
        $entry->created_at = $now;
        $this->persist($entry);
    }

    private function persist(Model $model): void
    {
        if (! $model->save()) {
            throw new RuntimeException('Asset custody write was cancelled.');
        }
    }
}
