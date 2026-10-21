<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\HarvestYear;
use App\Services\HarvestService;
use App\Services\ParishContentService;
use Illuminate\View\View;

class HarvestController extends Controller
{
    /**
     * A harvest year. /harvest is the year an administrator marked current;
     * /harvest/{year} is any published year, current or archived. Nothing here is
     * keyed to the calendar year - a harvest that runs into January is still the
     * same harvest.
     */
    public function year(?int $harvestYear = null): View
    {
        $service = app(HarvestService::class);

        $harvest = $harvestYear
            ? HarvestYear::query()->active()->where('year', $harvestYear)->firstOrFail()
            : $service->current();

        kSetSiteTitle('parish-life', $harvest ? 'harvest-'.$harvest->year : 'harvest');

        return view('site.harvest.year', [
            'harvest' => $harvest,
            'programme' => $harvest?->activities()->inProgrammeOrder()->get() ?? collect(),
            'committee' => $harvest?->committee()->active()->with('user:id,name')->inFlowOrder()->get() ?? collect(),
            'next' => $harvest ? $service->nextActivity($harvest) : null,
            'progress' => $harvest?->show_progress ? $service->verifiedTotal($harvest) : null,
            'photos' => $harvest?->gallery ? app(ParishContentService::class)->albumImages($harvest->gallery)->limit(8)->get() : collect(),
        ]);
    }

    public function archive(): View
    {
        kSetSiteTitle('parish-life', 'harvest-archive');

        return view('site.harvest.archive', [
            'years' => HarvestYear::query()->active()->orderByDesc('year')->get(),
        ]);
    }

    public function activity(int $harvestYear, string $slug): View
    {
        $harvest = HarvestYear::query()->active()->where('year', $harvestYear)->firstOrFail();
        $activity = $harvest->activities()->where('slug', $slug)->with('society', 'zone', 'video')->firstOrFail();

        kSetSiteTitle('parish-life', $activity->title);

        return view('site.harvest.activity', [
            'harvest' => $harvest,
            'activity' => $activity,
            'photos' => $activity->gallery ? app(ParishContentService::class)->albumImages($activity->gallery)->limit(24)->get() : collect(),
        ]);
    }
}
