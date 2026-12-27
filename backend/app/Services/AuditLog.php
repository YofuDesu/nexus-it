<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AuditLog
{
    // Only server-defined action names and numeric references belong here.
    public static function record(?User $actor, string $module, string $event, ?int $subject = null): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $actor?->id,
            'module' => $module,
            'event' => $event,
            'subject_id' => $subject,
            'created_at' => now()->format('Y-m-d H:i:s.u'),
        ]);
    }
}
