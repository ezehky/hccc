<?php

use App\Enums\StatusMassBooking;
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
        Schema::create('mass_booking_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('mass_booking_id')->constrained()->cascadeOnDelete();

            // Restricted: an occurrence with intentions on it is never deleted, only
            // cancelled, so the history of what was booked survives.
            $table->foreignId('mass_occurrence_id')->constrained()->restrictOnDelete();

            $table->tinyInteger('status')->default(StatusMassBooking::AWAITING_PAYMENT)->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['mass_booking_id', 'mass_occurrence_id']);
            $table->index(['mass_occurrence_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mass_booking_items');
    }
};
