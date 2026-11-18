<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Where the activity is or was streamed, for a "Watch live" button on its
     * page. The recording, once uploaded, goes in the video library as before.
     */
    public function up(): void
    {
        Schema::table('media_posts', function (Blueprint $table) {
            $table->string('live_url', 255)->nullable()->after('held_on');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('media_posts', function (Blueprint $table) {
            $table->dropColumn('live_url');
        });
    }
};
