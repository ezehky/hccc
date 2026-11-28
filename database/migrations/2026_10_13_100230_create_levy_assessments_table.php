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
        Schema::create('levy_assessments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('harvest_year_id')->constrained()->cascadeOnDelete();

            // The obligation subject: a society or a zone. Until a row exists here,
            // nobody is described as owing anything.
            $table->morphs('assessable');

            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('NGN');
            $table->date('due_on')->nullable();
            $table->string('note')->nullable();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            // Named by hand: the generated name runs past MySQL's 64-character limit.
            $table->unique(['harvest_year_id', 'assessable_type', 'assessable_id'], 'levy_assessments_year_assessable_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('levy_assessments');
    }
};
