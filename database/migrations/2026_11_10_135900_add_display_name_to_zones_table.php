<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A zone keeps its number - "Zone 3" - and may also carry a name the parish
 * knows it by, such as "St. Peter's". The public site shows the name where
 * there is one; staff screens show both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('zones', function (Blueprint $table) {
            $table->string('display_name', 120)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('zones', function (Blueprint $table) {
            $table->dropColumn('display_name');
        });
    }
};
