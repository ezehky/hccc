<?php

namespace App\Http\Controllers\Site;

use App\Enums\PrayerCategoryEnum;
use App\Http\Controllers\Controller;
use App\Models\Prayer;
use App\Services\ParishContentService;
use Illuminate\View\View;

class PrayerController extends Controller
{
    /**
     * The whole prayer book, a section per category, with today's Rosary
     * mysteries lifted to the top so nobody has to remember which day is which.
     */
    public function index(): View
    {
        kSetSiteTitle('mass', 'prayers');

        $service = app(ParishContentService::class);

        return view('site.prayers.index', [
            'sections' => $service->prayerBook(),
            'rosary' => $service->rosaryForDay(),
        ]);
    }

    /**
     * One prayer, with the rest of its section beside it - the next station,
     * the other mysteries - so a devotion can be followed page by page.
     */
    public function show(Prayer $prayer): View
    {
        abort_unless($prayer->status->isActive(), 404);

        kSetSiteTitle('mass', $prayer->title);

        $section = app(ParishContentService::class)->prayerBook()->get($prayer->prayer_category->value, collect());
        $position = $section->search(fn (Prayer $item) => $item->id === $prayer->id);

        return view('site.prayers.show', [
            'prayer' => $prayer,
            'category' => $prayer->prayer_category,
            'section' => $section,
            'previous' => $position > 0 ? $section->get($position - 1) : null,
            'next' => $position !== false ? $section->get($position + 1) : null,
            'isToday' => $prayer->prayer_category === PrayerCategoryEnum::ROSARY && $prayer->isForDay(kParishNow()->dayOfWeek),
        ]);
    }
}
