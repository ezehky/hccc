<?php

use App\Enums\PrayerCategoryEnum;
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
        Schema::create('prayers', function (Blueprint $table) {
            $table->id();

            $table->string('prayer_category')->default(PrayerCategoryEnum::ESSENTIAL)->index();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary')->nullable();

            // Editor HTML, sanitised on the way in like a post body.
            $table->longText('content');

            // The weekdays a prayer belongs to, 0 for Sunday to 6 for Saturday -
            // how a set of Rosary mysteries knows it is Tuesday's. Null for a
            // prayer that is said on any day.
            $table->json('prayer_days')->nullable();

            $table->unsignedInteger('flow_order')->default(0);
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
        Schema::dropIfExists('prayers');
    }
};
