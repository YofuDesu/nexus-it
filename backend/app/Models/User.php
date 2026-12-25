<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function knowledgeArticles(): HasMany
    {
        return $this->hasMany(KnowledgeArticle::class, 'author_id');
    }

    public function requestedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'requester_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to');
    }

    public function ticketComments(): HasMany
    {
        return $this->hasMany(TicketComment::class, 'user_id');
    }

    public function ticketActivities(): HasMany
    {
        return $this->hasMany(TicketActivity::class, 'actor_id');
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function assetAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    public function currentAssetAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class)->whereNull('returned_at');
    }

    public function registeredAssets(): HasMany
    {
        return $this->hasMany(Asset::class, 'created_by');
    }

    public function issuedAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'assigned_by');
    }

    public function receivedAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'received_by');
    }

    public function assetTransfers(): HasMany
    {
        return $this->hasMany(AssetTransfer::class, 'transferred_by');
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class, 'technician_id');
    }

    public function openedMaintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class, 'opened_by');
    }

    public function completedMaintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class, 'completed_by');
    }

    public function assetActivities(): HasMany
    {
        return $this->hasMany(AssetActivity::class, 'actor_id');
    }
}
