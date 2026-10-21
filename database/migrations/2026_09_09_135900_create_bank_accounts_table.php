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
        // Where a payer is told to transfer money. One table for every holder:
        // the parish (no owner), a society, a harvest year - any model that keeps
        // money of its own. Polymorphic rather than one column per holder, so a
        // new holder needs no migration.
        //
        // Before transaction_evidence by timestamp, which records which of these a
        // slip says it was paid into.
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();

            $table->nullableMorphs('owner');

            // What the account is for, as a TransactionGroupEnum value - Mass
            // offerings, harvest levies, a project. Null is the holder's general
            // account, used for anything without one of its own.
            $table->string('purpose', 30)->nullable()->index();

            $table->string('bank_name', 120);
            $table->string('account_name', 190);
            $table->string('account_number', 20);
            $table->string('note')->nullable();

            $table->unsignedInteger('flow_order')->default(0);
            $table->boolean('status')->default(StatusDefault::ACTIVE)->index();

            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
    }
};
