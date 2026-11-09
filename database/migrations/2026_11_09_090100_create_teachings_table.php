<?php

use App\Enums\StatusDefault;
use App\Enums\TeachingCategoryEnum;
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
        Schema::create('teachings', function (Blueprint $table) {
            $table->id();

            $table->string('teaching_category')->default(TeachingCategoryEnum::CATECHISM)->index();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary')->nullable();

            // Optional cover, the image library's URL for the picture.
            $table->string('image')->nullable();

            // Editor HTML, sanitised on the way in like a post body.
            $table->longText('content');

            // Lessons are read in order, so the order is set by hand, not by date.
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
        Schema::dropIfExists('teachings');
    }
};
