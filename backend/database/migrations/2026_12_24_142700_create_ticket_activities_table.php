<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_activities', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ticket_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('actor_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('event', 50);

            $table->string('old_value', 64)->nullable();
            $table->string('new_value', 64)->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['ticket_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_activities');
    }
};