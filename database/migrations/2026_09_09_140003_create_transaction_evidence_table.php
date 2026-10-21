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
        // What somebody uploaded to prove a bank transfer happened. Kept out of
        // the image library on purpose: a payment slip is not a reusable asset and
        // has no business appearing in a picker next to somebody's banners.
        Schema::create('transaction_evidence', function (Blueprint $table) {
            $table->id();

            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();

            // A path on the private local disk, never the public one. Served only
            // through an authorized download route — see EvidenceService.
            $table->string('evidence');
            $table->string('narration')->nullable();

            // What the payer says they sent, checked against the bank statement,
            // not against the picture.
            $table->unsignedBigInteger('claimed_amount')->nullable();
            $table->date('transfer_date')->nullable();
            $table->string('bank_reference', 190)->nullable();

            // The account the payer was shown, and so says they paid into - what
            // finance checks the statement of.
            $table->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();

            // A rejected slip stays on file beside its replacement, so the history
            // of a disputed transfer can be read back in order.
            $table->tinyInteger('review_status')->default(0)->index(); // StatusTransferReview
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_evidence');
    }
};
