<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A zone carries everything a society does - an executive, a roll, notices,
 * accounts, inventory, a public page - through a society row of its own,
 * linked here. The zone row stays the answer to "which zone does this person
 * live in"; the linked society is where the zone's life is kept.
 *
 * Every zone that already exists gets its society now, and every parishioner
 * whose account names a zone goes on that zone's roll.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('societies', function (Blueprint $table) {
            $table->foreignId('zone_id')->nullable()->unique()->after('society_group')->constrained()->nullOnDelete();
        });

        $now = now();

        foreach (DB::table('zones')->orderBy('id')->get() as $zone) {
            $slug = $zone->slug;

            if (DB::table('societies')->where('slug', $slug)->exists()) {
                $slug .= '-zone';
            }

            $societyId = DB::table('societies')->insertGetId([
                'name' => $zone->name,
                'slug' => $slug,
                'society_group' => 'zone',
                'zone_id' => $zone->id,
                'summary' => $zone->description,
                'flow_order' => $zone->flow_order,
                'status' => $zone->status,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('users')->where('zone_id', $zone->id)->whereNull('deleted_at')->orderBy('id')
                ->each(fn ($user) => DB::table('society_members')->insert([
                    'society_id' => $societyId,
                    'user_id' => $user->id,
                    'membership_status' => 1,
                    'joined_on' => substr((string) $user->created_at, 0, 10),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
        }
    }

    public function down(): void
    {
        $ids = DB::table('societies')->whereNotNull('zone_id')->pluck('id');

        DB::table('society_members')->whereIn('society_id', $ids)->delete();
        DB::table('societies')->whereIn('id', $ids)->delete();

        Schema::table('societies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('zone_id');
        });
    }
};
