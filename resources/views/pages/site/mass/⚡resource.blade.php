<?php

use App\Models\LiturgicalDay;
use App\Services\ParishContentService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Daily readings, saint of the day and the liturgical calendar.
 *
 * Every word shown comes from a liturgical day the parish has entered and
 * published - nothing is computed, fabricated or scraped. A date with no entry
 * says so, and points to the approved external source when one is configured.
 * The liturgical calendar is kept apart from Mass times: a feast label never
 * moves or cancels a Mass.
 */
new #[Layout('layouts::site')] class extends Component
{
    public string $topic = 'readings';

    #[Url]
    public string $date = '';

    /** day | week | month | search for readings and saints; month | week | list for the calendar. */
    #[Url]
    public string $view = '';

    #[Url]
    public string $q = '';

    public function mount(string $topic = 'readings'): void
    {
        $this->topic = \in_array($topic, ['readings', 'saints', 'calendar'], true) ? $topic : 'readings';

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date)) {
            $this->date = kParishNow()->toDateString();
        }

        $views = $this->topic === 'calendar' ? ['month', 'week', 'list'] : ['day', 'week', 'month', 'search'];
        if (! \in_array($this->view, $views, true) || ($this->view === 'search' && $this->topic !== 'saints')) {
            $this->view = $views[0];
        }

        kSetSiteTitle('mass-liturgy', $this->title());
    }

    public function title(): string
    {
        return match ($this->topic) {
            'saints' => __('Saint of the Day'),
            'calendar' => __('Liturgical Calendar'),
            default => __('Daily Readings'),
        };
    }

    #[Computed]
    public function current(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date, kParishTimezone());
    }

    #[Computed]
    public function day(): ?LiturgicalDay
    {
        return app(ParishContentService::class)->liturgicalDay($this->date);
    }

    /**
     * The span the week and month views cover. A month grid is padded out to
     * whole weeks, Sunday first, the way the printed calendar reads.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    #[Computed]
    public function span(): array
    {
        $date = $this->current;

        return match (true) {
            $this->view === 'week' => [$date->startOfWeek(CarbonImmutable::SUNDAY), $date->endOfWeek(CarbonImmutable::SATURDAY)],
            $this->topic === 'calendar' && $this->view === 'month' => [$date->startOfMonth()->startOfWeek(CarbonImmutable::SUNDAY), $date->endOfMonth()->endOfWeek(CarbonImmutable::SATURDAY)],
            default => [$date->startOfMonth(), $date->endOfMonth()],
        };
    }

    /**
     * @return Collection<string, LiturgicalDay>
     */
    #[Computed]
    public function days(): Collection
    {
        [$from, $until] = $this->span;

        return app(ParishContentService::class)->liturgicalDays($from->toDateString(), $until->toDateString());
    }

    #[Computed]
    public function saints(): Collection
    {
        return app(ParishContentService::class)->saints($this->q)->limit(30)->get();
    }

    /**
     * Switch view. The "Today" tab means today, whatever date was being read.
     */
    public function show(string $view): void
    {
        $this->view = $view;

        if ($view === 'day') {
            $this->date = kParishNow()->toDateString();
        }

        unset($this->current, $this->day, $this->span, $this->days);
    }

    public function today(): void
    {
        $this->date = kParishNow()->toDateString();
        unset($this->current, $this->day, $this->span, $this->days);
    }

    /**
     * Step back or forward by whatever the current view shows.
     */
    public function shift(int $by): void
    {
        $this->date = (match ($this->view) {
            'week' => $this->current->addWeeks($by),
            'month', 'list' => $this->current->startOfMonth()->addMonths($by),
            default => $this->current->addDays($by),
        })->toDateString();

        unset($this->current, $this->day, $this->span, $this->days);
    }
};
?>

@php($source = (array) data_get($_configs, "parish.liturgy.{$topic}", []))
@php($sidebar = $topic === 'saints'
    ? ['day' => ['calendar', __('Today')], 'week' => ['calendar-days', __('This Week')], 'month' => ['calendar-days', __('This Month')], 'search' => ['magnifying-glass', __('Search Saints')]]
    : ['day' => ['calendar', __('Today')], 'week' => ['calendar-days', __('This Week')], 'month' => ['calendar-days', __('This Month')]])

