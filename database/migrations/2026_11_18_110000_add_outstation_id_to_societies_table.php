<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A society may belong to an outstation, in one of two ways:
 *
 *  - filed under OUTSTATION, it is the outstation's own community - its
 *    catechist and executive, its roll, notices and accounts - kept in step
 *    with the outstation by OutstationService, the way a zone keeps one;
 *  - filed under anything else, it is a society of that station, the CWO
 *    that meets there rather than at the parish church.
 *
 * Null is the parish's own, as every society has been until now.
 *
 * Deleting an outstation is refused while anything here points to it, so a
 * station's societies and history are never quietly made parish-wide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('societies', function (Blueprint $table) {
            $table->foreignId('outstation_id')->nullable()->after('zone_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('societies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('outstation_id');
        });
    }
};
