<?php

namespace App\Http\Controllers\Site;

use App\Enums\OfficeHourGroupEnum;
use App\Http\Controllers\Controller;
use App\Models\Image;
use App\Services\AppointmentService;
use App\Services\BlogService;
use App\Services\HarvestService;
use App\Services\MassScheduleService;
use App\Services\ParishContentService;
use App\Services\SiteConfigurationService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class HomeController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request)
    {
        kSetSiteTitle('home');

        $latestPosts = app(BlogService::class)->publishedQuery()->limit(3)->get();

        // The compact array is used to pass data to the view.
        // It combines data from various services into a single array.
        $data = [
            ...$this->fromParisContentService(),
            ...$this->fromMassScheduleService(),
            ...$this->fromHarvestService(),
            'officeHoursToday' => $this->officeHoursToday(),
            'latestPosts' => $latestPosts,
            'post' => $latestPosts->first(),
            ...$this->config(),
            'quickServices' => $this->quickServices(),
        ];

        return view('site.home', $data);
    }

    private function config(): array
    {
        $config = kSiteConfig(keys: [
            'parish',
            'site-images.hero' => 'heroImage',
        ]);

        // Laid over its defaults: nothing is stored under "parish" until the
        // settings screen is first saved, and the view reads keys directly.
        $config['parish'] = app(SiteConfigurationService::class)->group('parish');
        $config['parish']['welcome'] = data_get($config, 'parish.welcome')
            ?: __('A vibrant Catholic community, rooted in Christ, committed to faith, service and a brighter tomorrow.');

        // A photo deleted from the library leaves its path behind, so each one is
        // looked up; with none left the single hero (or its default artwork) stands.
        $images = $this->libraryImages([
            ...(array) data_get($config, 'parish.hero_slides'),
            data_get($config, 'parish.card_images.today'),
            data_get($config, 'parish.card_images.readings'),
        ]);

        $config['heroSlides'] = collect((array) data_get($config, 'parish.hero_slides'))
            ->map(fn ($path) => \is_string($path) ? $images->get($path)?->url() : null)
            ->filter()
            ->values()
            ->whenEmpty(fn ($slides) => $slides->push($config['heroImage']))
            ->all();

        $config['cardImages'] = collect(['today', 'readings'])
            ->mapWithKeys(fn (string $card) => [$card => $images->get((string) data_get($config, "parish.card_images.{$card}"))?->url()])
            ->all();

        return $config;
    }

    /**
     * The library rows behind these paths, keyed by path. Asked of the database
     * rather than the disk: the row knows whether the file is on this server or
     * on R2, and one query costs less than a bucket round trip per photo.
     *
     * @return Collection<string, Image>
     */
    private function libraryImages(array $paths): Collection
    {
        $paths = array_values(array_filter($paths, fn ($path) => \is_string($path) && $path !== ''));

        return $paths
            ? Image::query()->whereIn('file_path', $paths)->get()->keyBy('file_path')
            : collect();
    }

    private function officeHoursToday(): string
    {
        // Get today's office hours for the parish office group.
        $officeHoursToday = app(AppointmentService::class)
            ->officeHours(OfficeHourGroupEnum::PARISH_OFFICE)
            ->where('weekday', kParishNow()->dayOfWeek)
            ->values();

        return $officeHoursToday->isEmpty() ?
            __('Not published for today.') :
            $officeHoursToday
                ->map(fn ($row) => kParishTime($row->opens_at).' – '.kParishTime($row->closes_at))
                ->implode(', ');
    }

    /**
     * Today's effective Masses, cancelled ones included so the notice shows.
     */
    private function fromMassScheduleService(): array
    {
        $serviceInstance = app(MassScheduleService::class);

        $exceptions = $serviceInstance->upcomingExceptions(7);
        if ($exceptions->isNotEmpty()) {
            $exceptions = $exceptions->map(function ($exception) {
                $exception->displayText =
                    $exception->mass_date->format('D j M').', ';

                // Cancelled Masses are shown with a strikethrough and a "cancelled" label.
                if ($exception->status->isCancelled()) {
                    $exception->displayText .= kParishTime($exception->start_time).' — '.__('cancelled');
                }
                //
                else {
                    $exception->displayText .= $exception->is_special ?
                        kParishTime($exception->start_time).' — '.($exception->title ?: __('additional Mass')) :
                        kParishTime($exception->original_time).' → '.$exception->timeLabel();
                }

                return $exception;
            });
        }

        // $exceptions =  }},
        // {{  ?
        //     kParishTime($exception->start_time).' — '.__('cancelled') :
        //     ($exception->is_special ?
        //     kParishTime($exception->start_time).' — '.($exception->title ?: __('additional Mass')) :
        //     kParishTime($exception->original_time).' → '.$exception->timeLabel())

        // dd($exceptions, $serviceInstance->forDate(kParishNow()->toDateString()));

        return [
            'todaysMasses' => $serviceInstance->forDate(kParishNow()->toDateString()),
            'todaysConfession' => $serviceInstance->confessionSchedule(kParishNow()),
            // The hero's video button: Watch Live while today's Mass has a live
            // link, else Watch Homily for the latest recording, else its
            // ordinary link to the videos.
            'liveMass' => $serviceInstance->liveToday(),
            'latestHomily' => $serviceInstance->latestHomilyVideo(),
            'exceptions' => $exceptions,
        ];
    }

    /**
     * Today as the parish has entered it, for the readings and saint cards.
     */
    private function fromParisContentService(): array
    {
        $serviceInstance = app(ParishContentService::class);

        $projects = $serviceInstance->projects('ongoing')->take(3);

        return [
            'liturgy' => $serviceInstance->liturgicalDay(kParishNow()->toDateString()),
            'notices' => $serviceInstance->notices()->limit(4)->get(),
            'events' => $serviceInstance->upcomingEvents()->limit(4)->get(),
            'projects' => $projects,
            'project' => $projects->first(),
            'societies' => $serviceInstance->societies()->take(5),
            'priest' => $serviceInstance->parishPriest(),
        ];
    }

    private function fromHarvestService(): array
    {
        $serviceInstance = app(HarvestService::class);
        $harvest = $serviceInstance->current();

        return [
            'harvest' => $harvest,
            'nextHarvestActivity' => $harvest ? $serviceInstance->nextActivity($harvest) : null,
        ];
    }

    private function quickServices(): array
    {
        return [
            [
                'icon' => 'fire',
                'title' => __('Mass Intentions'),
                'text' => __('Book a Mass for your loved ones'),
                'link' => route('mass.book'),
            ],
            [
                'icon' => 'calendar-days',
                'title' => __('Office Appointment'),
                'text' => __('Meet with the parish office'),
                'link' => route('appointments.book'),
            ],
            [
                'icon' => 'heart',
                'title' => __('Marriage Banns'),
                'text' => __('Submit or view banns'),
                'link' => route('banns'),
            ],
            [
                'icon' => 'user-group',
                'title' => __('Parish Registration'),
                'text' => __('Join our parish community'),
                // Registration is done by the parish office unless sign-up is open.
                'link' => kSiteFlag('security', 'self-registration', config('parish.self_registration', false)) ? route('register') : route('parish-office'),
            ],
            [
                'icon' => 'gift',
                'title' => __('Donate / Support'),
                'text' => __('Projects, harvest, free-will offering'),
                'link' => route('give'),
            ],
            [
                'icon' => 'book-open',
                'title' => __('Catechist Office'),
                'text' => __('Mass bookings & intentions'),
                'link' => route('catechist-office'),
            ],
        ];
    }
}
