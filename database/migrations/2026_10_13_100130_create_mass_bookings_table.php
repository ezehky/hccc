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
        Schema::create('mass_bookings', function (Blueprint $table) {
            $table->id();

            $table->string('reference', 40)->unique();

            // The owner. Null for a walk-in entered at the catechist office, until staff
            // link it to an account.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payer_name', 190);
            $table->string('payer_email', 190)->nullable();
            $table->string('payer_phone', 40)->nullable();

            $table->foreignId('intention_type_id')->constrained()->restrictOnDelete();

            // The wording read at Mass, kept apart from anything private.
            $table->text('intention');
            $table->text('private_note')->nullable();
            $table->boolean('publish_consent')->default(false);

            // The price as it stood at submission - mode, rate, count, currency - so a
            // later rule change never re-prices this booking.
            $table->json('pricing')->nullable();
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('currency', 3)->default('NGN');
            $table->string('payment_method', 50)->nullable(); // TransactionViaEnum

            $table->tinyInteger('status')->default(StatusMassBooking::AWAITING_PAYMENT)->index();

            // The canonical payment. One booking, one ledger row - retries live on the
            // gateway, not as extra payments.
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();

            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note')->nullable();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mass_bookings');
    }
};
