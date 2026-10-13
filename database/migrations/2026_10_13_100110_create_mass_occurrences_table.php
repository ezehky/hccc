<?php

use App\Enums\StatusMassOccurrence;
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
        Schema::create('mass_occurrences', function (Blueprint $table) {
            $table->id();

            // Null for a special Mass added by hand. Kept on a rule-made occurrence so a
            // regenerate can recognise it rather than laying down a duplicate.
            $table->foreignId('mass_rule_id')->nullable()->constrained()->nullOnDelete();

            $table->date('mass_date')->index();

            // The effective local time, and what it was before any move. A moved Mass
            // keeps its id, so the intentions attached to it stay attached.
            $table->string('start_time', 5);
            $table->string('original_time', 5)->nullable();

            // The same moment as a UTC instant, for comparisons and cutoffs.
            $table->timestamp('starts_at')->index();

            $table->boolean('is_special')->default(false);
            $table->string('title')->nullable();
            $table->unsignedInteger('capacity')->nullable();

            // The public notice shown beside a moved or cancelled Mass.
            $table->string('note')->nullable();

            $table->tinyInteger('status')->default(StatusMassOccurrence::SCHEDULED)->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            // The generator's idempotency key. A special Mass has no rule, and null
            // never collides, so any number of specials can share a date.
            $table->unique(['mass_rule_id', 'mass_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mass_occurrences');
    }
};
