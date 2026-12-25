<?php

namespace App\Services;

use App\Enums\AssetActivityEvent;
use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use App\Enums\MaintenanceKind;
use App\Enums\MaintenanceOutcome;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\Location;
use App\Models\MaintenanceRecord;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AssetLifecycle
{
    use RecordsAssetEvents;

    public function snapshot(User $actor, Asset $asset): array
    {
        return DB::transaction(function () use ($actor, $asset) {
            $asset = Asset::query()->sharedLock()->findOrFail($asset->id);
            Gate::forUser($actor)->authorize('serviceAsset', $asset);
            $work = $asset->openMaintenance()->with(['asset:id,asset_tag', 'technician:id,name'])->first();
            $state = $this->state($asset, $work);
            $state['maintenance'] = $work;
            if ($actor->can('manageLifecycle', $asset)) {
                $state['retired_at'] = $asset->retired_at;
                $state['retirement_reason'] = $asset->retirement_reason;
            }

            return $state;
        });
    }

    private function state(Asset $asset, ?MaintenanceRecord $work): array
    {
        return [
            'id' => $asset->id,
            'revision' => $this->revision($asset),
            'status' => $asset->status->value,
            'condition' => $asset->condition->value,
            'location_id' => $asset->location_id,
            'maintenance_id' => $work?->completed_at === null ? $work?->id : null,
        ];
    }

    public function apply(User $actor, Asset $asset, string $action, array $data, ?int $record = null): array
    {
        try {
            return DB::transaction(function () use ($actor, $asset, $action, $data, $record) {
                $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
                $ticket = isset($data['ticket_id'])
                    ? Ticket::query()->lockForUpdate()->find($data['ticket_id'])
                    : null;
                $destination = isset($data['to_location_id'])
                    ? Location::query()->lockForUpdate()->find($data['to_location_id'])
                    : null;
                if ($action === 'deploy' && ! isset($data['to_location_id'])
                    && ! Location::query()->lockForUpdate()->find($asset->location_id)?->is_active) {
                    throw ValidationException::withMessages(['to_location_id' => 'Select an active deployment location.']);
                }

                $ids = array_filter([$actor->id, $data['technician_id'] ?? null]);
                $users = User::query()->whereKey(array_values($ids))->orderBy('id')
                    ->lockForUpdate()->get()->keyBy('id');
                $actor = $users->get($actor->id);
                abort_unless($actor, 403);

                $work = $asset->openMaintenance()->lockForUpdate()->first();
                $editing = in_array($action, ['update', 'complete'], true);
                $privileged = ! $editing || isset($data['ticket_id']) || array_key_exists('cost', $data)
                    || isset($data['technician_id']) || ($data['outcome'] ?? null) === 'unrepairable';
                Gate::forUser($actor)->authorize($privileged ? 'manageLifecycle' : 'serviceAsset', $asset);

                if ((int) $data['revision'] !== $this->revision($asset)) {
                    abort(409, 'Asset changed. Reload the lifecycle before continuing.');
                }
                if ($asset->status === AssetStatus::Retired || $asset->currentAssignment()->exists()) {
                    abort(409, 'Retired equipment and active loans cannot enter this workflow.');
                }
                if (($asset->status === AssetStatus::Maintenance) !== (bool) $work) {
                    abort(409, 'Maintenance status and repair records disagree.');
                }
                if ($editing && (! $work || $work->id !== $record)) {
                    abort(409, 'This is not the current open maintenance record for this asset.');
                }

                if (isset($data['ticket_id'])) {
                    if (! $ticket || $ticket->status === TicketStatus::Closed
                        || ! $asset->tickets()->whereKey($ticket->id)->exists()) {
                        throw ValidationException::withMessages([
                            'ticket_id' => 'Select an active link to a non-closed ticket for this asset.',
                        ]);
                    }
                    if ($work?->ticket_id !== null && $work->ticket_id !== $ticket->id) {
                        abort(409, 'The maintenance record already references a different ticket.');
                    }
                }

                if (isset($data['technician_id'])) {
                    $tech = $users->get((int) $data['technician_id']);
                    if ($tech?->role?->slug !== 'technician') {
                        throw ValidationException::withMessages(['technician_id' => 'Select an IT technician.']);
                    }
                }

                $now = now('UTC');
                switch ($action) {
                    case 'start':
                        $work = $this->start($asset, $actor, $data, $now);
                        break;
                    case 'update':
                        $this->update($asset, $work, $actor, $data, $now);
                        break;
                    case 'complete':
                        $this->complete($asset, $work, $actor, $data, $now);
                        break;
                    case 'retire':
                        abort_unless($asset->status === AssetStatus::Available, 409, 'Return equipment to stock first.');
                        $this->retire($asset, $actor, $data['retirement_reason'], $now);
                        break;
                    case 'deploy':
                    case 'withdraw':
                        $this->shared($asset, $actor, $action === 'deploy', $destination, $data, $now);
                        break;
                    default:
                        abort(404);
                }

                if ($asset->isDirty()) {
                    $this->persist($asset);
                }

                return $this->state($asset, $work);
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            if (str_contains($error->errorInfo[2] ?? '', 'uq_maintenance_active')) {
                abort(409, 'An open maintenance record already exists.');
            }
            throw $error;
        }
    }

    private function start(Asset $asset, User $actor, array $data, CarbonInterface $now): MaintenanceRecord
    {
        if (! in_array($asset->status, [AssetStatus::Available, AssetStatus::Shared], true)) {
            abort(409, 'Only available or shared equipment can start maintenance.');
        }
        if ($asset->status === AssetStatus::Shared) {
            $this->log($asset, $actor, AssetActivityEvent::SharedWithdrawn, ['location_id' => $asset->location_id], $now);
        }

        $work = new MaintenanceRecord();
        $work->asset_id = $asset->id;
        $work->technician_id = (int) $data['technician_id'];
        $work->ticket_id = $data['ticket_id'] ?? null;
        $work->opened_by = $actor->id;
        $work->started_at = $now;
        $work->kind = MaintenanceKind::from($data['kind']);
        $work->issue = $data['issue'];
        $work->cost = $data['cost'] ?? null;
        $this->persist($work);
        $asset->status = AssetStatus::Maintenance;
        $this->log($asset, $actor, AssetActivityEvent::MaintenanceStarted, [
            'maintenance_id' => $work->id,
            'technician_id' => $work->technician_id,
            'kind' => $work->kind->value,
        ], $now);

        return $work;
    }

    private function update(Asset $asset, MaintenanceRecord $work, User $actor, array $data, CarbonInterface $now): void
    {
        foreach (['cost', 'technician_id', 'work_performed', 'ticket_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $work->setAttribute($field, $data[$field]);
            }
        }
        if (! $work->isDirty()) {
            return;
        }
        $changes = ['maintenance_id' => $work->id, 'fields' => array_keys($work->getDirty())];
        if ($work->isDirty('technician_id')) {
            $changes['previous_technician_id'] = $work->getRawOriginal('technician_id');
            $changes['technician_id'] = (int) $work->technician_id;
        }
        $this->persist($work);
        $this->log($asset, $actor, AssetActivityEvent::DetailsUpdated, $changes, $now);
    }

    private function complete(Asset $asset, MaintenanceRecord $work, User $actor, array $data, CarbonInterface $now): void
    {
        $work->outcome = MaintenanceOutcome::from($data['outcome']);
        $work->completed_by = $actor->id;
        $work->completed_at = $now;
        $work->work_performed = $data['work_performed'];
        if (array_key_exists('cost', $data)) {
            $work->cost = $data['cost'];
        }
        $this->persist($work);
        $this->log($asset, $actor, AssetActivityEvent::MaintenanceCompleted, [
            'maintenance_id' => $work->id,
            'outcome' => $work->outcome->value,
            'condition' => $data['condition'] ?? AssetCondition::Unusable->value,
        ], $now);

        if ($work->outcome === MaintenanceOutcome::Unrepairable) {
            $asset->condition = AssetCondition::Unusable;
            $this->retire($asset, $actor, $data['retirement_reason'], $now);
        } else {
            $asset->condition = AssetCondition::from($data['condition']);
            $asset->status = AssetStatus::Available;
        }
    }

    private function retire(Asset $asset, User $actor, string $reason, CarbonInterface $now): void
    {
        $asset->status = AssetStatus::Retired;
        $asset->retired_at = $now;
        $asset->retirement_reason = $reason;
        $this->log($asset, $actor, AssetActivityEvent::Retired, ['location_id' => $asset->location_id], $now);
    }

    private function shared(
        Asset $asset,
        User $actor,
        bool $deploy,
        ?Location $destination,
        array $data,
        CarbonInterface $now
    ): void {
        $expected = $deploy ? AssetStatus::Available : AssetStatus::Shared;
        if ($asset->status !== $expected || (int) $asset->location_id !== (int) $data['from_location_id']) {
            abort(409, 'Asset status or location does not match the requested operation.');
        }
        if (isset($data['to_location_id']) && (! $destination?->is_active || $destination->id === $asset->location_id)) {
            throw ValidationException::withMessages(['to_location_id' => 'Select a different active location.']);
        }

        if (! $deploy) {
            $this->log($asset, $actor, AssetActivityEvent::SharedWithdrawn, ['location_id' => $asset->location_id], $now);
        }
        if ($destination) {
            $this->move($asset, $actor, $destination, $data['reason'], $now);
        }
        if ($deploy) {
            $this->log($asset, $actor, AssetActivityEvent::SharedDeployed, ['location_id' => $asset->location_id], $now);
        }
        $asset->status = $deploy ? AssetStatus::Shared : AssetStatus::Available;
    }
}
