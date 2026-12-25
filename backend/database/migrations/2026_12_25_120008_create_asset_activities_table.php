<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE asset_activities (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                asset_id BIGINT UNSIGNED NOT NULL,
                actor_id BIGINT UNSIGNED NOT NULL,
                event VARCHAR(50) COLLATE utf8mb4_bin NOT NULL,
                changes JSON NOT NULL,
                created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                INDEX ix_activity_asset (asset_id, created_at, id),
                INDEX ix_activity_actor (actor_id, created_at, id),
                FOREIGN KEY (asset_id) REFERENCES assets (id),
                FOREIGN KEY (actor_id) REFERENCES users (id),
                CONSTRAINT ck_asset_event CHECK (event IN ('registered', 'details_updated', 'assigned', 'returned', 'shared_deployed', 'shared_withdrawn', 'transferred', 'maintenance_started', 'maintenance_completed', 'ticket_linked', 'ticket_unlinked', 'retired'))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_activities');
    }
};
