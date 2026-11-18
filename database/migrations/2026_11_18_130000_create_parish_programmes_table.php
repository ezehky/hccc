<?php

use App\Enums\StatusDefault;
use App\Services\SiteConfigurationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The parish's standing programme: confession and adoration times, catechism
 * classes, Bible study, the healing service, the marriage course and the rest.
 * Each row recurs every day, on chosen weekdays, or on one weekday a month.
 *
 * The confession and adoration rows that lived in Parish settings
 * (parish.confession_schedule) are carried across, so nothing the parish
 * entered there is lost. A parish that never saved its settings was being
 * shown the three standard rows, and gets those.
 *
 * An outstation with programmes cannot be deleted - its key restricts it -
 * so a station's classes never quietly move to the parish church.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parish_programmes', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('programme_group', 30)->index();
            $table->string('programme_repeat', 20);
            // Weekly: the weekdays, 0 = Sunday. Monthly: which week (1-4, or -1
            // for the last) and which weekday.
            $table->json('weekdays')->nullable();
            $table->tinyInteger('month_week')->nullable();
            $table->unsignedTinyInteger('month_weekday')->nullable();
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->string('time_note')->nullable();
            $table->foreignId('outstation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('venue')->nullable();
            $table->string('audience')->nullable();
            $table->string('note')->nullable();
            $table->string('online_url', 500)->nullable();
            $table->unsignedInteger('flow_order')->default(0);
            $table->boolean('status')->default(StatusDefault::ACTIVE)->index();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        $this->carryConfessionSchedule();
    }

    public function down(): void
    {
        Schema::dropIfExists('parish_programmes');
    }

    protected function carryConfessionSchedule(): void
    {
        $saved = (array) (app(SiteConfigurationService::class)->getConfigs(raw: true) ?: []);
        $parish = (array) ($saved['parish'] ?? []);

        $rows = \array_key_exists('confession_schedule', $parish)
            ? (array) $parish['confession_schedule']
            : [
                ['title' => 'Adoration', 'day' => 'daily', 'note' => 'Before the morning Mass.'],
                ['title' => 'Confession', 'day' => 'daily', 'note' => 'After every Mass - meet the priest at the sacristy.'],
                ['title' => 'Confession', 'day' => '6', 'note' => 'After the morning Mass - the main weekly confessions.'],
            ];

        $now = now();

        foreach (array_values($rows) as $order => $row) {
            if (! \is_array($row) || blank($row['title'] ?? null)) {
                continue;
            }

            $daily = ($row['day'] ?? 'daily') === 'daily';

            DB::table('parish_programmes')->insert([
                'title' => (string) $row['title'],
                'programme_group' => str_contains(mb_strtolower((string) $row['title']), 'confess') ? 'confession' : 'adoration',
                'programme_repeat' => $daily ? 'daily' : 'weekly',
                'weekdays' => $daily ? null : json_encode([(int) $row['day']]),
                'time_note' => filled($row['note'] ?? null) ? (string) $row['note'] : null,
                'flow_order' => $order,
                'status' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
