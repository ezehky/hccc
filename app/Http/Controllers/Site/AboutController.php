<?php

namespace App\Http\Controllers\Site;

use App\Enums\ClergyGroupEnum;
use App\Enums\ClergyRankEnum;
use App\Http\Controllers\Controller;
use App\Models\Clergy;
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
            'clergy' => $service->clergy(ClergyRankEnum::PRIEST, ClergyGroupEnum::CURRENT),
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
     * One person with the whole of his bio. Previous and next stay among those
     * of the same rank who served at the same time - serving now, or before -
     * in the order the parish set.
     */
    public function clergyMember(Clergy $clergy): View
    {
        abort_unless($clergy->status->isActive(), 404);

        kSetSiteTitle('parish', 'clergy', $clergy->displayName());

        $people = app(ParishContentService::class)->clergy($clergy->clergy_rank, $clergy->clergy_group);
        $position = $people->search(fn (Clergy $person) => $person->id === $clergy->id);

        return view('site.about.clergy-member', [
            'person' => $clergy,
            'previous' => $position > 0 ? $people->get($position - 1) : null,
            'next' => $position !== false ? $people->get($position + 1) : null,
        ]);
    }
}
