<?php

use App\Enums\LiturgicalColourEnum;
use App\Enums\LiturgicalRankEnum;
use App\Enums\LiturgySourceEnum;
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
        Schema::create('liturgical_days', function (Blueprint $table) {
            $table->id();

            // One row per date. Entered by the parish from an approved ordo, never
            // computed or scraped, so the public pages show only what was checked.
            $table->date('liturgical_date')->unique();
            $table->string('title', 190); // Tuesday of the Twenty-Seventh Week in Ordinary Time
            $table->string('day_rank', 20)->default(LiturgicalRankEnum::WEEKDAY);
            $table->string('liturgical_colour', 20)->default(LiturgicalColourEnum::GREEN);

            // Citations always; the text only where the parish holds the right to
            // reproduce it. An empty text shows the citation alone.
            $table->string('first_reading', 120)->nullable();
            $table->text('first_reading_text')->nullable();
            $table->string('psalm', 120)->nullable();
            $table->text('psalm_text')->nullable();
            $table->string('second_reading', 120)->nullable();
            $table->text('second_reading_text')->nullable();
            // The Gospel acclamation - the Alleluia, or the verse that stands in
            // for it in Lent. Only the USCCB feed carries it.
            $table->string('alleluia', 120)->nullable();
            $table->text('alleluia_text')->nullable();
            $table->string('gospel', 120)->nullable();
            $table->text('gospel_text')->nullable();

            // The day's Gospel in one line, for the homepage hero. The feed sends
            // it as the title of its commentary; the parish can write its own.
            $table->string('gospel_theme')->nullable();

            $table->string('saint_name', 190)->nullable();
            $table->text('saint_summary')->nullable();
            $table->string('saint_image')->nullable();
            $table->text('saint_prayer')->nullable();

            // A reflection on the day's Gospel - the parish's own, or the
            // commentary the readings feed carries, credited to its author.
            $table->text('reflection')->nullable();
            $table->string('reflection_author', 190)->nullable();

            $table->string('content_source', 20)->default(LiturgySourceEnum::MANUAL);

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
        Schema::dropIfExists('liturgical_days');
    }
};