<div>
    <x-parish.page-intro :title="$this->title()" :crumbs="[__('Mass & Liturgy') => route('mass')]">
        {{ match ($topic) {
            'saints' => __('Discover the lives of the saints and be inspired by their faith.'),
            'calendar' => __('View the liturgical seasons, feasts and memorials.'),
            default => __('Read, reflect and live the Word of God.'),
        } }}

        <x-slot:actions>
            @if ($topic === 'calendar')
                <div class="inline-flex overflow-hidden rounded-lg border border-slate-200 bg-white text-sm">
                    @foreach (['month' => __('Month'), 'week' => __('Week'), 'list' => __('List')] as $key => $label)
                        <button type="button" wire:click="show('{{ $key }}')" @class(['px-5 py-2 font-medium transition-colors', 'bg-navy-900 text-white' => $view === $key, 'text-slate-600 hover:bg-slate-50' => $view !== $key])>{{ $label }}</button>
                    @endforeach
                </div>
            @elseif ($view !== 'search')
                <div class="flex items-center gap-2">
                    <button type="button" wire:click="shift(-1)" class="grid h-10 w-10 place-items-center rounded-full border border-slate-200 bg-white text-navy-900 shadow-sm hover:border-lime-400" aria-label="{{ __('Previous') }}"><flux:icon.chevron-left variant="micro" /></button>
                    <span class="min-w-40 rounded-lg border border-slate-200 bg-white px-5 py-2 text-center text-sm font-medium text-navy-900 shadow-sm" aria-live="polite">
                        {{ match ($view) {
                            'week' => $this->span[0]->format('j M').' – '.$this->span[1]->format('j M Y'),
                            'month' => $this->current->format('F Y'),
                            default => $this->current->format('j F Y'),
                        } }}
                    </span>
                    <button type="button" wire:click="shift(1)" class="grid h-10 w-10 place-items-center rounded-full border border-slate-200 bg-white text-navy-900 shadow-sm hover:border-lime-400" aria-label="{{ __('Next') }}"><flux:icon.chevron-right variant="micro" /></button>
                </div>
            @endif
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 pb-12 sm:px-6">
        @if ($topic === 'calendar')
            {{-- ||||||||||||||||| LITURGICAL CALENDAR ||||||||||||||||| --}}
            <div class="rounded-xl border border-slate-200/70 bg-white p-4 shadow-[0_2px_14px_rgba(19,41,74,0.06)] sm:p-6">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="shift(-1)" class="grid h-8 w-8 place-items-center rounded-full border border-slate-200 text-navy-900 hover:border-lime-400" aria-label="{{ __('Previous') }}"><flux:icon.chevron-left variant="micro" /></button>
                    <span class="min-w-36 rounded-md border border-slate-200 px-4 py-1.5 text-center text-sm font-medium text-navy-900" aria-live="polite">{{ $view === 'week' ? $this->span[0]->format('j M').' – '.$this->span[1]->format('j M Y') : $this->current->format('F Y') }}</span>
                    <button type="button" wire:click="shift(1)" class="grid h-8 w-8 place-items-center rounded-full border border-slate-200 text-navy-900 hover:border-lime-400" aria-label="{{ __('Next') }}"><flux:icon.chevron-right variant="micro" /></button>
                    <button type="button" wire:click="today" class="ms-1 rounded-md border border-slate-200 px-3 py-1.5 text-xs font-medium text-navy-900 hover:border-lime-400">{{ __('Today') }}</button>
                </div>

                @if ($view === 'list')
                    @php($listed = $this->days->filter(fn ($day) => $day->liturgical_date->month === $this->current->month))
                    @if ($listed->isEmpty())
                        <x-parish.empty icon="calendar" :title="__('No liturgical days published for this month')" />
                    @else
                        <ol class="divide-y divide-slate-100">
                            @foreach ($listed as $entry)
                                <li class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3" wire:key="list-{{ $entry->id }}">
                                    <span class="w-24 shrink-0 text-sm font-semibold text-navy-900 tabular-nums">{{ $entry->liturgical_date->format('D j M') }}</span>
                                    <span class="h-3 w-3 shrink-0 rounded-full border {{ $entry->liturgical_colour->tint() }}" title="{{ $entry->liturgical_colour->label() }}"></span>
                                    <span class="min-w-0 flex-1 text-sm text-slate-700">{{ $entry->saint_name ?: $entry->title }}</span>
                                    @unless ($entry->day_rank->isWeekday())
                                        <x-parish.status :enum="$entry->day_rank" />
                                    @endunless
                                </li>
                            @endforeach
                        </ol>
                    @endif
                @else
                    <div class="overflow-x-auto">
                        <div class="grid min-w-[44rem] grid-cols-7 border-t border-l border-slate-200 text-sm">
                            @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $weekday)
                                <div class="border-r border-b border-slate-200 bg-slate-50 py-2 text-center text-xs font-semibold text-slate-600">{{ __($weekday) }}</div>
                            @endforeach
                            @for ($cell = $this->span[0]; $cell->lte($this->span[1]); $cell = $cell->addDay())
                                @php($entry = $this->days[$cell->toDateString()] ?? null)
                                @php($outside = $view === 'month' && $cell->month !== $this->current->month)
                                <div wire:key="cell-{{ $cell->toDateString() }}" @class(['border-r border-b border-slate-200 p-1.5', 'min-h-28' => $view === 'month', 'min-h-48' => $view === 'week', 'bg-slate-50/60' => $outside])>
                                    <span @class([
                                        'inline-grid h-6 min-w-6 place-items-center rounded-full px-1 text-xs tabular-nums',
                                        'bg-navy-900 font-bold text-white' => $cell->isSameDay(kParishNow()),
                                        'text-slate-400' => $outside && ! $cell->isSameDay(kParishNow()),
                                        'font-medium text-slate-700' => ! $outside && ! $cell->isSameDay(kParishNow()),
                                    ])>{{ $cell->day }}</span>
                                    @if ($entry && (! $entry->day_rank->isWeekday() || $entry->hasSaint()))
                                        <a href="{{ route('mass.saints', ['date' => $cell->toDateString()]) }}" class="mt-1 block rounded-md border px-1.5 py-1 text-[11px] leading-tight hover:opacity-80 {{ $entry->liturgical_colour->tint() }}">
                                            <span class="block font-semibold">{{ $entry->saint_name ?: $entry->title }}</span>
                                            @unless ($entry->day_rank->isWeekday())
                                                <span class="block opacity-75">{{ $entry->day_rank->label() }}</span>
                                            @endunless
                                        </a>
                                    @endif
                                </div>
                            @endfor
                        </div>
                    </div>
                @endif
            </div>

            <p class="mt-6 text-sm text-slate-500">{{ __('Feast days do not change Mass times by themselves. For the actual Masses on a date, see') }} <a href="{{ route('mass.times') }}" class="font-medium text-lime-700 underline">{{ __('Mass times') }}</a>.</p>
        @else
            <div class="grid gap-6 lg:grid-cols-[14rem_1fr]">
                {{-- Side tabs --}}
                <nav aria-label="{{ $this->title() }}" class="flex gap-2 overflow-x-auto lg:flex-col lg:overflow-visible">
                    @foreach ($sidebar as $key => [$icon, $label])
                        <button type="button" wire:click="show('{{ $key }}')" @class(['flex shrink-0 items-center gap-3 rounded-lg px-4 py-3 text-sm font-medium transition-colors', 'bg-navy-900 text-white shadow-sm' => $view === $key, 'bg-white text-navy-900 hover:bg-slate-50' => $view !== $key])>
                            <flux:icon :icon="$icon" class="size-5" /> {{ $label }}
                        </button>
                    @endforeach
                    <a href="{{ $topic === 'saints' ? route('mass.readings') : route('mass.saints') }}" class="flex shrink-0 items-center gap-3 rounded-lg bg-white px-4 py-3 text-sm font-medium text-navy-900 hover:bg-slate-50">
                        <flux:icon :icon="$topic === 'saints' ? 'book-open' : 'sparkles'" class="size-5" /> {{ $topic === 'saints' ? __('Daily Readings') : __('Saint of the Day') }}
                    </a>
                    <a href="{{ route('mass.calendar') }}" class="flex shrink-0 items-center gap-3 rounded-lg bg-white px-4 py-3 text-sm font-medium text-navy-900 hover:bg-slate-50">
                        <flux:icon.table-cells class="size-5" /> {{ __('Liturgical Calendar') }}
                    </a>
                </nav>

                <div class="min-w-0">
                    @if ($topic === 'readings' && $view === 'day')
                        {{-- ||||||||||||||||| ONE DAY'S READINGS ||||||||||||||||| --}}
                        @if ($this->day && $this->day->readings())
                            <article class="rounded-xl border border-slate-200/70 bg-white p-6 shadow-[0_2px_14px_rgba(19,41,74,0.06)] sm:p-8">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <h2 class="font-heading text-2xl font-semibold text-navy-900">{{ $this->day->title }}</h2>
                                        @unless ($this->day->day_rank->isWeekday())
                                            <p class="mt-1"><x-parish.status :enum="$this->day->day_rank" /></p>
                                        @endunless
                                    </div>
                                    <div class="flex shrink-0 gap-1 print:hidden" x-data>
                                        <flux:button size="sm" variant="ghost" icon="printer" x-on:click="window.print()" aria-label="{{ __('Print') }}" />
                                        <flux:button size="sm" variant="ghost" icon="share" x-on:click="navigator.share ? navigator.share({ title: document.title, url: location.href }) : navigator.clipboard.writeText(location.href)" aria-label="{{ __('Share') }}" />
                                    </div>
                                </div>

                                <div class="mt-6 grid gap-x-10 gap-y-8 md:grid-cols-2">
                                    @foreach ($this->day->readings() as $label => $reading)
                                        <section x-data="{ open: false }">
                                            <h3 class="inline-block border-b-2 border-lime-500 pb-0.5 text-sm font-semibold text-navy-900">{{ __($label) }}</h3>
                                            <p class="mt-1 text-sm text-slate-600">{{ $reading['citation'] }}</p>
                                            @if (filled($reading['text']))
                                                {{-- Sanitised on save by LiturgyService::prepare(). --}}
                                                <div class="rich-prose mt-3 text-sm leading-relaxed text-slate-600" :class="open ? '' : 'line-clamp-4'">{!! $reading['text'] !!}</div>
                                                @if (mb_strlen(strip_tags($reading['text'])) > 260)
                                                    <button type="button" x-on:click="open = ! open" class="mt-2 text-xs font-semibold text-lime-600 underline underline-offset-2 hover:text-lime-700" x-text="open ? @js(__('Show Less')) : @js(__('Read More'))"></button>
                                                @endif
                                            @endif
                                        </section>
                                    @endforeach
                                </div>

                                @if (filled($this->day->reflection))
                                    <section class="mt-8 border-t border-slate-100 pt-6">
                                        <h3 class="font-heading text-xl font-semibold text-navy-900">{{ __('Reflection') }}</h3>
                                        @if ($this->day->reflection_author)
                                            <p class="mt-1 text-sm text-slate-500">{{ $this->day->reflection_author }}</p>
                                        @endif
                                        <div class="rich-prose mt-3 text-[15px] leading-relaxed text-slate-700">{!! $this->day->reflection !!}</div>
                                    </section>
                                @endif

                                @if ($this->day->content_source->isFetched())
                                    <p class="mt-8 border-t border-slate-100 pt-4 text-xs text-slate-500">{{ __('Readings and reflection courtesy of :source.', ['source' => $this->day->content_source->label()]) }}</p>
                                @endif

                                @if (filled($source['url'] ?? null))
                                    <p class="mt-8 border-t border-slate-100 pt-4 text-xs text-slate-500">
                                        {{ __('Full texts:') }} <a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="font-medium text-lime-700 underline">{{ $source['label'] ?: parse_url($source['url'], PHP_URL_HOST) }}</a>
                                    </p>
                                @endif
                            </article>
                        @else
                            @include('pages.site.mass.partials._liturgy-missing')
                        @endif
                    @elseif ($topic === 'saints' && $view === 'day')
                        {{-- ||||||||||||||||| ONE DAY'S SAINT ||||||||||||||||| --}}
                        @if ($this->day?->hasSaint())
                            <article class="grid gap-6 rounded-xl border border-slate-200/70 bg-white p-5 shadow-[0_2px_14px_rgba(19,41,74,0.06)] sm:p-6 md:grid-cols-[minmax(0,18rem)_1fr]">
                                @if ($this->day->saint_image)
                                    <img src="{{ $this->day->saint_image }}" alt="{{ $this->day->saint_name }}" class="aspect-[3/4] w-full rounded-lg object-cover">
                                @endif
                                <div @class(['md:col-span-2' => ! $this->day->saint_image])>
                                    <p class="text-sm text-slate-500">{{ $this->day->liturgical_date->format('j F') }}</p>
                                    <h2 class="mt-1 font-heading text-3xl font-semibold text-navy-900">{{ $this->day->saint_name }}</h2>
                                    @unless ($this->day->day_rank->isWeekday())
                                        <p class="mt-2"><x-parish.status :enum="$this->day->day_rank" /></p>
                                    @endunless
                                    @if ($this->day->saint_summary)
                                        <div class="rich-prose mt-4 text-[15px] leading-relaxed text-slate-600">{!! $this->day->saint_summary !!}</div>
                                    @endif
                                    @if ($this->day->saint_prayer)
                                        <div class="mt-6 rounded-lg bg-cream p-5">
                                            <p class="flex items-center gap-2 text-sm font-semibold text-lime-700"><flux:icon.hand-raised variant="micro" /> {{ __('Let us pray') }}</p>
                                            <div class="rich-prose mt-2 font-heading text-lg leading-relaxed text-navy-900 italic">{!! $this->day->saint_prayer !!}</div>
                                        </div>
                                    @endif
                                </div>
                            </article>
                        @else
                            @include('pages.site.mass.partials._liturgy-missing')
                        @endif
                    @elseif ($view === 'search')
                        {{-- ||||||||||||||||| SAINT SEARCH ||||||||||||||||| --}}
                        <flux:input wire:model.live.debounce.400ms="q" icon="magnifying-glass" :placeholder="__('Search by name…')" class="mb-5 max-w-md" />
                        @include('pages.site.mass.partials._saint-grid', ['entries' => $this->saints])
                    @elseif ($topic === 'saints')
                        @include('pages.site.mass.partials._saint-grid', ['entries' => $this->days->filter->hasSaint()])
                    @else
                        {{-- ||||||||||||||||| A WEEK OR MONTH OF READINGS ||||||||||||||||| --}}
                        @if ($this->days->isEmpty())
                            @include('pages.site.mass.partials._liturgy-missing')
                        @else
                            <ol class="space-y-3">
                                @foreach ($this->days as $entry)
                                    <li wire:key="reading-{{ $entry->id }}">
                                        <a href="{{ route('mass.readings', ['date' => $entry->liturgical_date->toDateString()]) }}" class="flex flex-col gap-1 rounded-xl border border-slate-200/70 bg-white p-4 shadow-[0_2px_14px_rgba(19,41,74,0.06)] transition-shadow hover:shadow-md sm:flex-row sm:items-center sm:gap-5">
                                            <span class="w-28 shrink-0 text-sm font-semibold text-navy-900 tabular-nums">{{ $entry->liturgical_date->format('D j M') }}</span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block font-heading text-lg font-semibold text-navy-900">{{ $entry->title }}</span>
                                                <span class="block text-xs text-slate-500">{{ collect($entry->readings())->pluck('citation')->implode(' · ') }}</span>
                                            </span>
                                            <flux:icon.arrow-right variant="micro" class="hidden text-slate-400 sm:block" />
                                        </a>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
