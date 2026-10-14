<?php

use App\Enums\OfficeHourGroupEnum;
use App\Models\HarvestActivity;
use App\Models\HarvestYear;
use App\Models\LiturgicalDay;
use App\Services\AppointmentService;
use App\Services\BlogService;
use App\Services\HarvestService;
use App\Services\MassScheduleService;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The parish front page, laid out to the approved homepage design: hero, the
 * quick-services strip, today / readings / saint, announcements, events, the
 * harvest / projects / reflection cards, then societies and the parish priest.
 *
 * Every section reads its data here and renders nothing - or an honest line -
 * when the parish has not supplied it yet; no fundraising module or liturgical
 * text appears just because the code for it exists.
 */
new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('home');
    }

    /**
     * Today's effective Masses, cancelled ones included so the notice shows.
     */
    #[Computed]
    public function todaysMasses(): Collection
    {
        return app(MassScheduleService::class)->forDate(kParishNow()->toDateString());
    }

    #[Computed]
    public function exceptions(): Collection
    {
        return app(MassScheduleService::class)->upcomingExceptions(7);
    }

    #[Computed]
    public function officeHoursToday(): Collection
    {
        return app(AppointmentService::class)
            ->officeHours(OfficeHourGroupEnum::PARISH_OFFICE)
            ->where('weekday', kParishNow()->dayOfWeek)
            ->values();
    }

    /**
     * Today as the parish has entered it, for the readings and saint cards.
     */
    #[Computed]
    public function liturgy(): ?LiturgicalDay
    {
        return app(ParishContentService::class)->liturgicalDay(kParishNow()->toDateString());
    }

    #[Computed]
    public function notices(): Collection
    {
        return app(ParishContentService::class)->notices()->limit(4)->get();
    }

    #[Computed]
    public function events(): Collection
    {
        return app(ParishContentService::class)->upcomingEvents()->limit(4)->get();
    }

    #[Computed]
    public function harvest(): ?HarvestYear
    {
        return app(HarvestService::class)->current();
    }

    #[Computed]
    public function nextHarvestActivity(): ?HarvestActivity
    {
        return $this->harvest ? app(HarvestService::class)->nextActivity($this->harvest) : null;
    }

    #[Computed]
    public function latestPosts(): Collection
    {
        return app(BlogService::class)->publishedQuery()->limit(3)->get();
    }

    #[Computed]
    public function projects(): Collection
    {
        return app(ParishContentService::class)->projects('ongoing')->take(3);
    }

    #[Computed]
    public function societies(): Collection
    {
        return app(ParishContentService::class)->societies()->take(5);
    }

    #[Computed]
    public function priest()
    {
        return app(ParishContentService::class)->parishPriest();
    }
};
?>

@php($hero = data_get($_configs, 'parish.hero_image'))
@php($readings = (array) data_get($_configs, 'parish.liturgy.readings', []))
@php($saint = (array) data_get($_configs, 'parish.liturgy.saints', []))
@php($project = $this->projects->first())
@php($post = $this->latestPosts->first())

