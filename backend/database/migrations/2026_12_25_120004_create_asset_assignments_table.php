<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE asset_assignments (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                asset_id BIGINT UNSIGNED NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                assigned_by BIGINT UNSIGNED NOT NULL,
                assigned_at DATETIME(6) NOT NULL,
                condition_out VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
                due_on DATE NULL,
                returned_at DATETIME(6) NULL,
                received_by BIGINT UNSIGNED NULL,
                condition_in VARCHAR(20) COLLATE utf8mb4_bin NULL,
                active_asset_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN returned_at IS NULL THEN asset_id ELSE NULL END) STORED,
                UNIQUE KEY uq_assignment_active (active_asset_id),
                INDEX ix_assignment_user (user_id, returned_at, asset_id),
                INDEX ix_assignment_history (asset_id, assigned_at, id),
                INDEX ix_assignment_due (returned_at, due_on),
                FOREIGN KEY (asset_id) REFERENCES assets (id),
                FOREIGN KEY (user_id) REFERENCES users (id),
                FOREIGN KEY (assigned_by) REFERENCES users (id),
                FOREIGN KEY (received_by) REFERENCES users (id),
                CONSTRAINT ck_issue_health CHECK (condition_out IN ('good', 'fair')),
                CONSTRAINT ck_return_health CHECK (condition_in IN ('good', 'fair', 'damaged', 'unusable')),
                CONSTRAINT ck_assignment_return CHECK ((returned_at IS NULL AND received_by IS NULL AND condition_in IS NULL)
                    OR (returned_at IS NOT NULL AND received_by IS NOT NULL
                        AND condition_in IS NOT NULL AND returned_at >= assigned_at)),
                CONSTRAINT ck_assignment_due CHECK (due_on >= DATE(assigned_at))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_assignments');
    }
};
