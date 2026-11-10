<?php

use App\Enums\ClergyGroupEnum;
use App\Enums\ClergyRankEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The clergy page used to have three lists - current clergy, past priests
     * and "local ordinaries" - which mixed what somebody is with when they
     * served. Rank now answers the first, and clergy_group is left with only
     * current or past.
     *
     * The old ordinaries become archbishops: still serving when no end of
     * tenure was entered, past when one was.
     */
    public function up(): void
    {
        Schema::table('clergy', function (Blueprint $table) {
            $table->string('clergy_rank', 20)->default(ClergyRankEnum::PRIEST->value)->index()->after('position');
        });

        DB::table('clergy')->where('clergy_group', 'ordinary')->update([
            'clergy_rank' => ClergyRankEnum::ARCHBISHOP->value,
            'clergy_group' => DB::raw("CASE WHEN tenure_end IS NULL OR tenure_end = '' THEN '".ClergyGroupEnum::CURRENT->value."' ELSE '".ClergyGroupEnum::PAST->value."' END"),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('clergy')->whereIn('clergy_rank', [ClergyRankEnum::ARCHBISHOP->value, ClergyRankEnum::BISHOP->value])
            ->update(['clergy_group' => 'ordinary']);

        Schema::table('clergy', function (Blueprint $table) {
            $table->dropColumn('clergy_rank');
        });
    }
};
