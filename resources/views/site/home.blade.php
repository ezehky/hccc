<x-layouts.site>
    {{-- 1. Hero. The parish's approved photographs, crossfading with a slow
    zoom; otherwise a navy band - never a stock image passed off as the parish.
    The slides only turn by themselves when motion is allowed (html.motion-ok);
    the dots always work, and hovering holds the current photo. --}}
    <section
        class="relative isolate overflow-hidden bg-navy-950 text-white"
        x-data="{
            i: 0,
            n: {{ count($heroSlides) }},
            timer: null,
            start() {
                this.stop();
                if (this.n > 1 && document.documentElement.classList.contains('motion-ok')) {
                    this.timer = setInterval(() => this.i = (this.i + 1) % this.n, 7000);
                }
            },
            stop() { clearInterval(this.timer) },
            go(k) { this.i = k; this.start() },
        }"
        x-init="start()"
        @mouseenter="stop()"
        @mouseleave="start()"
    >
        @foreach ($heroSlides as $k => $slide)
            <img
                src="{{ $slide }}"
                alt=""
                @if ($k) loading="lazy" @endif
                style="opacity: {{ $k ? 0 : 1 }}"
                :style="{ opacity: i === {{ $k }} ? 1 : 0 }"
                :class="{ 'kenburns': i === {{ $k }} }"
                class="absolute inset-0 -z-10 h-full w-full object-cover transition-opacity duration-[1600ms] ease-in-out"
            >
        @endforeach

        <div class="absolute inset-0 -z-10 bg-gradient-to-r from-black/75 via-black/40 to-black/10"></div>

        @if (count($heroSlides) > 1)
            <div class="absolute right-4 bottom-24 z-10 flex gap-2 sm:right-6 sm:bottom-28">
                @foreach ($heroSlides as $k => $slide)
                    <button
                        type="button"
                        @click="go({{ $k }})"
                        :aria-current="i === {{ $k }}"
                        :class="i === {{ $k }} ? 'w-7 bg-white' : 'w-2.5 bg-white/50 hover:bg-white/80'"
                        class="h-2.5 rounded-full transition-all duration-300"
                        aria-label="{{ __('Show photo :number', ['number' => $k + 1]) }}"
                    ></button>
                @endforeach
            </div>
        @endif

        <div class="mx-auto grid w-full max-w-7xl gap-10 px-4 pt-20 pb-32 sm:px-6 sm:pt-24 sm:pb-36 lg:grid-cols-[1.4fr_1fr] lg:items-center">
            <div>
                <p class="rise text-xs font-medium tracking-[0.35em] text-white/85 uppercase">{{ __('Welcome to') }}</p>
                <h1 class="rise mt-4 max-w-2xl font-heading text-5xl leading-[1.02] font-semibold text-white sm:text-6xl lg:text-7xl" style="--delay: 120ms">
                    {{ $_configs['name'] }}
                </h1>
                <p class="rise mt-2 font-heading text-2xl text-white/90 sm:text-3xl" style="--delay: 240ms">
                    {!! $parish['tagline'] !!}
                </p>
                <p class="rise mt-5 max-w-xl text-base leading-relaxed text-white/85 sm:text-lg" style="--delay: 360ms">
                    {!! $parish['welcome'] !!}
                </p>
                <div class="rise mt-8 flex flex-wrap gap-3" style="--delay: 480ms">
                    <a
                        href="{{ route('mass.book') }}"
                        class="inline-flex items-center gap-2 rounded-full bg-gradient-to-b from-brand-400 to-brand-500 px-6 py-3 text-sm font-semibold text-navy-950 shadow-[0_6px_20px_color-mix(in_oklab,var(--color-brand-500)_40%,transparent)] transition hover:from-brand-300 hover:to-brand-400 active:scale-[0.98]"
                    >
                        <flux:icon.calendar-days class="size-5" /> {{ __('Book a Mass') }} <flux:icon.arrow-right variant="micro" />
                    </a>
                    <a href="{{ route('calendar') }}" class="inline-flex items-center gap-2 rounded-full border border-white/70 px-6 py-3 text-sm font-semibold text-white transition hover:bg-white/10 active:scale-[0.98]">
                        <flux:icon.calendar class="size-5" /> {{ __('Parish Calendar') }}
                    </a>
                    {{-- One video button, in order: today's livestream; the latest
                         homily with a recording, played in a popup that only puts the
                         player on the page once opened and takes it off on close;
                         else the ordinary link to the videos. --}}
                    @if ($liveMass)
                        <a href="{{ $liveMass->live_url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-3 rounded-full border border-white/40 bg-black/20 py-1.5 ps-1.5 pe-5 text-sm font-semibold text-white backdrop-blur transition hover:bg-black/35 pulse-border">
                            <span class="grid h-9 w-9 place-items-center rounded-full bg-red-600 text-white"><flux:icon.signal variant="solid" class="size-4" /></span>
                            {{ __('Watch Live') }}
                        </a>
                    @elseif ($latestHomily)
                        <div x-data="{ playing: false }" class="contents">
                            <button type="button" x-on:click="playing = true; $flux.modal('homily-video').show()" class="inline-flex items-center gap-3 rounded-full border border-white/40 bg-black/20 py-1.5 ps-1.5 pe-5 text-sm font-semibold text-white backdrop-blur transition hover:bg-black/35 pulse-border">
                                <span class="grid h-9 w-9 place-items-center rounded-full bg-white text-navy-950"><flux:icon.play variant="solid" class="size-4" /></span>
                                {{ __('Watch Homily') }}
                            </button>
                            <flux:modal name="homily-video" class="w-full max-w-4xl p-0!" x-on:close="playing = false">
                                <div class="aspect-video overflow-hidden rounded-t-xl bg-navy-950">
                                    <template x-if="playing">
                                        <iframe src="{{ $latestHomily->video->embedUrl() }}" title="{{ $latestHomily->homily_title }}" class="h-full w-full" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                                    </template>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                                    <div class="min-w-0">
                                        <p class="font-heading text-lg font-bold text-ink">{{ $latestHomily->homily_title }}</p>
                                        <p class="text-sm text-slate-500">{{ $latestHomily->mass_date->format('l, j F Y') }}@if ($latestHomily->homilist) · {{ $latestHomily->homilist->displayName() }}@endif</p>
                                    </div>
                                    <flux:button :href="route('mass.homily', $latestHomily)" size="sm" icon-trailing="arrow-right">{{ __('Read the homily') }}</flux:button>
                                </div>
                            </flux:modal>
                        </div>
                    @else
                        <a href="{{ route('activities', ['show' => 'videos']) }}" class="inline-flex items-center gap-3 rounded-full border border-white/40 bg-black/20 py-1.5 ps-1.5 pe-5 text-sm font-semibold text-white backdrop-blur transition hover:bg-black/35 pulse-border">
                            <span class="grid h-9 w-9 place-items-center rounded-full bg-white text-navy-950"><flux:icon.play variant="solid" class="size-4" /></span>
                            {{ __('Watch Parish Video') }}
                        </a>
                    @endif
                </div>
            </div>

            {{-- Today's Gospel in one line, falling back to a standing prayer on a day
                 nobody has entered or the feed has not filled. --}}
            <blockquote class="rise hidden max-w-xs justify-self-end lg:block" style="--delay: 600ms">
                @if (filled($liturgy?->gospel_theme))
                    <p class="text-xs font-medium tracking-[0.3em] text-brand-300 uppercase">{{ __('Gospel of the Day') }}</p>
                    <p class="mt-3 font-heading text-2xl leading-snug text-white/95 italic">{{ $liturgy->gospel_theme }}</p>
                    @if (filled($liturgy->gospel))
                        <a href="{{ route('mass.readings') }}" class="mt-3 inline-flex items-center gap-1.5 text-sm text-white/80 hover:text-white">
                            {{ $liturgy->gospel }} <flux:icon.arrow-right variant="micro" />
                        </a>
                    @endif
                @else
                    @php($heroQuote = array_key_exists('hero_quote', (array) data_get($_configs, 'parish')) ? data_get($_configs, 'parish.hero_quote') : __('We adore You, O Christ, and we praise You, because by Your Holy Cross You have redeemed the world.'))
                    @if (filled($heroQuote))
                        <p class="font-heading text-2xl leading-snug text-white/95 italic">“{{ $heroQuote }}”</p>
                    @endif
                @endif
            </blockquote>
        </div>
    </section>

    {{-- 2. Quick services, overlapping the hero. --}}
    <div class="relative z-10 mx-auto -mt-20 w-full max-w-7xl px-4 sm:px-6">
        <nav aria-label="{{ __('Parish services') }}" style="--delay: 700ms" class="rise grid grid-cols-2 overflow-hidden rounded-xl bg-white shadow-[0_10px_40px_color-mix(in_oklab,var(--color-navy-900)_14%,transparent)] md:grid-cols-3 lg:grid-cols-6 dark:bg-navy-900">
            @foreach ($quickServices as $service)
                <a href="{{ $service['link'] }}" class="group flex items-center gap-3 border-slate-100 p-4 transition-colors hover:bg-cream max-lg:border-b md:[&:not(:nth-child(3n))]:border-r lg:border-r lg:last:border-r-0 dark:border-white/10 dark:hover:bg-white/5">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-brand-50 text-brand-600 ring-1 ring-brand-100 dark:bg-brand-500/10 dark:ring-brand-500/20">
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
        {{-- The parish priest's welcome: photo on one side, his words on the other.
             Needs both the message (Parish settings) and a current parish priest. --}}
        @if ($priest && filled(strip_tags($parish['priest_message'] ?? '')))
            <section class="reveal mx-auto grid w-full max-w-7xl items-center gap-8 px-4 sm:px-6 lg:grid-cols-2 lg:gap-16" x-intersect.once="$el.classList.add('is-in')">
                @if ($priest->photoUrl())
                    <img src="{{ $priest->photoUrl() }}" alt="{{ $priest->personName() }}" class="aspect-[4/5] w-full rounded-xl object-cover object-top shadow-[0_10px_40px_color-mix(in_oklab,var(--color-navy-900)_14%,transparent)] max-lg:max-w-md max-lg:justify-self-center">
                @endif
                <div @class(['lg:col-span-2 lg:max-w-3xl' => ! $priest->photoUrl()])>
                    <p class="text-xs font-semibold tracking-[0.2em] text-slate-500 uppercase">{{ __('Welcome') }}</p>
                    <h2 class="mt-3 font-heading text-3xl font-semibold text-navy-900 sm:text-4xl dark:text-white">
                        {{ __('A Message from Our Parish Priest') }}
                    </h2>
                    <p class="mt-2 text-sm font-medium text-brand-600">
                        {{ $priest->displayName() }}
                        @if ($priest->position) · {{ $priest->position }}@endif
                    </p>
                    {{-- Sanitised on save in Parish settings. --}}
                    <div class="rich-prose mt-6 text-base leading-relaxed text-slate-600 dark:text-slate-300">
                        {!! $parish['priest_message'] !!}
                    </div>
                    <a href="{{ route('about') }}" class="mt-8 inline-flex items-center gap-1.5 rounded-full bg-brand-400 px-6 py-2.5 text-sm font-semibold text-navy-950 shadow-sm transition hover:bg-brand-300 active:scale-[0.98]">
                        {{ __('The Parish') }} <flux:icon.arrow-right variant="micro" />
                    </a>
                </div>
            </section>
        @endif

        {{-- 3. Today at the parish, today's readings, saint of the day. --}}
        <div class="mx-auto grid w-full max-w-7xl gap-5 px-4 sm:px-6 lg:grid-cols-3">
            <div class="reveal relative isolate overflow-hidden rounded-xl bg-navy-900 p-6 text-white shadow-[0_10px_30px_color-mix(in_oklab,var(--color-navy-900)_25%,transparent)]" x-intersect.once="$el.classList.add('is-in')">
                @if ($cardImages['today'])
                    <img src="{{ $cardImages['today'] }}" alt="" loading="lazy" class="absolute inset-0 -z-10 h-full w-full object-cover opacity-25">
                    <div class="absolute inset-0 -z-10 bg-gradient-to-br from-navy-900/95 via-navy-900/85 to-navy-900/60"></div>
                @else
                    <x-parish.card-art name="church" class="absolute -right-8 -bottom-6 -z-10 w-64 text-white/[0.07]" />
                @endif
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-heading text-2xl font-semibold">{{ __('Today at the Parish') }}</h2>
                        <p class="text-sm text-white/70">{{ kParishNow()->format('l, j F Y') }}</p>
                    </div>
                    <a
                        href="{{ route('mass.times') }}"
                        class="inline-flex shrink-0 items-center gap-1 rounded-full border border-white/40 px-3 py-1 text-[11px] font-medium hover:bg-white/10"
                    >
                        {{ __('View Full Schedule') }} <flux:icon.arrow-right variant="micro" class="size-3" />
                    </a>
                </div>

                <dl class="mt-5 divide-y divide-white/10 text-sm">
                    <div class="flex gap-3 pb-4">
                        <flux:icon.calendar-days class="size-5 shrink-0 text-brand-300" />
                        <div class="min-w-0 flex-1">
                            <dt class="font-semibold">{{ __('Mass Times') }}</dt>
                            @forelse ($todaysMasses as $mass)
                                <dd @class(['mt-1 flex justify-between gap-4', 'text-red-300' => $mass->status->isCancelled()])>
                                    <span @class(['max-w-20 shrink-0 font-semibold tabular-nums', 'line-through' => $mass->status->isCancelled()])>
                                        {{ $mass->timeLabel() }}
                                    </span>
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
                    @if ($todaysConfession->isNotEmpty())
                        <div class="flex gap-3 py-4">
                            <flux:icon.sparkles class="size-5 shrink-0 text-brand-300" />
                            <div class="min-w-0 flex-1">
                                <dt class="font-semibold">{{ __('Confession & Adoration') }}</dt>
                                @foreach ($todaysConfession as $row)
                                    <dd class="mt-1">
                                        <span class="font-semibold">{{ $row['title'] }}</span>@if (filled($row['note']))<span class="text-white/75"> — {{ $row['note'] }}</span>@endif
                                    </dd>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <div class="flex gap-3 pt-4">
                        <flux:icon.building-office class="size-5 shrink-0 text-brand-300" />
                        <div class="min-w-0 flex-1">
                            <dt class="font-semibold">{{ __('Office Hours') }}</dt>
                            <dd class="mt-1 text-white/75 tabular-nums">
                                {!! $officeHoursToday !!}
                            </dd>
                        </div>
                    </div>
                </dl>

                @if ($exceptions->isNotEmpty())
                    <div class="mt-4 rounded-lg bg-white/10 px-3 py-2 text-xs text-white/85">
                        <p class="font-semibold text-brand-300">{{ __('Schedule changes this week') }}</p>
                        @foreach ($exceptions->take(3) as $exception)
                            <p>{!! $exception->displayText !!}</p>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="reveal relative isolate overflow-hidden rounded-xl border border-brand-100 bg-gradient-to-br from-cream to-brand-50 p-6 shadow-[0_2px_14px_color-mix(in_oklab,var(--color-navy-900)_6%,transparent)] dark:border-white/10 dark:from-navy-900 dark:to-navy-900" style="--delay: 120ms" x-intersect.once="$el.classList.add('is-in')">
                @if ($cardImages['readings'])
                    <img src="{{ $cardImages['readings'] }}" alt="" loading="lazy" class="absolute inset-y-0 right-0 -z-10 h-full w-3/5 object-cover [mask-image:linear-gradient(to_right,transparent,#000_55%)]">
                @else
                    <x-parish.card-art name="book" class="absolute -right-6 -bottom-8 -z-10 w-56 text-brand-600/20" />
                @endif
                <div class="flex items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 font-heading text-2xl font-semibold text-navy-900 dark:text-white">
                        <flux:icon.book-open class="size-6 text-brand-500" /> {{ __("Today's Readings") }}
                    </h2>
                    <a href="{{ route('mass.calendar') }}" class="text-xs font-medium text-brand-600 hover:underline">
                        {{ __('Liturgical Calendar') }}
                    </a>
                </div>
                <p class="mt-4 font-heading text-lg leading-snug text-navy-900 dark:text-white">
                    {{ $liturgy?->title ?? kParishNow()->format('l, j F Y') }}
                </p>
                @if ($liturgy?->readings())
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach ($liturgy->readings(acclamation: false) as $label => $reading)
                            <div>
                                <dt class="font-medium text-brand-700">{{ __($label) }}</dt>
                                <dd class="text-slate-600">{{ $reading['citation'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @else
                    <p class="mt-3 text-sm leading-relaxed whitespace-pre-line text-slate-600 dark:text-slate-300">{{ filled($readings['note'] ?? null) ? str($readings['note'])->limit(220) : __("Reflect on the Word of God with today's Mass readings.") }}</p>
                @endif
                <a href="{{ route('mass.readings') }}" class="mt-6 inline-flex items-center gap-1.5 rounded-full bg-brand-500 px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-600 active:scale-[0.98]">
                    {{ __('Read Full Readings') }} <flux:icon.arrow-right variant="micro" />
                </a>
            </div>

            <div class="reveal relative isolate flex min-h-72 flex-col justify-end overflow-hidden rounded-xl bg-navy-900 p-6 text-white shadow-[0_10px_30px_color-mix(in_oklab,var(--color-navy-900)_25%,transparent)]" style="--delay: 240ms" x-intersect.once="$el.classList.add('is-in')">
                @if ($liturgy?->saint_image)
                    <img src="{{ $liturgy->saint_image }}" alt="Saint Image" class="absolute inset-0 -z-10 h-full w-full object-cover">
                @else
                    <div class="absolute inset-0 -z-10 bg-[radial-gradient(circle_at_80%_20%,color-mix(in_oklab,var(--color-brand-500)_35%,transparent),transparent_55%),linear-gradient(160deg,var(--color-navy-800),var(--color-navy-950))]"></div>
                @endif
                <div class="absolute inset-0 -z-10 bg-gradient-to-r from-black/75 via-black/45 to-transparent"></div>
                <h2 class="font-heading text-2xl font-semibold">{{ __('Saint of the Day') }}</h2>
                @if ($liturgy?->hasSaint())
                    <p class="font-heading text-xl text-white/95">{{ $liturgy->saint_name }}</p>
                @endif
                <p class="text-sm text-white/75">{{ kParishNow()->format('j F') }}</p>
                <p class="mt-3 max-w-64 text-sm leading-relaxed text-white/85">{{ $liturgy?->saint_summary ? str(strip_tags($liturgy->saint_summary))->limit(160) : (filled($saint['note'] ?? null) ? str($saint['note'])->limit(160) : __('Discover the lives of the saints and be inspired by their faith.')) }}</p>
                <a href="{{ route('mass.saints') }}" class="mt-5 inline-flex w-fit items-center gap-1.5 rounded-full bg-white px-5 py-2 text-sm font-semibold text-navy-900 transition hover:bg-brand-50 active:scale-[0.98]">
                    {{ __('Learn More') }} <flux:icon.arrow-right variant="micro" />
                </a>
            </div>
        </div>

        {{-- 4. Announcements --}}
        @if ($notices->isNotEmpty())
            <section class="mx-auto w-full max-w-7xl px-4 sm:px-6">
                <div class="reveal rounded-xl bg-navy-50 p-4 sm:p-5 dark:bg-navy-900" x-intersect.once="$el.classList.add('is-in')">
                    <div class="mb-4 flex items-center justify-between gap-4">
                        <h2 class="flex items-center gap-3 font-heading text-2xl font-semibold text-navy-900 dark:text-white">
                            <flux:icon.megaphone class="size-7 text-navy-700 dark:text-navy-300" /> {{ __('Parish Announcements') }}
                        </h2>
                        <a href="{{ route('notices') }}" class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white px-4 py-1.5 text-xs font-semibold text-navy-900 shadow-sm hover:border-brand-400">{{ __('View All') }} <flux:icon.arrow-right variant="micro" class="size-3.5" /></a>
                    </div>
                    <div class="grid overflow-hidden rounded-lg bg-white sm:grid-cols-2 lg:grid-cols-4 dark:bg-navy-950">
                        @foreach ($notices as $notice)
                            <a href="{{ route('notices.show', $notice->slug) }}" class="flex gap-3 border-slate-100 p-4 transition-colors hover:bg-cream max-lg:border-b lg:border-r lg:last:border-r-0 dark:border-white/10 dark:hover:bg-white/5">
                                <span @class([
                                    'h-fit shrink-0 rounded px-2 py-0.5 text-[11px] font-semibold text-white',
                                    'bg-red-600' => $notice->is_pinned,
                                    'bg-brand-500' => ! $notice->is_pinned && $notice->society_id,
                                    'bg-navy-600' => ! $notice->is_pinned && ! $notice->society_id,
                                ])>{{ $notice->is_pinned ? __('Pinned') : ($notice->society_id ? __('Society') : __('General')) }}</span>
                                <span class="min-w-0">
                                    <span class="line-clamp-2 block text-[13px] font-medium text-navy-900 dark:text-white">
                                        {{ $notice->title }}
                                    </span>
                                    <span class="mt-1 block text-xs text-slate-500">
                                        {{ $notice->getDateDiff() }}
                                    </span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        {{-- 5. Events --}}
        <x-parish.section :title="__('Upcoming Events & Activities')" icon="calendar-days" :link="route('events')" :link-label="__('View All Events')">
            @if ($events->isEmpty())
                <x-parish.empty icon="calendar" :title="__('No upcoming events have been published')">{{ __('Weekly Masses are always on the calendar.') }}</x-parish.empty>
            @else
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($events as $event)
                        @php($starts = $event->starts_on)
                        <a href="{{ route('events.show', $event) }}" style="--delay: {{ $loop->index * 90 }}ms" x-intersect.once="$el.classList.add('is-in')" class="reveal group flex flex-col overflow-hidden rounded-xl border border-slate-200/70 bg-white shadow-[0_2px_14px_color-mix(in_oklab,var(--color-navy-900)_6%,transparent)] transition-shadow hover:shadow-[0_8px_28px_color-mix(in_oklab,var(--color-navy-900)_12%,transparent)] dark:border-white/10 dark:bg-navy-900">
                            <div class="relative aspect-video overflow-hidden bg-navy-100 dark:bg-navy-800">
                                @if ($event->image)
                                    <img src="{{ $event->imageUrl() }}" alt="{{ $event->title }}" loading="lazy" class="h-full w-full object-cover transition-transform duration-300 ease-out-strong group-hover:scale-[1.03]">
                                @endif
                                <span class="absolute top-3 left-3 rounded-md bg-white px-2.5 py-1 text-center shadow-md">
                                    <span class="block text-[10px] font-semibold tracking-wide text-slate-500 uppercase">{{ $starts->format('M') }}</span>
                                    <span class="block text-xl leading-none font-bold text-navy-900">{{ $starts->format('d') }}</span>
                                </span>
                                @if (filled($event->live_url))
                                    {{-- The card is one link already, so the stream itself is on the event page. --}}
                                    <span class="absolute top-3 right-3 inline-flex items-center gap-1.5 rounded-full bg-red-600 px-2.5 py-1 text-[11px] font-semibold text-white shadow-md">
                                        <span class="relative flex size-2" aria-hidden="true"><span class="live-ping absolute inline-flex h-full w-full rounded-full bg-white opacity-75"></span><span class="relative inline-flex size-2 rounded-full bg-white"></span></span>
                                        {{ __('Live stream') }}
                                    </span>
                                @endif
                            </div>
                            <div class="flex flex-1 flex-col p-4">
                                <h3 class="font-heading text-xl leading-snug font-semibold text-navy-900 dark:text-white">{{ $event->title }}</h3>
                                @unless ($event->event_status->isScheduled())
                                    <p class="mt-1"><x-parish.status :enum="$event->event_status" /></p>
                                @endunless
                                <div class="mt-auto flex items-end justify-between gap-2 pt-3 text-xs text-slate-500">
                                    <span class="flex flex-wrap gap-x-4 gap-y-1">
                                        <span class="inline-flex items-center gap-1"><flux:icon.clock variant="micro" class="size-3.5" />{{ kParishTime($event->start_time) }}</span>
                                        @if ($event->location)
                                            <span class="inline-flex items-center gap-1"><flux:icon.map-pin variant="micro" class="size-3.5" />{{ $event->location }}</span>
                                        @endif
                                    </span>
                                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full border border-slate-200 text-navy-900 transition-colors group-hover:border-brand-500 group-hover:bg-brand-500 group-hover:text-white dark:text-white"><flux:icon.arrow-right variant="micro" class="size-3.5" /></span>
                                </div>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </x-parish.section>

        {{-- 6. Harvest, projects and the latest news --}}
        <div class="mx-auto grid w-full max-w-7xl gap-5 px-4 sm:px-6 lg:grid-cols-3">
            @if ($harvest)
                <div class="reveal relative isolate flex min-h-60 flex-col justify-between overflow-hidden rounded-xl bg-gradient-to-br from-brand-700 via-brand-600 to-brand-400 p-6 text-white" x-intersect.once="$el.classList.add('is-in')">
                    @if ($harvest->image)
                        <img
                            src="{{ $harvest->imageUrl() }}"
                            alt="{{ $harvest->theme ?: __('Harvest :year', ['year' => $harvest->year]) }}"
                            class="absolute inset-0 -z-10 h-full w-full object-cover opacity-35 mix-blend-overlay"
                        >
                    @else
                        <x-parish.card-art name="wheat" class="absolute -right-4 -bottom-6 -z-10 w-52 text-white/20" />
                    @endif
                    <div>
                        <h2 class="font-heading text-2xl font-semibold">
                            {{ __('Harvest & Bazaar :year', ['year' => $harvest->year]) }}
                        </h2>
                        @if ($harvest->theme)
                            <p class="mt-3 text-sm text-white/80">{{ __('Theme') }}:</p>
                            <p class="font-heading text-lg leading-snug">{{ $harvest->theme }}</p>
                        @endif
                        @if ($nextHarvestActivity)
                            <p class="mt-2 text-xs text-white/85">
                                {{ __('Next') }}: {{ $nextHarvestActivity->title }}
                                @if ($nextHarvestActivity->activity_date) · {{ $nextHarvestActivity->activity_date->format('j M') }}@endif
                            </p>
                        @endif
                    </div>
                    <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-3">
                        <a href="{{ route('harvest.levy', $harvest->year) }}" class="inline-flex items-center gap-1.5 rounded-full bg-brand-300 px-5 py-2 text-sm font-semibold text-navy-950 shadow-sm transition hover:bg-brand-200 active:scale-[0.98]">{{ __('Pay Harvest Levy') }} <flux:icon.arrow-right variant="micro" /></a>
                        <span class="flex items-center gap-3 text-xs font-medium text-white/90">
                            <a href="{{ route('harvest') }}" class="hover:underline">{{ __('View Activities') }}</a>
                            <span aria-hidden="true" class="text-white/50">|</span>
                            <a href="{{ route('activities') }}" class="hover:underline">{{ __('Gallery & Videos') }}</a>
                        </span>
                    </div>
                </div>
            @else
                <div class="reveal relative isolate flex min-h-60 flex-col justify-between overflow-hidden rounded-xl bg-gradient-to-br from-brand-700 via-brand-600 to-brand-400 p-6 text-white" x-intersect.once="$el.classList.add('is-in')">
                    <x-parish.card-art name="wheat" class="absolute -right-4 -bottom-6 -z-10 w-52 text-white/20" />
                    <div>
                        <h2 class="font-heading text-2xl font-semibold">{{ __('Support the Parish') }}</h2>
                        <p class="mt-2 text-sm text-white/85">{{ __('Tithes, thanksgiving, projects and free-will gifts.') }}</p>
                    </div>
                    <a href="{{ route('give') }}" class="mt-5 inline-flex w-fit items-center gap-1.5 rounded-full bg-brand-300 px-5 py-2 text-sm font-semibold text-navy-950 hover:bg-brand-200">{{ __('Give') }} <flux:icon.arrow-right variant="micro" /></a>
                </div>
            @endif

            <div class="reveal relative isolate flex min-h-60 flex-col justify-between overflow-hidden rounded-xl bg-gradient-to-br from-navy-700 to-navy-500 p-6 text-white" style="--delay: 120ms" x-intersect.once="$el.classList.add('is-in')">
                @if ($project?->image)
                    <img src="{{ $project->imageUrl() }}" alt="{{ $project->title }}" class="absolute inset-0 -z-10 h-full w-full object-cover">
                    <div class="absolute inset-0 -z-10 bg-gradient-to-r from-navy-900/90 via-navy-800/60 to-transparent"></div>
                @else
                    <x-parish.card-art name="church" class="absolute -right-6 -bottom-4 -z-10 w-56 text-white/15" />
                @endif
                <div>
                    <h2 class="font-heading text-2xl font-semibold">{{ __('Parish Projects') }}</h2>
                    <p class="mt-2 max-w-[15rem] text-sm text-white/85">{{ $project?->summary ? str($project->summary)->limit(90) : __('Support our ongoing and future projects to build a stronger parish community.') }}</p>
                </div>
                <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-3">
                    <a href="{{ route('give') }}" class="inline-flex items-center gap-1.5 rounded-full bg-brand-400 px-5 py-2 text-sm font-semibold text-navy-950 shadow-sm transition hover:bg-brand-300 active:scale-[0.98]">{{ __('Support a Project') }} <flux:icon.arrow-right variant="micro" /></a>
                    <span class="flex items-center gap-3 text-xs font-medium text-white/90">
                        <a href="{{ route('projects') }}" class="hover:underline">{{ __('View Projects') }}</a>
                        <span aria-hidden="true" class="text-white/50">|</span>
                        <a href="{{ route('activities') }}" class="hover:underline">{{ __('Gallery') }}</a>
                    </span>
                </div>
            </div>

            <div class="reveal relative isolate flex min-h-60 flex-col justify-between overflow-hidden rounded-xl bg-gradient-to-br from-[#2a1d10] to-[#120c06] p-6 text-white" style="--delay: 240ms" x-intersect.once="$el.classList.add('is-in')">
                @if ($post?->image)
                    <img src="{{ $post->image->url() }}" alt="{{ $post->image->alt_text ?: $post->title }}" class="absolute inset-0 -z-10 h-full w-full object-cover">
                    <div class="absolute inset-0 -z-10 bg-gradient-to-r from-black/85 via-black/55 to-transparent"></div>
                @else
                    <x-parish.card-art name="chalice" class="absolute -right-4 -bottom-4 -z-10 w-48 text-brand-300/25" />
                @endif
                {{-- The latest post is whatever was published last, which is news far
                     more often than a homily - so the card says news. Reflections have
                     their own section on the Mass & Liturgy page. --}}
                <div>
                    <h2 class="font-heading text-2xl font-semibold">{{ __('Parish News') }}</h2>
                    <p class="mt-2 max-w-[15rem] text-sm text-white/85">
                        {{ $post ? $post->title : __('News from the parish will appear here.') }}
                    </p>
                </div>
                <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-3">
                    @if ($post)
                        <a href="{{ route('blog.show', $post) }}" class="inline-flex items-center gap-1.5 rounded-full bg-brand-400 px-5 py-2 text-sm font-semibold text-navy-950 shadow-sm transition hover:bg-brand-300 active:scale-[0.98]">{{ __('Read Now') }} <flux:icon.arrow-right variant="micro" /></a>
                    @endif
                    <span class="flex items-center gap-3 text-xs font-medium text-white/90">
                        <a href="{{ route('blog.index') }}" class="hover:underline">{{ __('All News') }}</a>
                        <span aria-hidden="true" class="text-white/50">|</span>
                        <a href="{{ route('activities', ['show' => 'videos']) }}" class="hover:underline">{{ __('Videos') }}</a>
                    </span>
                </div>
            </div>
        </div>

        {{-- 7. Societies --}}
        <div class="mx-auto grid w-full max-w-7xl gap-5 px-4 sm:px-6">
            <div class="reveal rounded-xl border border-slate-200/70 bg-white p-6 shadow-[0_2px_14px_color-mix(in_oklab,var(--color-navy-900)_6%,transparent)] dark:border-white/10 dark:bg-navy-900" x-intersect.once="$el.classList.add('is-in')">
                <div class="flex items-start gap-4">
                    <span class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-brand-50 text-brand-600 ring-1 ring-brand-100"><flux:icon.user-group class="size-7" /></span>
                    <div>
                        <h2 class="font-heading text-2xl font-semibold text-navy-900 dark:text-white">{{ __('Lay Societies & Apostolates') }}</h2>
                        <p class="text-sm text-slate-500">{{ __('Faith in Action — Serving God and Community') }}</p>
                    </div>
                </div>
                @if ($societies->isEmpty())
                    <p class="mt-6 text-sm text-slate-500">{{ __('The society directory is being prepared.') }}</p>
                @else
                    <div class="mt-6 grid grid-cols-3 gap-4 sm:grid-cols-6">
                        @foreach ($societies as $society)
                            <a href="{{ route('societies.show', $society) }}" class="group flex flex-col items-center gap-2 text-center">
                                @if ($society->image)
                                    <img
                                        src="{{ $society->imageUrl() }}"
                                        alt="{{ $society->name }}"
                                        class="h-14 w-14 rounded-full object-cover ring-2 ring-brand-200 transition group-hover:ring-brand-500"
                                    >
                                @else
                                    <span class="grid h-14 w-14 place-items-center rounded-full bg-navy-900 text-sm font-bold text-white ring-2 ring-brand-200 transition group-hover:ring-brand-500">
                                        {{ $society->initials() }}
                                    </span>
                                @endif
                                <span class="line-clamp-2 text-xs font-medium text-navy-900 dark:text-slate-200">{{ $society->name }}</span>
                            </a>
                        @endforeach
                        <a href="{{ route('societies') }}" class="group flex flex-col items-center gap-2 text-center">
                            <span class="grid h-14 w-14 place-items-center rounded-full bg-brand-50 text-brand-600 ring-2 ring-brand-100 transition group-hover:ring-brand-500"><flux:icon.ellipsis-horizontal class="size-6" /></span>
                            <span class="text-xs font-medium text-navy-900 dark:text-slate-200">{{ __('More') }}</span>
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-layouts.site>
