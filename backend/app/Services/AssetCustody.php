<?php

namespace App\Services;

use App\Enums\AssetActivityEvent;
use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use App\Enums\MaintenanceKind;
use App\Models\Asset;
use App\Models\AssetActivity;
use App\Models\AssetAssignment;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\MaintenanceRecord;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class AssetCustody
{
    public function snapshot(Asset $asset): array
    {
        // Read the version and the current custodian from one consistent snapshot.
        return DB::transaction(fn () => $this->state(
            Asset::query()->sharedLock()->findOrFail($asset->id)
        ));
    }

    private function state(Asset $asset): array
    {
        $loan = $asset->currentAssignment()->with('user:id,name')->first();

        return [
            'id' => $asset->id,
            'revision' => $this->revision($asset),
            'location_id' => $asset->location_id,
            'status' => $asset->status->value,
            'condition' => $asset->condition->value,
            'assignment' => $loan ? [
                'id' => $loan->id,
                'user_id' => $loan->user_id,
                'name' => $loan->user->name,
                'assigned_at' => $loan->assigned_at,
                'due_on' => $loan->due_on?->toDateString(),
            ] : null,
            'maintenance_id' => $asset->openMaintenance()->value('id'),
        ];
    }

    private function revision(Asset $asset): int
    {
        return (int) AssetActivity::where('asset_id', $asset->id)->max('id');
    }

    public function apply(User $actor, Asset $asset, string $operation, array $data): array
    {
        try {
            return DB::transaction(function () use ($actor, $asset, $operation, $data) {
                // Every writer locks the asset first. Never trust the route binding's prior state.
                $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
                $destination = isset($data['to_location_id'])
                    ? Location::query()->lockForUpdate()->find($data['to_location_id'])
                    : null;

                $ids = [$actor->id, $data['user_id'] ?? null, $data['technician_id'] ?? null];
                $users = User::query()->whereKey(array_values(array_filter($ids)))
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $actor = $users->get($actor->id);
                abort_unless($actor, 403);
                Gate::forUser($actor)->authorize('manageCustody', $asset);

                if ($asset->status === AssetStatus::Retired) {
                    abort(409, 'Retired equipment cannot be moved or issued.');
                }
                if ((int) $data['revision'] !== $this->revision($asset)
                    || (int) $data['from_location_id'] !== (int) $asset->location_id) {
                    abort(409, 'Equipment changed. Refresh custody before continuing.');
                }

                if (isset($data['to_location_id']) && (! $destination?->is_active
                    || $destination->id === $asset->location_id)) {
                    throw ValidationException::withMessages([
                        'to_location_id' => 'Choose a different active location.',
                    ]);
                }

                $loan = $asset->currentAssignment()->lockForUpdate()->first();
                $repair = $asset->openMaintenance()->lockForUpdate()->first();
                if (($asset->status === AssetStatus::Assigned) !== (bool) $loan
                    || ($asset->status === AssetStatus::Maintenance) !== (bool) $repair) {
                    abort(409, 'Custody or repair history does not match the asset status.');
                }

                $now = now('UTC');
                if (isset($data['due_on']) && $data['due_on'] < $now->copy()->setTimezone('Asia/Manila')->toDateString()) {
                    throw ValidationException::withMessages(['due_on' => 'Choose today or a future date.']);
                }

                if ($operation === 'assignments' && $asset->status !== AssetStatus::Available) {
                    abort(409, 'Only available equipment can be issued.');
                }

                if (in_array($operation, ['returns', 'handovers'], true)) {
                    if (! $loan || $loan->id !== (int) $data['assignment_id']) {
                        abort(409, 'This assignment is no longer current.');
                    }
                    $this->receive($asset, $loan, $actor, $data, $now);
                }

                if (in_array($operation, ['assignments', 'handovers'], true)) {
                    $recipient = $users->get((int) $data['user_id']);
                    if (! $recipient || $loan?->user_id === $recipient->id
                        || ! in_array($recipient->role?->slug, ['administrator', 'technician', 'requester'], true)) {
                        throw ValidationException::withMessages(['user_id' => 'Choose a different eligible employee.']);
                    }
                    $this->issue($asset, $actor, $recipient, $data, $now);
                }

                if ($operation === 'returns' && $asset->status === AssetStatus::Maintenance) {
                    $technician = $users->get((int) $data['technician_id']);
                    if ($technician?->role?->slug !== 'technician') {
                        throw ValidationException::withMessages(['technician_id' => 'Select an IT technician.']);
                    }
                    $this->openRepair($asset, $actor, $technician, $data['issue'], $now);
                }

                if ($destination) {
                    $this->move($asset, $actor, $destination, $data['reason'], $now);
                }

                $this->persist($asset);

                return $this->state($asset);
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            $reason = $error->errorInfo[2] ?? '';
            if (str_contains($reason, 'uq_assignment_active') || str_contains($reason, 'uq_maintenance_active')) {
                abort(409, 'Equipment already has an active assignment or repair.');
            }
            throw $error;
        }
    }

    private function receive(Asset $asset, AssetAssignment $loan, User $actor, array $data, CarbonInterface $now): void
    {
        $condition = AssetCondition::from($data['condition_in']);
        $loan->received_by = $actor->id;
        $loan->returned_at = $now;
        $loan->condition_in = $condition;
        $this->persist($loan);

        $asset->condition = $condition;
        $asset->status = in_array($condition, [AssetCondition::Good, AssetCondition::Fair], true)
            ? AssetStatus::Available
            : AssetStatus::Maintenance;
        $this->log($asset, $actor, AssetActivityEvent::Returned, [
            'assignment_id' => $loan->id,
            'user_id' => $loan->user_id,
            'condition_in' => $condition->value,
        ], $now);
    }

    private function issue(Asset $asset, User $actor, User $recipient, array $data, CarbonInterface $now): void
    {
        if ($asset->status !== AssetStatus::Available
            || ! in_array($asset->condition, [AssetCondition::Good, AssetCondition::Fair], true)) {
            abort(409, 'Equipment is unavailable for issue.');
        }

        $loan = new AssetAssignment();
        $loan->asset_id = $asset->id;
        $loan->user_id = $recipient->id;
        $loan->assigned_by = $actor->id;
        $loan->assigned_at = $now;
        $loan->condition_out = $asset->condition;
        $loan->due_on = $data['due_on'] ?? null;
        $this->persist($loan);
        $asset->status = AssetStatus::Assigned;

        $this->log($asset, $actor, AssetActivityEvent::Assigned, [
            'assignment_id' => $loan->id,
            'user_id' => $loan->user_id,
            'condition_out' => $asset->condition->value,
        ], $now);
    }

    private function openRepair(Asset $asset, User $actor, User $technician, string $issue, CarbonInterface $now): void
    {
        $repair = new MaintenanceRecord();
        $repair->asset_id = $asset->id;
        $repair->opened_by = $actor->id;
        $repair->technician_id = $technician->id;
        $repair->kind = MaintenanceKind::Repair;
        $repair->issue = $issue;
        $repair->started_at = $now;
        $this->persist($repair);
        $this->log($asset, $actor, AssetActivityEvent::MaintenanceStarted, [
            'maintenance_id' => $repair->id,
            'technician_id' => $technician->id,
        ], $now);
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
