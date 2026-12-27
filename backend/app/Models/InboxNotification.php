<?php

namespace App\Models;

use App\Enums\InboxEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InboxNotification extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'event' => InboxEvent::class,
            'read_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    // Apply the ticket visibility rules before counting, paginating or updating.
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $role = $user->role?->slug;
        $query->where('recipient_id', $user->id)
            ->where('audience', $role)
            ->whereNull('revoked_at');

        return match ($role) {
            'administrator' => $query,
            'technician' => $query->whereHas('ticket', fn (Builder $tickets) =>
                $tickets->where('assigned_to', $user->id)),
            'requester' => $query->whereIn('event', [
                InboxEvent::Comment->value, InboxEvent::Priority->value, InboxEvent::Status->value,
            ])->whereHas('ticket', fn (Builder $tickets) =>
                $tickets->where('requester_id', $user->id)),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
