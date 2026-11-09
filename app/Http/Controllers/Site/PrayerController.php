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
     * The controller's one job - the list is the Livewire page
     * pages::site.prayers.index - so it is invokable.
     *
     * One prayer, with the rest of its section beside it - the next station,
     * the other mysteries - so a devotion can be followed page by page.
     */
    public function __invoke(Prayer $prayer): View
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
