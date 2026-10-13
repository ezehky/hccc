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
        // A receipt is a rendering of a verified payment, not a second transaction.
        // Issued once per verified payment and never for a pending or rejected one.
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();

            // Sequential within a year. Unique, so two requests racing to issue one get
            // a constraint error instead of two receipts.
            $table->string('number', 40)->unique();
            $table->foreignId('transaction_id')->unique()->constrained()->restrictOnDelete();
            $table->timestamp('issued_at')->useCurrent();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();

            // Frozen at issue. A later refund adds a note beside it, never edits it.
            $table->json('snapshot');

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
