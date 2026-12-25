<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE maintenance_records (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                asset_id BIGINT UNSIGNED NOT NULL,
                ticket_id BIGINT UNSIGNED NULL,
                technician_id BIGINT UNSIGNED NOT NULL,
                opened_by BIGINT UNSIGNED NOT NULL,
                kind VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
                issue TEXT NOT NULL,
                started_at DATETIME(6) NOT NULL,
                completed_at DATETIME(6) NULL,
                completed_by BIGINT UNSIGNED NULL,
                outcome VARCHAR(20) COLLATE utf8mb4_bin NULL,
                work_performed TEXT NULL,
                cost DECIMAL(12,2) NULL,
                active_asset_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN completed_at IS NULL THEN asset_id ELSE NULL END) STORED,
                UNIQUE KEY uq_maintenance_active (active_asset_id),
                INDEX ix_service_tech (technician_id, completed_at, id),
                INDEX ix_service_history (asset_id, started_at, id),
                INDEX ix_service_pair (asset_id, ticket_id),
                FOREIGN KEY (asset_id, ticket_id) REFERENCES asset_ticket (asset_id, ticket_id),
                FOREIGN KEY (asset_id) REFERENCES assets (id),
                FOREIGN KEY (technician_id) REFERENCES users (id),
                FOREIGN KEY (opened_by) REFERENCES users (id),
                FOREIGN KEY (completed_by) REFERENCES users (id),
                CONSTRAINT ck_service_kind CHECK (kind IN ('preventive', 'repair', 'inspection')),
                CONSTRAINT ck_service_issue CHECK (CHAR_LENGTH(TRIM(issue)) > 0),
                CONSTRAINT ck_service_outcome CHECK (outcome IN ('serviced', 'unrepairable')),
                CONSTRAINT ck_service_cost CHECK (cost >= 0),
                CONSTRAINT ck_service_end CHECK ((completed_at IS NULL AND completed_by IS NULL AND outcome IS NULL)
                    OR (completed_at IS NOT NULL AND completed_by IS NOT NULL AND outcome IS NOT NULL
                        AND completed_at >= started_at AND work_performed IS NOT NULL
                        AND CHAR_LENGTH(TRIM(work_performed)) > 0))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_records');
    }
};
