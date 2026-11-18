<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Mass keeps its own homily: a title, a line for the cards, the text, who
 * preached it, the livestream link and the recording from the video library.
 * The public "Homilies & reflections" section and the homepage's Watch Homily
 * button read these, not blog posts.
 *
 * The video is a column as well as a usage row: the column is what "the latest
 * Mass with a video" is asked of, the usage row is what keeps the library from
 * deleting a recording a homily still plays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mass_occurrences', function (Blueprint $table) {
            $table->string('homily_title')->nullable()->after('note');
            $table->string('homily_summary', 500)->nullable()->after('homily_title');
            $table->text('homily')->nullable()->after('homily_summary');
            $table->foreignId('homilist_id')->nullable()->after('homily')->constrained('clergy')->nullOnDelete();
            $table->string('live_url', 500)->nullable()->after('homilist_id');
            $table->foreignId('video_id')->nullable()->after('live_url')->constrained()->nullOnDelete();
            $table->boolean('homily_published')->default(false)->after('video_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('mass_occurrences', function (Blueprint $table) {
            $table->dropConstrainedForeignId('video_id');
            $table->dropConstrainedForeignId('homilist_id');
            $table->dropColumn(['homily_title', 'homily_summary', 'homily', 'live_url', 'homily_published']);
        });
    }
};
