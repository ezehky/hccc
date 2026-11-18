<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Where the event is streamed - a YouTube, Facebook or Mixlr link - so the
     * event page and the homepage card can offer "Watch live".
     */
    public function up(): void
    {
        Schema::table('parish_events', function (Blueprint $table) {
            $table->string('live_url', 255)->nullable()->after('location');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('parish_events', function (Blueprint $table) {
            $table->dropColumn('live_url');
        });
    }
};
