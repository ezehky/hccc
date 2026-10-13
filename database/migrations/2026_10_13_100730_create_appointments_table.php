<?php

use App\Enums\StatusAppointment;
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
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();

            $table->string('reference', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('office_service_id')->constrained()->restrictOnDelete();

            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at');

            $table->tinyInteger('status')->default(StatusAppointment::PENDING)->index();

            // Private. Seen by the provider and office staff, never on any calendar.
            $table->text('reason')->nullable();
            $table->string('contact_phone', 40)->nullable();

            // "service:start" while the appointment holds its slot, null once it lets
            // go. Unique, so two people submitting the same slot at the same moment get
            // one appointment and one constraint error - the database is the lock.
            $table->string('slot_key', 80)->nullable()->unique();

            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('staff_note')->nullable();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
