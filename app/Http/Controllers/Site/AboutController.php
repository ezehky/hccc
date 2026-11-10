<?php

namespace App\Http\Controllers\Site;

use App\Enums\ClergyGroupEnum;
use App\Http\Controllers\Controller;
use App\Models\HistoryMilestone;
use App\Services\ParishContentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AboutController extends Controller
{
    public function index(): View
    {
        kSetSiteTitle('about');

        $service = app(ParishContentService::class);

        $activities = $service->mediaPosts()->limit(3)->get();

        return view('site.about.index', [
            'milestones' => HistoryMilestone::query()->active()->chronological()->limit(4)->get(),
            'clergy' => $service->clergy(ClergyGroupEnum::CURRENT),
            'activities' => $activities,
            'activityCovers' => $activities->mapWithKeys(fn ($activity) => [$activity->id => $service->mediaPostCover($activity)]),
        ]);
    }

    /**
     * The whole history, optionally one decade of it - "?decade=1990" for the
     * 1990s. Anything that is not a year reads as no filter at all.
     */
    public function history(Request $request): View
    {
        kSetSiteTitle('about', 'history');

        $decade = preg_match('/^\d{4}$/', (string) $request->query('decade')) ? (string) $request->query('decade') : null;

        return view('site.about.history', [
            'decade' => $decade,
            'milestones' => HistoryMilestone::query()
                ->active()
                ->when($decade, fn ($query) => $query->whereBetween('year', [(int) $decade, (int) $decade + 9]))
                ->chronological()
                ->get(),
            'decades' => HistoryMilestone::query()->active()->pluck('year')
                ->map(fn ($year) => intdiv((int) $year, 10) * 10)
                ->unique()->sort()->values()->all(),
        ]);
    }

    /**
     * Two routes, one screen: current clergy at /about/clergy, past priests and
     * local ordinaries at /about/leadership-history. The route default picks which,
     * so a past tenure never shares a list with somebody serving now.
     */
    public function clergy(string $group = 'current'): View
    {
        $group = $group === 'past' ? 'past' : 'current';

        kSetSiteTitle('about', $group === 'past' ? 'leadership-history' : 'clergy');

        $service = app(ParishContentService::class);

        return view('site.about.clergy', [
            'group' => $group,
            'sections' => $group === 'past'
                ? [
                    ClergyGroupEnum::PAST->label() => $service->clergy(ClergyGroupEnum::PAST),
                    ClergyGroupEnum::ORDINARY->label() => $service->clergy(ClergyGroupEnum::ORDINARY),
                ]
                : [ClergyGroupEnum::CURRENT->label() => $service->clergy(ClergyGroupEnum::CURRENT)],
        ]);
    }
}
