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
        // A promise to give: a person, a society or a zone pledging an amount
        // towards a project, a harvest or the parish, at a launching or a
        // thanksgiving. What has been redeemed is never stored - it is the sum of
        // the confirmed payment allocations that carry this pledge's id, read
        // fresh, so a rejected transfer or a refund corrects it by itself.
        //
        // Before payment_allocations by timestamp, which points back here.
        Schema::create('pledges', function (Blueprint $table) {
            $table->id();

            // Who pledged: a User, a Society or a Zone.
            $table->morphs('pledger');

            // What for: a Project, a HarvestYear, a HarvestActivity, a
            // ParishEvent. Null is the parish in general.
            $table->nullableMorphs('pledgeable');

            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('NGN');
            $table->date('pledged_on');
            $table->date('due_on')->nullable();
            $table->string('note')->nullable();

            // Withdrawn by the pledger or written off. Kept, so the launching's
            // total still shows what was promised on the day.
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pledges');
    }
};
