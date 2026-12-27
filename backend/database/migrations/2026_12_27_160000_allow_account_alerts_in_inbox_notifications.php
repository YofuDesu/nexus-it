<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_notifications', function (Blueprint $table) {
            // Keep the existing ticket foreign key and its cascading delete.
            $table->unsignedBigInteger('ticket_id')->nullable()->change();
            $table->index(['event', 'source_id'], 'inbox_source');
        });
    }

    public function down(): void
    {
        // Ticket notifications and account decisions are independent of these alerts.
        DB::table('inbox_notifications')->where('event', 'account_pending')->delete();
        Schema::table('inbox_notifications', function (Blueprint $table) {
            $table->dropIndex('inbox_source');
            $table->unsignedBigInteger('ticket_id')->nullable(false)->change();
        });
    }
};