<div class="pb-4">
    {{-- 1. Hero. A parish photograph when one has been approved; otherwise a navy
         band - never a stock image passed off as Holy Cross. --}}
    <section class="relative isolate overflow-hidden bg-navy-950 text-white">
        @if ($hero)
            <img src="{{ kSafeImage($hero) }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover">
        @else
            <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_70%_40%,rgba(209,149,38,0.28),transparent_55%),linear-gradient(135deg,#0b1a33,#13294a_55%,#1c3459)]"></div>
        @endif
        <div class="absolute inset-0 -z-10 bg-gradient-to-r from-black/75 via-black/40 to-black/10"></div>

        <div class="mx-auto grid w-full max-w-7xl gap-10 px-4 pt-20 pb-32 sm:px-6 sm:pt-24 sm:pb-36 lg:grid-cols-[1.4fr_1fr] lg:items-center">
            <div>
                <p class="text-xs font-medium tracking-[0.35em] text-white/85 uppercase">{{ __('Welcome to') }}</p>
                <h1 class="mt-4 max-w-2xl font-heading text-5xl leading-[1.02] font-semibold text-white sm:text-6xl lg:text-7xl">
                    {{ $_configs['name'] }}
                </h1>
                <p class="mt-2 font-heading text-2xl text-white/90 sm:text-3xl">{{ data_get($_configs, 'parish.tagline') ?: 'Gwarinpa, Abuja' }}</p>
                <p class="mt-5 max-w-xl text-base leading-relaxed text-white/85 sm:text-lg">
                    {{ data_get($_configs, 'parish.welcome') ?: __('A vibrant Catholic community, rooted in Christ, committed to faith, service and a brighter tomorrow.') }}
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ route('mass.book') }}" class="inline-flex items-center gap-2 rounded-full bg-gradient-to-b from-lime-400 to-lime-500 px-6 py-3 text-sm font-semibold text-navy-950 shadow-[0_6px_20px_rgba(209,149,38,0.4)] transition hover:from-lime-300 hover:to-lime-400 active:scale-[0.98]">
                        <flux:icon.calendar-days class="size-5" /> {{ __('Book a Mass') }} <flux:icon.arrow-right variant="micro" />
                    </a>
                    <a href="{{ route('calendar') }}" class="inline-flex items-center gap-2 rounded-full border border-white/70 px-6 py-3 text-sm font-semibold text-white transition hover:bg-white/10 active:scale-[0.98]">
                        <flux:icon.calendar class="size-5" /> {{ __('Parish Calendar') }}
                    </a>
                    <a href="{{ route('videos') }}" class="inline-flex items-center gap-3 rounded-full border border-white/20 bg-black/20 py-1.5 ps-1.5 pe-5 text-sm font-semibold text-white backdrop-blur transition hover:bg-black/35">
                        <span class="grid h-9 w-9 place-items-center rounded-full bg-white text-navy-950"><flux:icon.play variant="solid" class="size-4" /></span>
                        {{ __('Watch Parish Video') }}
                    </a>
                </div>
            </div>

            <blockquote class="hidden max-w-xs justify-self-end lg:block">
                <p class="font-heading text-2xl leading-snug text-white/95 italic">“{{ __('We adore You, O Christ, and we praise You, because by Your Holy Cross You have redeemed the world.') }}”</p>
            </blockquote>
        </div>
    </section>

    {{-- 2. Quick services, overlapping the hero. --}}
    <div class="relative z-10 mx-auto -mt-20 w-full max-w-7xl px-4 sm:px-6">
        <nav aria-label="{{ __('Parish services') }}" class="grid grid-cols-2 overflow-hidden rounded-xl bg-white shadow-[0_10px_40px_rgba(19,41,74,0.14)] md:grid-cols-3 lg:grid-cols-6 dark:bg-navy-900">
            @foreach ([
                ['icon' => 'fire', 'title' => __('Mass Intentions'), 'text' => __('Book a Mass for your loved ones'), 'link' => route('mass.book')],
                ['icon' => 'calendar-days', 'title' => __('Office Appointment'), 'text' => __('Meet with the parish office'), 'link' => route('appointments.book')],
                ['icon' => 'heart', 'title' => __('Marriage Banns'), 'text' => __('Submit or view banns'), 'link' => route('banns')],
                ['icon' => 'user-group', 'title' => __('Parish Registration'), 'text' => __('Join our parish community'), 'link' => route('register')],
                ['icon' => 'gift', 'title' => __('Donate / Support'), 'text' => __('Projects, harvest, free-will offering'), 'link' => route('give')],
                ['icon' => 'book-open', 'title' => __('Catechist Office'), 'text' => __('Mass bookings & intentions'), 'link' => route('catechist-office')],
            ] as $service)
                <a href="{{ $service['link'] }}" class="group flex items-center gap-3 border-slate-100 p-4 transition-colors hover:bg-cream max-lg:border-b md:[&:not(:nth-child(3n))]:border-r lg:border-r lg:last:border-r-0 dark:border-white/10 dark:hover:bg-white/5">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-lime-50 text-lime-600 ring-1 ring-lime-100 dark:bg-lime-500/10 dark:ring-lime-500/20">
                        <flux:icon :icon="$service['icon']" class="size-6" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-[13px] font-semibold text-navy-900 dark:text-white">{{ $service['title'] }}</span>
                        <span class="block text-xs leading-snug text-slate-500">{{ $service['text'] }}</span>
                    </span>
                </a>
            @endforeach
        </nav>
    </div>

    <div class="mt-10 space-y-14">
        {{-- 3. Today at the parish, today's readings, saint of the day. --}}
        <div class="mx-auto grid w-full max-w-7xl gap-5 px-4 sm:px-6 lg:grid-cols-3">
            <div class="rounded-xl bg-navy-900 p-6 text-white shadow-[0_10px_30px_rgba(19,41,74,0.25)]">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-heading text-2xl font-semibold">{{ __('Today at the Parish') }}</h2>
                        <p class="text-sm text-white/70">{{ kParishNow()->format('l, j F Y') }}</p>
                    </div>
                    <a href="{{ route('mass.times') }}" class="inline-flex shrink-0 items-center gap-1 rounded-full border border-white/40 px-3 py-1 text-[11px] font-medium hover:bg-white/10">{{ __('View Full Schedule') }} <flux:icon.arrow-right variant="micro" class="size-3" /></a>
                </div>

                <dl class="mt-5 divide-y divide-white/10 text-sm">
                    <div class="flex gap-3 pb-4">
                        <flux:icon.calendar-days class="size-5 shrink-0 text-lime-300" />
                        <div class="min-w-0 flex-1">
                            <dt class="font-semibold">{{ __('Mass Times') }}</dt>
                            @forelse ($this->todaysMasses as $mass)
                                <dd @class(['mt-1 flex gap-4', 'text-red-300' => $mass->status->isCancelled()])>
                                    <span @class(['w-16 shrink-0 font-semibold tabular-nums', 'line-through' => $mass->status->isCancelled()])>{{ $mass->timeLabel() }}</span>
                                    <span class="text-white/75">
                                        @if ($mass->status->isCancelled())
                                            {{ __('Cancelled') }}
                                        @elseif ($mass->isMoved())
                                            {{ __('Moved from :time', ['time' => kParishTime($mass->original_time)]) }}
                                        @else
                                            {{ $mass->title ?: __('Holy Mass') }}
                                        @endif
                                    </span>
                                </dd>
                            @empty
                                <dd class="mt-1 text-white/70">{{ __('No Mass is scheduled today.') }}</dd>
                            @endforelse
                        </div>
                    </div>
                    <div class="flex gap-3 pt-4">
                        <flux:icon.building-office class="size-5 shrink-0 text-lime-300" />
                        <div class="min-w-0 flex-1">
                            <dt class="font-semibold">{{ __('Office Hours') }}</dt>
                            <dd class="mt-1 text-white/75 tabular-nums">
                                {{ $this->officeHoursToday->isEmpty() ? __('Not published for today.') : $this->officeHoursToday->map(fn ($row) => kParishTime($row->opens_at).' – '.kParishTime($row->closes_at))->implode(', ') }}
                            </dd>
                        </div>
                    </div>
                </dl>

                @if ($this->exceptions->isNotEmpty())
                    <div class="mt-4 rounded-lg bg-white/10 px-3 py-2 text-xs text-white/85">
                        <p class="font-semibold text-lime-300">{{ __('Schedule changes this week') }}</p>
                        @foreach ($this->exceptions->take(3) as $exception)
                            <p>{{ $exception->mass_date->format('D j M') }}, {{ $exception->status->isCancelled() ? kParishTime($exception->start_time).' — '.__('cancelled') : ($exception->is_special ? kParishTime($exception->start_time).' — '.($exception->title ?: __('additional Mass')) : kParishTime($exception->original_time).' → '.$exception->timeLabel()) }}</p>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="relative overflow-hidden rounded-xl border border-lime-100 bg-gradient-to-br from-cream to-lime-50 p-6 shadow-[0_2px_14px_rgba(19,41,74,0.06)] dark:border-white/10 dark:from-navy-900 dark:to-navy-900">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 font-heading text-2xl font-semibold text-navy-900 dark:text-white">
                        <flux:icon.book-open class="size-6 text-lime-500" /> {{ __("Today's Readings") }}
                    </h2>
                    <a href="{{ route('mass.calendar') }}" class="text-xs font-medium text-lime-600 hover:underline">{{ __('Liturgical Calendar') }}</a>
                </div>
                <p class="mt-4 font-heading text-lg leading-snug text-navy-900 dark:text-white">{{ $this->liturgy?->title ?? kParishNow()->format('l, j F Y') }}</p>
                @if ($this->liturgy?->readings())
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach ($this->liturgy->readings() as $label => $reading)
                            <div>
                                <dt class="font-medium text-lime-700">{{ __($label) }}</dt>
                                <dd class="text-slate-600">{{ $reading['citation'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @else
                    <p class="mt-3 text-sm leading-relaxed whitespace-pre-line text-slate-600 dark:text-slate-300">{{ filled($readings['note'] ?? null) ? str($readings['note'])->limit(220) : __("Reflect on the Word of God with today's Mass readings.") }}</p>
                @endif
                <a href="{{ route('mass.readings') }}" class="mt-6 inline-flex items-center gap-1.5 rounded-full bg-lime-500 px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-lime-600 active:scale-[0.98]">
                    {{ __('Read Full Readings') }} <flux:icon.arrow-right variant="micro" />
                </a>
            </div>

            <div class="relative isolate flex min-h-72 flex-col justify-end overflow-hidden rounded-xl bg-navy-900 p-6 text-white shadow-[0_10px_30px_rgba(19,41,74,0.25)]">
                @if ($this->liturgy?->saint_image)
                    <img src="{{ $this->liturgy->saint_image }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover">
                @else
                    <div class="absolute inset-0 -z-10 bg-[radial-gradient(circle_at_80%_20%,rgba(209,149,38,0.35),transparent_55%),linear-gradient(160deg,#1c3459,#0b1a33)]"></div>
                @endif
                <div class="absolute inset-0 -z-10 bg-gradient-to-r from-black/75 via-black/45 to-transparent"></div>
                <h2 class="font-heading text-2xl font-semibold">{{ __('Saint of the Day') }}</h2>
                @if ($this->liturgy?->hasSaint())
                    <p class="font-heading text-xl text-white/95">{{ $this->liturgy->saint_name }}</p>
                @endif
                <p class="text-sm text-white/75">{{ kParishNow()->format('j F') }}</p>
                <p class="mt-3 max-w-64 text-sm leading-relaxed text-white/85">{{ $this->liturgy?->saint_summary ? str($this->liturgy->saint_summary)->limit(160) : (filled($saint['note'] ?? null) ? str($saint['note'])->limit(160) : __('Discover the lives of the saints and be inspired by their faith.')) }}</p>
                <a href="{{ route('mass.saints') }}" class="mt-5 inline-flex w-fit items-center gap-1.5 rounded-full bg-white px-5 py-2 text-sm font-semibold text-navy-900 transition hover:bg-lime-50 active:scale-[0.98]">
                    {{ __('Learn More') }} <flux:icon.arrow-right variant="micro" />
                </a>
            </div>
        </div>

        {{-- 4. Announcements --}}
        @if ($this->notices->isNotEmpty())
            <section class="mx-auto w-full max-w-7xl px-4 sm:px-6">
                <div class="rounded-xl bg-navy-50 p-4 sm:p-5 dark:bg-navy-900">
                    <div class="mb-4 flex items-center justify-between gap-4">
                        <h2 class="flex items-center gap-3 font-heading text-2xl font-semibold text-navy-900 dark:text-white">
                            <flux:icon.megaphone class="size-7 text-navy-700 dark:text-navy-300" /> {{ __('Parish Announcements') }}
                        </h2>
                        <a href="{{ route('notices') }}" class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white px-4 py-1.5 text-xs font-semibold text-navy-900 shadow-sm hover:border-lime-400">{{ __('View All') }} <flux:icon.arrow-right variant="micro" class="size-3.5" /></a>
                    </div>
                    <div class="grid overflow-hidden rounded-lg bg-white sm:grid-cols-2 lg:grid-cols-4 dark:bg-navy-950">
                        @foreach ($this->notices as $notice)
                            <a href="{{ route('notices.show', $notice->slug) }}" class="flex gap-3 border-slate-100 p-4 transition-colors hover:bg-cream max-lg:border-b lg:border-r lg:last:border-r-0 dark:border-white/10 dark:hover:bg-white/5">
                                <span @class([
                                    'h-fit shrink-0 rounded px-2 py-0.5 text-[11px] font-semibold text-white',
                                    'bg-red-600' => $notice->is_pinned,
                                    'bg-lime-500' => ! $notice->is_pinned && $notice->society_id,
                                    'bg-navy-600' => ! $notice->is_pinned && ! $notice->society_id,
                                ])>{{ $notice->is_pinned ? __('Pinned') : ($notice->society_id ? __('Society') : __('General')) }}</span>
                                <span class="min-w-0">
                                    <span class="line-clamp-2 block text-[13px] font-medium text-navy-900 dark:text-white">{{ $notice->title }}</span>
                                    <span class="mt-1 block text-xs text-slate-500">{{ ($notice->publish_at ?? $notice->created_at)->diffForHumans() }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        {{-- 5. Events --}}
        <x-parish.section :title="__('Upcoming Events & Activities')" icon="user-group" :link="route('events')" :link-label="__('View All Events')">
            @if ($this->events->isEmpty())
                <x-parish.empty icon="calendar" :title="__('No upcoming events have been published')">{{ __('Weekly Masses are always on the calendar.') }}</x-parish.empty>
            @else
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($this->events as $event)
                        @php($starts = $event->starts_at->setTimezone(kParishTimezone()))
                        <a href="{{ route('events.show', $event) }}" class="group flex flex-col overflow-hidden rounded-xl border border-slate-200/70 bg-white shadow-[0_2px_14px_rgba(19,41,74,0.06)] transition-shadow hover:shadow-[0_8px_28px_rgba(19,41,74,0.12)] dark:border-white/10 dark:bg-navy-900">
                            <div class="relative aspect-video overflow-hidden bg-navy-100 dark:bg-navy-800">
                                @if ($event->image)
                                    <img src="{{ $event->imageUrl() }}" alt="" loading="lazy" class="h-full w-full object-cover transition-transform duration-300 ease-out-strong group-hover:scale-[1.03]">
                                @endif
                                <span class="absolute top-3 left-3 rounded-md bg-white px-2.5 py-1 text-center shadow-md">
                                    <span class="block text-[10px] font-semibold tracking-wide text-slate-500 uppercase">{{ $starts->format('M') }}</span>
                                    <span class="block text-xl leading-none font-bold text-navy-900">{{ $starts->format('d') }}</span>
                                </span>
                            </div>
                            <div class="flex flex-1 flex-col p-4">
                                <h3 class="font-heading text-xl leading-snug font-semibold text-navy-900 dark:text-white">{{ $event->title }}</h3>
                                @unless ($event->event_status->isScheduled())
                                    <p class="mt-1"><x-parish.status :enum="$event->event_status" /></p>
                                @endunless
                                <div class="mt-auto flex items-end justify-between gap-2 pt-3 text-xs text-slate-500">
                                    <span class="flex flex-wrap gap-x-4 gap-y-1">
                                        <span class="inline-flex items-center gap-1"><flux:icon.clock variant="micro" class="size-3.5" />{{ $starts->format('g:i A') }}</span>
                                        @if ($event->location)
                                            <span class="inline-flex items-center gap-1"><flux:icon.map-pin variant="micro" class="size-3.5" />{{ $event->location }}</span>
                                        @endif
                                    </span>
                                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full border border-slate-200 text-navy-900 transition-colors group-hover:border-lime-500 group-hover:bg-lime-500 group-hover:text-white dark:text-white"><flux:icon.arrow-right variant="micro" class="size-3.5" /></span>
                                </div>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </x-parish.section>

        {{-- 6. Harvest, projects, homilies & reflections --}}
        <div class="mx-auto grid w-full max-w-7xl gap-5 px-4 sm:px-6 lg:grid-cols-3">
            @if ($this->harvest)
                <div class="relative isolate flex min-h-60 flex-col justify-between overflow-hidden rounded-xl bg-gradient-to-br from-lime-700 via-lime-600 to-lime-400 p-6 text-white">
                    @if ($this->harvest->image)
                        <img src="{{ $this->harvest->imageUrl() }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover opacity-35 mix-blend-overlay">
                    @endif
                    <div>
                        <h2 class="font-heading text-2xl font-semibold">{{ __('Harvest & Bazaar :year', ['year' => $this->harvest->year]) }}</h2>
                        @if ($this->harvest->theme)
                            <p class="mt-3 text-sm text-white/80">{{ __('Theme') }}:</p>
                            <p class="font-heading text-lg leading-snug">{{ $this->harvest->theme }}</p>
                        @endif
                        @if ($this->nextHarvestActivity)
                            <p class="mt-2 text-xs text-white/85">{{ __('Next') }}: {{ $this->nextHarvestActivity->title }}@if ($this->nextHarvestActivity->activity_date) · {{ $this->nextHarvestActivity->activity_date->format('j M') }}@endif</p>
                        @endif
                    </div>
                    <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-3">
                        <a href="{{ route('harvest.levy', $this->harvest->year) }}" class="inline-flex items-center gap-1.5 rounded-full bg-lime-300 px-5 py-2 text-sm font-semibold text-navy-950 shadow-sm transition hover:bg-lime-200 active:scale-[0.98]">{{ __('Pay Harvest Levy') }} <flux:icon.arrow-right variant="micro" /></a>
                        <a href="{{ route('harvest') }}" class="text-xs font-medium text-white/90 hover:underline">{{ __('View Activities') }}</a>
                    </div>
                </div>
            @else
                <div class="flex min-h-60 flex-col justify-between rounded-xl bg-gradient-to-br from-lime-700 via-lime-600 to-lime-400 p-6 text-white">
                    <div>
                        <h2 class="font-heading text-2xl font-semibold">{{ __('Support the Parish') }}</h2>
                        <p class="mt-2 text-sm text-white/85">{{ __('Tithes, thanksgiving, projects and free-will gifts.') }}</p>
                    </div>
                    <a href="{{ route('give') }}" class="mt-5 inline-flex w-fit items-center gap-1.5 rounded-full bg-lime-300 px-5 py-2 text-sm font-semibold text-navy-950 hover:bg-lime-200">{{ __('Give') }} <flux:icon.arrow-right variant="micro" /></a>
                </div>
            @endif

            <div class="relative isolate flex min-h-60 flex-col justify-between overflow-hidden rounded-xl bg-gradient-to-br from-navy-700 to-navy-500 p-6 text-white">
                @if ($project?->image)
                    <img src="{{ $project->imageUrl() }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover">
                    <div class="absolute inset-0 -z-10 bg-gradient-to-r from-navy-900/90 via-navy-800/60 to-transparent"></div>
                @endif
                <div>
                    <h2 class="font-heading text-2xl font-semibold">{{ __('Parish Projects') }}</h2>
                    <p class="mt-2 max-w-[15rem] text-sm text-white/85">{{ $project?->summary ? str($project->summary)->limit(90) : __('Support our ongoing and future projects to build a stronger parish community.') }}</p>
                </div>
                <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-3">
                    <a href="{{ route('give') }}" class="inline-flex items-center gap-1.5 rounded-full bg-lime-400 px-5 py-2 text-sm font-semibold text-navy-950 shadow-sm transition hover:bg-lime-300 active:scale-[0.98]">{{ __('Support a Project') }} <flux:icon.arrow-right variant="micro" /></a>
                    <a href="{{ route('projects') }}" class="text-xs font-medium text-white/90 hover:underline">{{ __('View Projects') }}</a>
                </div>
            </div>

            <div class="relative isolate flex min-h-60 flex-col justify-between overflow-hidden rounded-xl bg-gradient-to-br from-[#2a1d10] to-[#120c06] p-6 text-white">
                @if ($post?->image)
                    <img src="{{ $post->image->url() }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover">
                    <div class="absolute inset-0 -z-10 bg-gradient-to-r from-black/85 via-black/55 to-transparent"></div>
                @endif
                <div>
                    <h2 class="font-heading text-2xl font-semibold">{{ __('Holy Mass & Reflection') }}</h2>
                    <p class="mt-2 max-w-[15rem] text-sm text-white/85">{{ $post ? $post->title : __('Watch latest homilies, reflections and special liturgies.') }}</p>
                </div>
                <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-3">
                    <a href="{{ $post ? route('blog.show', $post) : route('videos') }}" class="inline-flex items-center gap-1.5 rounded-full bg-lime-400 px-5 py-2 text-sm font-semibold text-navy-950 shadow-sm transition hover:bg-lime-300 active:scale-[0.98]">{{ $post ? __('Read Now') : __('Watch Now') }} <flux:icon.arrow-right variant="micro" /></a>
                    <a href="{{ route('videos') }}" class="text-xs font-medium text-white/90 hover:underline">{{ __('More Videos') }}</a>
                </div>
            </div>
        </div>

        {{-- 7. Societies and the parish priest's welcome --}}
        <div class="mx-auto grid w-full max-w-7xl gap-5 px-4 sm:px-6 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-200/70 bg-white p-6 shadow-[0_2px_14px_rgba(19,41,74,0.06)] dark:border-white/10 dark:bg-navy-900">
                <div class="flex items-start gap-4">
                    <span class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-lime-50 text-lime-600 ring-1 ring-lime-100"><flux:icon.user-group class="size-7" /></span>
                    <div>
                        <h2 class="font-heading text-2xl font-semibold text-navy-900 dark:text-white">{{ __('Lay Societies & Apostolates') }}</h2>
                        <p class="text-sm text-slate-500">{{ __('Faith in Action — Serving God and Community') }}</p>
                    </div>
                </div>
                @if ($this->societies->isEmpty())
                    <p class="mt-6 text-sm text-slate-500">{{ __('The society directory is being prepared.') }}</p>
                @else
                    <div class="mt-6 grid grid-cols-3 gap-4 sm:grid-cols-6">
                        @foreach ($this->societies as $society)
                            <a href="{{ route('societies.show', $society) }}" class="group flex flex-col items-center gap-2 text-center">
                                @if ($society->image)
                                    <img src="{{ $society->imageUrl() }}" alt="" class="h-14 w-14 rounded-full object-cover ring-2 ring-lime-200 transition group-hover:ring-lime-500">
                                @else
                                    <span class="grid h-14 w-14 place-items-center rounded-full bg-navy-900 text-sm font-bold text-white ring-2 ring-lime-200 transition group-hover:ring-lime-500">{{ str($society->name)->explode(' ')->map(fn ($w) => mb_substr($w, 0, 1))->take(3)->implode('') }}</span>
                                @endif
                                <span class="line-clamp-2 text-xs font-medium text-navy-900 dark:text-slate-200">{{ $society->name }}</span>
                            </a>
                        @endforeach
                        <a href="{{ route('societies') }}" class="group flex flex-col items-center gap-2 text-center">
                            <span class="grid h-14 w-14 place-items-center rounded-full bg-lime-50 text-lime-600 ring-2 ring-lime-100 transition group-hover:ring-lime-500"><flux:icon.ellipsis-horizontal class="size-6" /></span>
                            <span class="text-xs font-medium text-navy-900 dark:text-slate-200">{{ __('More') }}</span>
                        </a>
                    </div>
                @endif
            </div>

            @if ($this->priest)
                <div class="flex overflow-hidden rounded-xl border border-slate-200/70 bg-white shadow-[0_2px_14px_rgba(19,41,74,0.06)] dark:border-white/10 dark:bg-navy-900">
                    @if ($this->priest->image)
                        <img src="{{ $this->priest->imageUrl() }}" alt="" class="hidden w-2/5 object-cover sm:block">
                    @endif
                    <div class="flex-1 p-6">
                        <h2 class="font-heading text-2xl font-semibold text-navy-900 dark:text-white">{{ __('A Message from Our Parish Priest') }}</h2>
                        <p class="mt-1 text-sm font-medium text-lime-600">{{ $this->priest->displayName() }}@if ($this->priest->position) · {{ $this->priest->position }}@endif</p>
                        @if ($this->priest->bio)
                            <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ str($this->priest->bio)->limit(240) }}</p>
                        @endif
                        <a href="{{ route('about.clergy') }}" class="mt-5 inline-flex items-center gap-1.5 rounded-full bg-lime-400 px-5 py-2 text-sm font-semibold text-navy-950 shadow-sm transition hover:bg-lime-300 active:scale-[0.98]">{{ __('View Profile') }} <flux:icon.arrow-right variant="micro" /></a>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
