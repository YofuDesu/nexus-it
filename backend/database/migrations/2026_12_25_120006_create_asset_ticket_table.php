<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE asset_ticket (
                asset_id BIGINT UNSIGNED NOT NULL,
                ticket_id BIGINT UNSIGNED NOT NULL,
                linked_by BIGINT UNSIGNED NOT NULL,
                linked_at DATETIME(6) NOT NULL,
                unlinked_by BIGINT UNSIGNED NULL,
                unlinked_at DATETIME(6) NULL,
                PRIMARY KEY (asset_id, ticket_id),
                INDEX ix_ticket_assets (ticket_id, unlinked_at, asset_id),
                FOREIGN KEY (asset_id) REFERENCES assets (id),
                FOREIGN KEY (ticket_id) REFERENCES tickets (id),
                FOREIGN KEY (linked_by) REFERENCES users (id),
                FOREIGN KEY (unlinked_by) REFERENCES users (id),
                CONSTRAINT ck_link_removal CHECK ((unlinked_at IS NULL AND unlinked_by IS NULL)
                    OR (unlinked_at IS NOT NULL AND unlinked_by IS NOT NULL AND unlinked_at >= linked_at))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_ticket');
    }
};
