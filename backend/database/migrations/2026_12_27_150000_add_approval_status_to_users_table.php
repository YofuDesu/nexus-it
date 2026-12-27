<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Existing accounts and trusted staff provisioning retain access.
            // Public registration explicitly sets pending before the first save.
            $table->string('approval_status', 16)->default('approved');
            $table->index(['approval_status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['approval_status', 'id']);
            $table->dropColumn('approval_status');
        });
    }
};
