<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A cover picture for a homily, from the image library. It is what the card
 * and the page show; a homily without one falls back to its recording's
 * thumbnail, and one with neither shows the plain cover.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mass_occurrences', function (Blueprint $table) {
            $table->string('homily_image', 500)->nullable()->after('homily');
        });
    }

    public function down(): void
    {
        Schema::table('mass_occurrences', function (Blueprint $table) {
            $table->dropColumn('homily_image');
        });
    }
};
