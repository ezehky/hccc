<?php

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
        // The days of an event that differ from its usual hours. Only the
        // exceptions are stored: a three-day event kept at 17:00-19:00 throughout
        // has no rows here at all, and moving it never leaves stale days behind.
        Schema::create('parish_event_days', function (Blueprint $table) {
            $table->id();

            $table->foreignId('parish_event_id')->constrained()->cascadeOnDelete();
            $table->date('event_date');

            // Null keeps the event's own time for that end of the day.
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();

            $table->boolean('is_skipped')->default(false);

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['parish_event_id', 'event_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('parish_event_days');
    }
};
