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
        Schema::table('prayers', function (Blueprint $table) {
            // Optional cover, the image library's URL for the picture - the same
            // column the history and clergy editors write.
            $table->string('image')->nullable()->after('summary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('prayers', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }
};
