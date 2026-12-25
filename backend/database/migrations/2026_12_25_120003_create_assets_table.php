<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE assets (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                asset_tag VARCHAR(50) NOT NULL UNIQUE,
                serial_number VARCHAR(100) NULL,
                manufacturer VARCHAR(100) NOT NULL,
                model VARCHAR(120) NOT NULL,
                name VARCHAR(150) NOT NULL,
                category_id BIGINT UNSIGNED NOT NULL,
                location_id BIGINT UNSIGNED NOT NULL,
                status VARCHAR(20) COLLATE utf8mb4_bin NOT NULL DEFAULT 'available',
                `condition` VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
                purchased_on DATE NULL,
                purchase_cost DECIMAL(12,2) NULL,
                warranty_expires_on DATE NULL,
                retired_at DATETIME(6) NULL,
                retirement_reason VARCHAR(255) NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                created_at TIMESTAMP NULL,
                updated_at TIMESTAMP NULL,
                UNIQUE KEY uq_asset_serial (manufacturer, serial_number),
                INDEX ix_assets_status (status, id),
                INDEX ix_assets_category (category_id, status, id),
                INDEX ix_assets_location (location_id, status, id),
                INDEX ix_assets_warranty (warranty_expires_on),
                FOREIGN KEY (category_id) REFERENCES asset_categories (id),
                FOREIGN KEY (location_id) REFERENCES locations (id),
                FOREIGN KEY (created_by) REFERENCES users (id),
                CONSTRAINT ck_asset_tag CHECK (CHAR_LENGTH(TRIM(asset_tag)) > 0),
                CONSTRAINT ck_asset_serial CHECK (serial_number IS NULL OR CHAR_LENGTH(TRIM(serial_number)) > 0),
                CONSTRAINT ck_asset_status CHECK (status IN ('available', 'assigned', 'shared', 'maintenance', 'retired')),
                CONSTRAINT ck_asset_condition CHECK (`condition` IN ('good', 'fair', 'damaged', 'unusable')),
                CONSTRAINT ck_asset_health CHECK (status IN ('maintenance', 'retired') OR `condition` IN ('good', 'fair')),
                CONSTRAINT ck_asset_cost CHECK (purchase_cost >= 0),
                CONSTRAINT ck_asset_warranty CHECK (warranty_expires_on >= purchased_on),
                CONSTRAINT ck_asset_retirement CHECK ((status = 'retired' AND retired_at IS NOT NULL AND retirement_reason IS NOT NULL
                    AND CHAR_LENGTH(TRIM(retirement_reason)) > 0)
                    OR (status <> 'retired' AND retired_at IS NULL AND retirement_reason IS NULL))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
