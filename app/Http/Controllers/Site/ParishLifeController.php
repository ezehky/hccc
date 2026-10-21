<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\MassOccurrence;
use App\Services\HarvestService;
use App\Services\ParishContentService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ParishLifeController extends Controller
{
    public function index(): View
    {
        kSetSiteTitle('parish-life');

        $service = app(ParishContentService::class);

        return view('site.parish-life', [
            'notices' => $service->notices()->limit(4)->get(),
            'events' => $service->upcomingEvents()->limit(6)->get(),
            'harvest' => app(HarvestService::class)->current(),
            'vacancies' => $service->openVacancies(),
        ]);
    }

    /**
     * The parish calendar, as a list - the accessible form a month grid falls back
     * to on a phone anyway. Masses and events are separate sources with their own
     * filter. Appointments are never a source: a private meeting with a priest has
     * no business on a public calendar, not even as "busy".
     */
    public function calendar(Request $request): View
    {
        kSetSiteTitle('parish-life', 'calendar');

        $month = (string) $request->query('month', '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = kParishNow()->format('Y-m');
        }

        // Both sources are on unless the query string turns one off, so a bare
        // /calendar shows everything.
        $showMasses = $request->boolean('masses', true);
        $showEvents = $request->boolean('events', true);

        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', kParishTimezone())->startOfMonth();
        $from = $start->toDateString();
        $until = $start->endOfMonth()->toDateString();

        $masses = $showMasses
            ? MassOccurrence::query()->whereDate('mass_date', '>=', $from)->whereDate('mass_date', '<=', $until)->chronological()->get()->groupBy(fn ($mass) => $mass->mass_date->toDateString())
            : collect();

        $events = $showEvents
            ? app(ParishContentService::class)->eventDaysBetween($from, $until)
            : collect();

        $days = collect(array_unique([...$masses->keys(), ...$events->keys()]))
            ->sort()
            ->filter(fn ($date) => $date >= kParishNow()->toDateString() || $start->isBefore(kParishNow()->startOfMonth()))
            ->mapWithKeys(fn ($date) => [$date => ['masses' => $masses[$date] ?? collect(), 'events' => $events[$date] ?? collect()]]);

        return view('site.calendar', [
            'month' => $month,
            'start' => $start,
            'previous' => $start->subMonth()->format('Y-m'),
            'next' => $start->addMonth()->format('Y-m'),
            'masses' => $showMasses,
            'events' => $showEvents,
            'days' => $days,
        ]);
    }
}
