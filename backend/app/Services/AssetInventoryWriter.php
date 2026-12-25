<?php

namespace App\Services;

use App\Enums\AssetActivityEvent;
use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetActivity;
use App\Models\AssetCategory;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class AssetInventoryWriter
{
    public function save(User $actor, array $data, ?Asset $existing = null): Asset
    {
        try {
            return DB::transaction(function () use ($actor, $data, $existing) {
                $asset = $existing
                    ? Asset::query()->lockForUpdate()->findOrFail($existing->id)
                    : new Asset();

                if (isset($data['category_id'])) {
                    $category = AssetCategory::query()->lockForUpdate()->find($data['category_id']);
                    if (! $category?->is_active) {
                        throw ValidationException::withMessages(['category_id' => 'Select an active category.']);
                    }
                    $asset->category()->associate($category);
                }

                if (! $existing) {
                    $location = Location::query()->lockForUpdate()->find($data['location_id']);
                    if (! $location?->is_active) {
                        throw ValidationException::withMessages(['location_id' => 'Select an active location.']);
                    }
                    $asset->location()->associate($location);
                    $asset->asset_tag = $data['asset_tag'];
                    $asset->condition = AssetCondition::from($data['condition']);
                    $asset->creator()->associate($actor);
                }

                $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
                Gate::forUser($actor)->authorize($existing ? 'update' : 'create', $existing ? $asset : Asset::class);
                if ($asset->status === AssetStatus::Retired) {
                    abort(409, 'Retired equipment is read-only.');
                }

                foreach (['name', 'manufacturer', 'model', 'serial_number', 'purchase_cost',
                    'purchased_on', 'warranty_expires_on'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $asset->setAttribute($field, $data[$field]);
                    }
                }

                if ($asset->purchased_on && $asset->warranty_expires_on?->lt($asset->purchased_on)) {
                    throw ValidationException::withMessages([
                        'warranty_expires_on' => 'Warranty cannot expire before purchase.',
                    ]);
                }

                if ($existing && ! $asset->isDirty()) {
                    return $asset;
                }

                $changes = $existing ? $this->changedFields($asset) : [
                    'asset_tag' => $asset->asset_tag,
                    'location_id' => $asset->location_id,
                    'category_id' => $asset->category_id,
                    'status' => $asset->status->value,
                    'condition' => $asset->condition->value,
                ];
                if (! $asset->save()) {
                    throw new RuntimeException('Asset write was cancelled.');
                }

                $activity = new AssetActivity();
                $activity->asset()->associate($asset);
                $activity->actor()->associate($actor);
                $activity->event = $existing
                    ? AssetActivityEvent::DetailsUpdated
                    : AssetActivityEvent::Registered;
                $activity->changes = $changes;
                if (! $activity->save()) {
                    throw new RuntimeException('Activity write was cancelled.');
                }

                return $asset->refresh();
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            $reason = $error->errorInfo[2] ?? '';
            if (str_contains($reason, 'uq_asset_serial')) {
                throw ValidationException::withMessages([
                    'serial_number' => 'This manufacturer and serial number are already registered.',
                ]);
            }
            if (str_contains($reason, 'asset_tag')) {
                throw ValidationException::withMessages(['asset_tag' => 'This tag is already registered.']);
            }
            throw $error;
        }
    }

    private function changedFields(Asset $asset): array
    {
        $changes = [];
        foreach ($asset->getDirty() as $field => $value) {
            // Do not copy serials, purchase amounts or free text into activity history.
            $changes[$field] = in_array($field, ['category_id', 'purchased_on', 'warranty_expires_on'], true)
                ? ['before' => $asset->getRawOriginal($field), 'after' => $value]
                : ['changed' => true];
        }

        return $changes;
    }
}
