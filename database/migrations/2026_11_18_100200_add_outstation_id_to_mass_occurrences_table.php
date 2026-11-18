<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where one dated Mass is said. Copied from its rule when generated, and set
 * directly on a special Mass. Kept on the occurrence rather than read through
 * the rule because a special Mass has no rule, and a booked Mass must keep the
 * place it was booked at. Null is the parish church.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mass_occurrences', function (Blueprint $table) {
            $table->foreignId('outstation_id')->nullable()->after('mass_rule_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mass_occurrences', function (Blueprint $table) {
            $table->dropConstrainedForeignId('outstation_id');
        });
    }
};
