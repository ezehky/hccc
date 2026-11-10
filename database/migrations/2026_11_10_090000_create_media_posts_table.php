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
        Schema::create('media_posts', function (Blueprint $table) {
            $table->id();

            // Whoever on the media team wrote it up. Kept when the account goes.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('title');
            $table->string('slug')->unique();

            // Free text the media team types - "Sunday Mass", "Throne Room
            // Worship", "Youth Retreat" - offered back as suggestions next time,
            // so the same occasion is spelt the same way and can be filtered on.
            $table->string('subject')->nullable()->index();

            // The day it happened. Usually in the past: the photos come after.
            $table->date('held_on')->index();

            // Optional cover, the image library's URL for the picture. The photos
            // and videos themselves are image_usages / video_usages rows.
            $table->string('image')->nullable();

            // Editor HTML, sanitised on the way in like a post body.
            $table->longText('description')->nullable();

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
        Schema::dropIfExists('media_posts');
    }
};
