<?php

namespace App\Services;

use App\Enums\InboxEvent;
use App\Models\InboxNotification;
use App\Models\User;
use RuntimeException;

class ApprovalInbox
{
    // Run inside the registration transaction. The existing inbox_event_once
    // index enforces one row per recipient, event and applicant.
    public function requested(User $applicant): void
    {
        $admins = User::query()
            ->where('approval_status', 'approved')
            ->whereHas('role', fn ($role) => $role->where('slug', 'administrator'))
            ->pluck('id');

        $rows = $admins->map(fn ($id) => [
            'recipient_id' => $id,
            'audience' => 'administrator',
            'ticket_id' => null,
            'event' => InboxEvent::AccountPending->value,
            'source_id' => $applicant->id,
            'created_at' => now(),
        ])->all();

        if ($rows && ! InboxNotification::query()->insert($rows)) {
            throw new RuntimeException('Unable to save account approval notifications.');
        }
    }

    // A read receipt is personal. An approval or rejection resolves the task for everyone.
    public function resolved(User $applicant): void
    {
        InboxNotification::query()
            ->where('event', InboxEvent::AccountPending->value)
            ->where('source_id', $applicant->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }
}
