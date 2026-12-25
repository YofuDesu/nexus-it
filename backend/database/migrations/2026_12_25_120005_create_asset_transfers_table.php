<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE asset_transfers (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                asset_id BIGINT UNSIGNED NOT NULL,
                from_location_id BIGINT UNSIGNED NOT NULL,
                to_location_id BIGINT UNSIGNED NOT NULL,
                transferred_by BIGINT UNSIGNED NOT NULL,
                transferred_at DATETIME(6) NOT NULL,
                reason VARCHAR(255) NOT NULL,
                INDEX ix_transfer_history (asset_id, transferred_at, id),
                INDEX ix_transfer_from (from_location_id, transferred_at),
                INDEX ix_transfer_to (to_location_id, transferred_at),
                FOREIGN KEY (asset_id) REFERENCES assets (id),
                FOREIGN KEY (from_location_id) REFERENCES locations (id),
                FOREIGN KEY (to_location_id) REFERENCES locations (id),
                FOREIGN KEY (transferred_by) REFERENCES users (id),
                CONSTRAINT ck_transfer_move CHECK (from_location_id <> to_location_id),
                CONSTRAINT ck_transfer_reason CHECK (CHAR_LENGTH(TRIM(reason)) > 0)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_transfers');
    }
};
