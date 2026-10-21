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
        // What one payment was for. A payment may be split, and the shares always sum
        // to the payment's amount - PaymentAllocationService refuses anything else.
        // Reports total purposes from here and count payments from transactions, so a
        // split payment is never counted twice.
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();

            // Restricted: money is never deleted, so neither is what it was for.
            $table->foreignId('transaction_id')->constrained()->restrictOnDelete();

            $table->string('allocation_group', 50)->index(); // TransactionGroupEnum

            // The booking, project or harvest year this share pays for.
            $table->nullableMorphs('allocatable');

            $table->unsignedBigInteger('amount');

            // Attribution, by id and by the name it had at the time. A society renamed
            // next year must not rewrite who paid this year's levy.
            $table->foreignId('harvest_year_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('society_id')->nullable()->constrained()->nullOnDelete();
            $table->string('society_name', 190)->nullable();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('zone_name', 190)->nullable();

            // The pledge this share redeems. The share is still allocated to the
            // pledge's own target, so a project's progress counts pledge money
            // without knowing pledges exist.
            $table->foreignId('pledge_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
    }
};
