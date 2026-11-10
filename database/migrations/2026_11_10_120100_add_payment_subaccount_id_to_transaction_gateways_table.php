<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The subaccount a checkout was split with, when it was, so a receipt or a
     * dispute can say who was paid.
     */
    public function up(): void
    {
        Schema::table('transaction_gateways', function (Blueprint $table) {
            $table->foreignId('payment_subaccount_id')->nullable()->after('vendor')
                ->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaction_gateways', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_subaccount_id');
        });
    }
};
