<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Events that are no longer suggested. Contains only the ID of the event, never its content.
        Schema::create('google_calendar_handled_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->string('event_id', 1024);
            // Time entry that was created from the event, null if the event was dismissed.
            // Deleting the time entry deletes this row, so that the event is suggested again.
            $table->uuid('time_entry_id')->nullable()->index();
            $table->foreign('time_entry_id')
                ->references('id')
                ->on('time_entries')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->timestamps();
            $table->unique(['user_id', 'event_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('google_calendar_handled_events');
    }
};
