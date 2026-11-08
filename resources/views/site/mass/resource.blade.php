<x-layouts.site>
@php($source = (array) data_get($_configs, "parish.liturgy.{$topic}", []))
@php($sidebar = $topic === 'saints'
    ? ['day' => ['calendar', __('Today')], 'week' => ['calendar-days', __('This Week')], 'month' => ['calendar-days', __('This Month')], 'search' => ['magnifying-glass', __('Search Saints')]]
    : ['day' => ['calendar', __('Today')], 'week' => ['calendar-days', __('This Week')], 'month' => ['calendar-days', __('This Month')]])

<div>
    <x-parish.page-intro :title="$title" :crumbs="[__('Mass & Liturgy') => route('mass')]">
        {{ match ($topic) {
            'saints' => __('Discover the lives of the saints and be inspired by their faith.'),
            'calendar' => __('View the liturgical seasons, feasts and memorials.'),
            default => __('Read, reflect and live the Word of God.'),
        } }}

        <x-slot:actions>
            @if ($topic === 'calendar')
                <div class="inline-flex overflow-hidden rounded-lg border border-slate-200 bg-white text-sm">
                    @foreach (['month' => __('Month'), 'week' => __('Week'), 'list' => __('List')] as $key => $label)
                        <a href="{{ route($route, $key === 'day' ? ['view' => $key] : ['view' => $key, 'date' => $date]) }}" @if ($view === $key) aria-current="page" @endif @class(['px-5 py-2 font-medium transition-colors', 'bg-navy-900 text-white' => $view === $key, 'text-slate-600 hover:bg-slate-50' => $view !== $key])>{{ $label }}</a>
                    @endforeach
                </div>
            @elseif ($view !== 'search')
                <div class="flex items-center gap-2">
                    <a href="{{ route($route, ['date' => $previous, 'view' => $view]) }}" class="grid h-10 w-10 place-items-center rounded-full border border-slate-200 bg-white text-navy-900 shadow-sm hover:border-lime-400" aria-label="{{ __('Previous') }}"><flux:icon.chevron-left variant="micro" /></a>
                    <span class="min-w-40 rounded-lg border border-slate-200 bg-white px-5 py-2 text-center text-sm font-medium text-navy-900 shadow-sm" aria-live="polite">
                        {{ match ($view) {
                            'week' => $span[0]->format('j M').' – '.$span[1]->format('j M Y'),
                            'month' => $current->format('F Y'),
                            default => $current->format('j F Y'),
                        } }}
                    </span>
                    <a href="{{ route($route, ['date' => $next, 'view' => $view]) }}" class="grid h-10 w-10 place-items-center rounded-full border border-slate-200 bg-white text-navy-900 shadow-sm hover:border-lime-400" aria-label="{{ __('Next') }}"><flux:icon.chevron-right variant="micro" /></a>
                </div>
            @endif
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 pb-12 sm:px-6">
        @if ($topic === 'calendar')
            {{-- ||||||||||||||||| LITURGICAL CALENDAR ||||||||||||||||| --}}
            <div class="rounded-xl border border-slate-200/70 bg-white p-4 shadow-[0_2px_14px_rgba(19,41,74,0.06)] sm:p-6">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <a href="{{ route($route, ['date' => $previous, 'view' => $view]) }}" class="grid h-8 w-8 place-items-center rounded-full border border-slate-200 text-navy-900 hover:border-lime-400" aria-label="{{ __('Previous') }}"><flux:icon.chevron-left variant="micro" /></a>
                    <span class="min-w-36 rounded-md border border-slate-200 px-4 py-1.5 text-center text-sm font-medium text-navy-900" aria-live="polite">{{ $view === 'week' ? $span[0]->format('j M').' – '.$span[1]->format('j M Y') : $current->format('F Y') }}</span>
                    <a href="{{ route($route, ['date' => $next, 'view' => $view]) }}" class="grid h-8 w-8 place-items-center rounded-full border border-slate-200 text-navy-900 hover:border-lime-400" aria-label="{{ __('Next') }}"><flux:icon.chevron-right variant="micro" /></a>
                    <a href="{{ route($route, ['view' => $view]) }}" class="ms-1 rounded-md border border-slate-200 px-3 py-1.5 text-xs font-medium text-navy-900 hover:border-lime-400">{{ __('Today') }}</a>
                </div>

                @if ($view === 'list')
                    @php($listed = $days->filter(fn ($day) => $day->liturgical_date->month === $current->month))
                    @if ($listed->isEmpty())
                        <x-parish.empty icon="calendar" :title="__('No liturgical days published for this month')" />
                    @else
                        <ol class="divide-y divide-slate-100">
                            @foreach ($listed as $entry)
                                <li class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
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
                            @for ($cell = $span[0]; $cell->lte($span[1]); $cell = $cell->addDay())
                                @php($entry = $days[$cell->toDateString()] ?? null)
                                @php($outside = $view === 'month' && $cell->month !== $current->month)
                                <div @class(['border-r border-b border-slate-200 p-1.5', 'min-h-28' => $view === 'month', 'min-h-48' => $view === 'week', 'bg-slate-50/60' => $outside])>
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
                <nav aria-label="{{ $title }}" class="flex gap-2 overflow-x-auto lg:flex-col lg:overflow-visible">
                    @foreach ($sidebar as $key => [$icon, $label])
                        <a href="{{ route($route, $key === 'day' ? ['view' => $key] : ['view' => $key, 'date' => $date]) }}" @if ($view === $key) aria-current="page" @endif @class(['flex shrink-0 items-center gap-3 rounded-lg px-4 py-3 text-sm font-medium transition-colors', 'bg-navy-900 text-white shadow-sm' => $view === $key, 'bg-white text-navy-900 hover:bg-slate-50' => $view !== $key])>
                            <flux:icon :icon="$icon" class="size-5" /> {{ $label }}
                        </a>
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
                        @if ($day && $day->readings())
                            <article class="rounded-xl border border-slate-200/70 bg-white p-6 shadow-[0_2px_14px_rgba(19,41,74,0.06)] sm:p-8">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <h2 class="font-heading text-2xl font-semibold text-navy-900">{{ $day->title }}</h2>
                                        @unless ($day->day_rank->isWeekday())
                                            <p class="mt-1"><x-parish.status :enum="$day->day_rank" /></p>
                                        @endunless
                                    </div>
                                    <div class="flex shrink-0 gap-1 print:hidden" x-data>
                                        <flux:button size="sm" variant="ghost" icon="printer" x-on:click="window.print()" aria-label="{{ __('Print') }}" />
                                        <flux:button size="sm" variant="ghost" icon="share" x-on:click="navigator.share ? navigator.share({ title: document.title, url: location.href }) : navigator.clipboard.writeText(location.href)" aria-label="{{ __('Share') }}" />
                                    </div>
                                </div>

                                {{-- One column, the way a lectionary is printed: each reading named
                                     on the left with its citation on the right, then the whole
                                     text. Psalm refrains come as <strong> and read as the
                                     people's part. --}}
                                <div class="mx-auto mt-8 max-w-2xl space-y-10">
                                    @foreach ($day->readings() as $label => $reading)
                                        <section>
                                            <div class="flex items-baseline justify-between gap-4 border-b border-slate-200 pb-2">
                                                <h3 class="text-lg font-semibold text-navy-900">{{ __($label) }}</h3>
                                                <p class="text-right text-xs font-medium text-slate-500">{{ $reading['citation'] }}</p>
                                            </div>
                                            @if (filled($reading['text']))
                                                {{-- Sanitised on save by LiturgyService::prepare() or the feeds. --}}
                                                <div class="rich-prose mt-4 [&_p]:text-base [&_p]:leading-8 [&_p]:text-slate-700 [&_strong]:font-semibold [&_strong]:text-navy-900">{!! $reading['text'] !!}</div>
                                            @endif
                                        </section>
                                    @endforeach
                                </div>

                                @if (filled($day->reflection))
                                    <section class="mt-8 border-t border-slate-100 pt-6">
                                        <h3 class="font-heading text-xl font-semibold text-navy-900">{{ __('Reflection') }}</h3>
                                        @if ($day->reflection_author)
                                            <p class="mt-1 text-sm text-slate-500">{{ $day->reflection_author }}</p>
                                        @endif
                                        <div class="rich-prose mt-3 text-[15px] leading-relaxed text-slate-700">{!! $day->reflection !!}</div>
                                    </section>
                                @endif

                                @if ($day->content_source->isFetched())
                                    <div class="mt-8 space-y-2 border-t border-slate-100 pt-4 text-xs leading-relaxed text-slate-500">
                                        <p>
                                            @if ($day->content_source === \App\Enums\LiturgySourceEnum::USCCB)
                                                {{ __('Readings courtesy of the USCCB; reflection courtesy of Evangelizo.') }}
                                            @else
                                                {{ __('Readings and reflection courtesy of Evangelizo.') }}
                                            @endif
                                        </p>
                                        {{-- The lectionary notice, once for every reading on the page. --}}
                                        <p>{{ __('Lectionary for Mass for Use in the Dioceses of the United States, second typical edition, Copyright © 2001, 1998, 1997, 1986, 1970 Confraternity of Christian Doctrine; Psalm refrain © 1968, 1981, 1997, International Committee on English in the Liturgy, Inc. All rights reserved.') }}</p>
                                    </div>
                                @endif

                                @if (filled($source['url'] ?? null))
                                    <p class="mt-8 border-t border-slate-100 pt-4 text-xs text-slate-500">
                                        {{ __('Full texts:') }} <a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="font-medium text-lime-700 underline">{{ $source['label'] ?: parse_url($source['url'], PHP_URL_HOST) }}</a>
                                    </p>
                                @endif
                            </article>
                        @else
                            @include('site.mass.partials._liturgy-missing')
                        @endif
                    @elseif ($topic === 'saints' && $view === 'day')
                        {{-- ||||||||||||||||| ONE DAY'S SAINT ||||||||||||||||| --}}
                        @if ($day?->hasSaint())
                            <article class="grid gap-6 rounded-xl border border-slate-200/70 bg-white p-5 shadow-[0_2px_14px_rgba(19,41,74,0.06)] sm:p-6 md:grid-cols-[minmax(0,18rem)_1fr]">
                                @if ($day->saint_image)
                                    <img src="{{ $day->saint_image }}" alt="{{ $day->saint_name }}" class="aspect-[3/4] w-full rounded-lg object-cover">
                                @endif
                                <div @class(['md:col-span-2' => ! $day->saint_image])>
                                    <p class="text-sm text-slate-500">{{ $day->liturgical_date->format('j F') }}</p>
                                    <h2 class="mt-1 font-heading text-3xl font-semibold text-navy-900">{{ $day->saint_name }}</h2>
                                    @unless ($day->day_rank->isWeekday())
                                        <p class="mt-2"><x-parish.status :enum="$day->day_rank" /></p>
                                    @endunless
                                    @if ($day->saint_summary)
                                        <div class="rich-prose mt-4 text-[15px] leading-relaxed text-slate-600">{!! $day->saint_summary !!}</div>
                                    @endif
                                    @if ($day->saint_prayer)
                                        <div class="mt-6 rounded-lg bg-cream p-5">
                                            <p class="flex items-center gap-2 text-sm font-semibold text-lime-700"><flux:icon.hand-raised variant="micro" /> {{ __('Let us pray') }}</p>
                                            <div class="rich-prose mt-2 font-heading text-lg leading-relaxed text-navy-900 italic">{!! $day->saint_prayer !!}</div>
                                        </div>
                                    @endif
                                    @if ($day->content_source->isFetched() && ($day->saint_summary || $day->saint_image))
                                        <p class="mt-6 border-t border-slate-100 pt-4 text-xs text-slate-500">{{ __('Saint of the day courtesy of Evangelizo.') }}</p>
                                    @endif
                                </div>
                            </article>
                        @else
                            @include('site.mass.partials._liturgy-missing')
                        @endif
                    @elseif ($view === 'search')
                        {{-- ||||||||||||||||| SAINT SEARCH ||||||||||||||||| --}}
                        <form method="GET" action="{{ route($route) }}" class="mb-5 max-w-md" role="search">
                            <input type="hidden" name="view" value="search">
                            <flux:input name="q" :value="$q" icon="magnifying-glass" :placeholder="__('e.g. Teresa of Avila')" :aria-label="__('Search by name')" />
                        </form>
                        @include('site.mass.partials._saint-grid', ['entries' => $saints])
                    @elseif ($topic === 'saints')
                        @include('site.mass.partials._saint-grid', ['entries' => $days->filter->hasSaint()])
                    @else
                        {{-- ||||||||||||||||| A WEEK OR MONTH OF READINGS ||||||||||||||||| --}}
                        @if ($days->isEmpty())
                            @include('site.mass.partials._liturgy-missing')
                        @else
                            <ol class="space-y-3">
                                @foreach ($days as $entry)
                                    <li>
                                        <a href="{{ route('mass.readings', ['date' => $entry->liturgical_date->toDateString()]) }}" class="flex flex-col gap-1 rounded-xl border border-slate-200/70 bg-white p-4 shadow-[0_2px_14px_rgba(19,41,74,0.06)] transition-shadow hover:shadow-md sm:flex-row sm:items-center sm:gap-5">
                                            <span class="w-28 shrink-0 text-sm font-semibold text-navy-900 tabular-nums">{{ $entry->liturgical_date->format('D j M') }}</span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block font-heading text-lg font-semibold text-navy-900">{{ $entry->title }}</span>
                                                <span class="block text-xs text-slate-500">{{ collect($entry->readings(acclamation: false))->pluck('citation')->implode(' · ') }}</span>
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
</x-layouts.site>
