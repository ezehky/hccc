<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A recurring Mass may be said at an outstation. Null is the parish church, so
 * every rule that already exists stays where it was.
 *
 * One Mass per day and time is now one per church: an outstation can have its
 * 08:00 Sunday Mass while the parish church has its own. The database cannot
 * enforce that for the parish church (null never clashes in a unique index), so
 * the schedule screen checks it.
 *
 * The key restricts deletion: an outstation with Masses on the schedule must be
 * hidden, not deleted, or its Masses would quietly move to the parish church.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mass_rules', function (Blueprint $table) {
            $table->dropUnique(['weekday', 'start_time']);
        });

        Schema::table('mass_rules', function (Blueprint $table) {
            $table->foreignId('outstation_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->unique(['outstation_id', 'weekday', 'start_time']);
        });
    }

    public function down(): void
    {
        Schema::table('mass_rules', function (Blueprint $table) {
            $table->dropUnique(['outstation_id', 'weekday', 'start_time']);
            $table->dropConstrainedForeignId('outstation_id');
        });

        Schema::table('mass_rules', function (Blueprint $table) {
            $table->unique(['weekday', 'start_time']);
        });
    }
};
