<?php

use App\Enums\StatusDefault;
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
        // The recurring template - which weekday and time normally has a Mass. Booking
        // never happens against a rule, only against the concrete occurrences the
        // generator lays down from it.
        Schema::create('mass_rules', function (Blueprint $table) {
            $table->id();

            // 0 is Sunday, as Carbon's dayOfWeek counts it.
            $table->unsignedTinyInteger('weekday')->index();

            // Parish-local wall-clock time, HH:MM in Africa/Lagos.
            $table->string('start_time', 5);
            $table->string('label')->nullable();

            // Intentions this Mass accepts. Null is unlimited, which is the normal case:
            // a Mass is not an appointment slot.
            $table->unsignedInteger('capacity')->nullable();

            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->boolean('status')->default(StatusDefault::ACTIVE)->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['weekday', 'start_time']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mass_rules');
    }
};
