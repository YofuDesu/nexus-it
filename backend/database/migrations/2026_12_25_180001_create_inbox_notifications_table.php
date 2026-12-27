<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->string('audience', 32);
            $table->string('event', 40);
            $table->unsignedBigInteger('source_id');
            $table->string('value', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('revoked_at')->nullable();

            $table->unique(['recipient_id', 'event', 'source_id'], 'inbox_event_once');
            $table->index(['recipient_id', 'revoked_at', 'id'], 'inbox_recent');
            $table->index(['recipient_id', 'revoked_at', 'read_at', 'id'], 'inbox_unread');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_notifications');
    }
};
