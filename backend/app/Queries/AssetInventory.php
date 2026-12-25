<?php

namespace App\Queries;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class AssetInventory
{
    // This scope is shared by the list, its count query and the detail policy.
    public static function visibleTo(User $user): Builder
    {
        $query = Asset::query();
        $role = $user->role?->slug;

        if ($role === 'administrator') {
            return $query;
        }

        if (! in_array($role, ['requester', 'technician'], true) || ! $user->exists) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $scope) use ($user, $role) {
            $scope->whereHas('assignments', fn (Builder $loans) => $loans
                ->where('user_id', $user->id)
                ->whereNull('returned_at'));

            if ($role === 'technician') {
                // Asset::tickets() excludes unlinked pairs.
                $scope->orWhereHas('tickets', fn (Builder $tickets) => $tickets
                    ->where('tickets.assigned_to', $user->id))
                    ->orWhereHas('maintenanceRecords', fn (Builder $work) => $work
                        ->where('technician_id', $user->id)
                        ->whereNull('completed_at'));
            }
        });
    }

    public static function filtered(User $user, array $filters): Builder
    {
        $query = self::visibleTo($user);
        foreach (['category_id', 'location_id', 'status', 'condition'] as $key) {
            if (isset($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }

        if (isset($filters['search'])) {
            $columns = ['asset_tag', 'name', 'manufacturer', 'model'];
            if ($user->can('viewPrivateDetails', Asset::class)) {
                $columns[] = 'serial_number';
            }

            // LOCATE treats percent and underscore as literal inventory characters.
            $query->where(function (Builder $search) use ($columns, $filters) {
                foreach ($columns as $column) {
                    $search->orWhereRaw("LOCATE(?, `{$column}`) > 0", [$filters['search']]);
                }
            });
        }

        return $query->orderByDesc('id');
    }
}
