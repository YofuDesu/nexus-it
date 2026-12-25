<?php

namespace App\Policies;

use App\Models\Asset;
use App\Models\User;
use App\Queries\AssetInventory;

class AssetPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role?->slug, ['administrator', 'technician', 'requester'], true);
    }

    public function view(User $user, Asset $asset): bool
    {
        return AssetInventory::visibleTo($user)->whereKey($asset->id)->exists();
    }

    public function viewPrivateDetails(User $user): bool
    {
        return $user->role?->slug === 'administrator';
    }

    public function create(User $user): bool
    {
        return $user->role?->slug === 'administrator';
    }

    public function update(User $user, Asset $asset): bool
    {
        return $user->role?->slug === 'administrator';
    }

    public function manageCustody(User $user, Asset $asset): bool
    {
        return $user->role?->slug === 'administrator';
    }

    public function manageLifecycle(User $user, Asset $asset): bool
    {
        return $user->role?->slug === 'administrator';
    }

    public function listMaintenance(User $user): bool
    {
        return in_array($user->role?->slug, ['administrator', 'technician'], true);
    }

    public function serviceAsset(User $user, Asset $asset): bool
    {
        return $this->manageLifecycle($user, $asset)
            || ($user->role?->slug === 'technician'
                && $asset->openMaintenance()->where('technician_id', $user->id)->exists());
    }

    public function viewFullHistory(User $user, Asset $asset): bool
    {
        return $user->role?->slug === 'administrator';
    }

    public function viewServiceHistory(User $user, Asset $asset): bool
    {
        return $user->role?->slug === 'technician' && (
            $asset->openMaintenance()->where('technician_id', $user->id)->exists()
            || $asset->tickets()->where('tickets.assigned_to', $user->id)->exists()
        );
    }

    public function delete(User $user, Asset $asset): bool
    {
        return false;
    }
}
