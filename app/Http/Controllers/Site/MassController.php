<?php

namespace App\Http\Controllers\Site;

use App\Enums\OfficeHourGroupEnum;
use App\Enums\PrayerCategoryEnum;
use App\Http\Controllers\Controller;
use App\Models\MassOccurrence;
use App\Services\AppointmentService;
use App\Services\MassScheduleService;
use App\Services\ParishContentService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MassController extends Controller
{
    public function index(): View
    {
        kSetSiteTitle('mass-liturgy');

        $schedule = app(MassScheduleService::class);

        return view('site.mass.index', [
            'today' => $schedule->forDate(kParishNow()->toDateString()),
            'week' => $schedule->weeklyTemplate(),
            'exceptions' => $schedule->upcomingExceptions(21),
            'homilies' => $schedule->homilies()->limit(3)->get(),
        ]);
    }

    /**
     * Mass times. The permanent weekly schedule and the dated exceptions are shown
     * apart on purpose: "every Monday at 06:00" and "this Monday at 07:00" are
     * different kinds of fact, and mixing them is how people turn up at the wrong
     * time.
     *
     * The published confession prayers ride along beside the confession times,
     * so someone checking when to come can also prepare for it.
     */
    public function times(Request $request): View
    {
        kSetSiteTitle('mass-liturgy', 'mass-times');

        $date = $this->dateFrom($request);
        $schedule = app(MassScheduleService::class);
        $current = CarbonImmutable::parse($date, kParishTimezone());

        return view('site.mass.times', [
            'date' => $date,
            'current' => $current,
            'previous' => $current->subDay()->toDateString(),
            'next' => $current->addDay()->toDateString(),
            'selected' => $schedule->forDate($date),
            'churches' => $schedule->weeklyByChurch(),
            'exceptions' => $schedule->upcomingExceptions(60),
            'catechistHours' => app(AppointmentService::class)->officeHours(OfficeHourGroupEnum::CATECHIST_OFFICE),
            'confessionSchedule' => $schedule->confessionSchedule(),
            'confessionPrayers' => app(ParishContentService::class)
                ->prayerBook(PrayerCategoryEnum::PENANCE)
                ->get(PrayerCategoryEnum::PENANCE->value, collect()),
        ]);
    }

    /**
     * Every published homily, newest Mass first.
     */
    public function homilies(): View
    {
        kSetSiteTitle('mass-liturgy', 'homilies');

        return view('site.mass.homilies', [
            'homilies' => app(MassScheduleService::class)->homilies()->paginate(12),
        ]);
    }

    /**
     * One homily with its recording and livestream link. A draft, or a Mass
     * not yet said, is not found.
     */
    public function homily(MassOccurrence $occurrence): View
    {
        abort_unless($occurrence->hasPublicHomily(), 404);

        kSetSiteTitle('mass-liturgy', $occurrence->homily_title, format: false);

        [$previous, $next] = app(MassScheduleService::class)->homilyNeighbours($occurrence);

        return view('site.mass.homily', [
            'mass' => $occurrence->load('video', 'homilist.user:id,name,vocation'),
            'liturgy' => $occurrence->liturgicalDay(),
            'previous' => $previous,
            'next' => $next,
            'more' => app(MassScheduleService::class)->homilies()->whereKeyNot(array_filter([$occurrence->id, $previous?->id, $next?->id]))->limit(3)->get(),
        ]);
    }

    /**
     * Daily readings, saint of the day and the liturgical calendar.
     *
     * Every word shown comes from a liturgical day the parish has entered and
     * published - nothing is computed, fabricated or scraped. A date with no entry
     * says so.
     * The liturgical calendar is kept apart from Mass times: a feast label never
     * moves or cancels a Mass.
     *
     * The date, the view and the saint search are all query-string values, so the
     * back and forward steppers are plain links and any reading can be shared.
     */
    public function resource(Request $request, string $topic = 'readings'): View
    {
        $topic = \in_array($topic, ['readings', 'saints', 'calendar'], true) ? $topic : 'readings';
        $date = $this->dateFrom($request);
        $q = trim((string) $request->query('q', ''));

        // day | week | month | search for readings and saints; month | week | list for the calendar.
        $views = $topic === 'calendar' ? ['month', 'week', 'list'] : ['day', 'week', 'month', 'search'];
        $view = (string) $request->query('view', '');
        if (! \in_array($view, $views, true) || ($view === 'search' && $topic !== 'saints')) {
            $view = $views[0];
        }

        $title = match ($topic) {
            'saints' => __('Saint of the Day'),
            'calendar' => __('Liturgical Calendar'),
            default => __('Daily Readings'),
        };

        kSetSiteTitle('mass-liturgy', $title);

        $current = CarbonImmutable::parse($date, kParishTimezone());

        // The span the week and month views cover. A month grid is padded out to
        // whole weeks, Sunday first, the way the printed calendar reads.
        $span = match (true) {
            $view === 'week' => [$current->startOfWeek(CarbonImmutable::SUNDAY), $current->endOfWeek(CarbonImmutable::SATURDAY)],
            $topic === 'calendar' && $view === 'month' => [$current->startOfMonth()->startOfWeek(CarbonImmutable::SUNDAY), $current->endOfMonth()->endOfWeek(CarbonImmutable::SATURDAY)],
            default => [$current->startOfMonth(), $current->endOfMonth()],
        };

        // Step back or forward by whatever the current view shows.
        $shift = fn (int $by): string => (match ($view) {
            'week' => $current->addWeeks($by),
            'month', 'list' => $current->startOfMonth()->addMonths($by),
            default => $current->addDays($by),
        })->toDateString();

        $service = app(ParishContentService::class);

        return view('site.mass.resource', [
            'topic' => $topic,
            'route' => "mass.{$topic}",
            'date' => $date,
            'view' => $view,
            'q' => $q,
            'title' => $title,
            'current' => $current,
            'span' => $span,
            'previous' => $shift(-1),
            'next' => $shift(1),
            'day' => $view === 'day' ? $service->liturgicalDay($date) : null,
            'days' => \in_array($view, ['day', 'search'], true) ? collect() : $service->liturgicalDays($span[0]->toDateString(), $span[1]->toDateString()),
            'saints' => $view === 'search' ? $service->saints($q)->limit(30)->get() : collect(),
        ]);
    }

    /**
     * The ?date= being read, or today on the parish clock when it is missing or
     * not a date at all.
     */
    private function dateFrom(Request $request): string
    {
        $date = (string) $request->query('date', '');

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            ? $date
            : kParishNow()->toDateString();
    }
}
