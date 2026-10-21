<?php

use App\Enums\StatusActivity;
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
        Schema::create('parish_events', function (Blueprint $table) {
            $table->id();

            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary')->nullable();
            $table->text('description')->nullable();
            // What the organiser enters: a run of days and the hours most of them
            // keep. A day that keeps other hours, or is skipped, is a row in
            // parish_event_days; a day with no row keeps these.
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('start_time', 5);
            $table->string('end_time', 5)->nullable();

            // Derived on every save from the above - the first day's start and
            // the last day's end as instants - so "upcoming" and "between" stay
            // one indexed comparison instead of a walk over the days.
            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at')->nullable();
            $table->string('location')->nullable();
            $table->string('image')->nullable();
            $table->foreignId('society_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('image_folder_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('video_id')->nullable()->constrained()->nullOnDelete();

            // Whether it is happening, separate from whether it is published.
            $table->tinyInteger('event_status')->default(StatusActivity::SCHEDULED)->index();
            $table->boolean('status')->default(StatusDefault::INACTIVE)->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('parish_events');
    }
};
