<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="$mass->mass_date->format('l, j F Y').' · '.$mass->timeAndPlace()" :title="$mass->homily_title" :crumbs="[__('Mass & Liturgy') => route('mass'), __('Homilies') => route('mass.homilies')]">
        @if ($mass->homilist)
            {{ __('Preached by :name', ['name' => $mass->homilist->displayName()]) }}
        @endif
        @if ($mass->live_url)
            <x-slot:actions>
                <flux:button :href="$mass->live_url" target="_blank" rel="noopener" icon="signal" variant="primary" class="pulse-border">{{ $mass->isLiveToday() ? __('Watch Live') : __('Watch the livestream') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-4xl space-y-8 px-4 pb-12 sm:px-6">
        @if ($mass->video)
            <div class="aspect-video overflow-hidden rounded-2xl bg-navy-950">
                <iframe src="{{ $mass->video->embedUrl() }}" title="{{ $mass->homily_title }}" class="h-full w-full" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" loading="lazy"></iframe>
            </div>
        @elseif ($mass->homily_image)
            <img src="{{ $mass->homily_image }}" alt="{{ $mass->homily_title }}" class="aspect-video w-full rounded-2xl object-cover">
        @endif

        @if ($liturgy)
            <aside class="rounded-2xl border border-brand-300 bg-brand-50 p-5 text-sm">
                <p class="font-heading text-base font-bold text-ink">{{ $liturgy->title }}</p>
                <p class="mt-1 text-slate-700">{{ collect([$liturgy->first_reading, $liturgy->psalm, $liturgy->second_reading, $liturgy->gospel])->filter()->join(' · ') }}</p>
                <a href="{{ route('mass.readings', ['date' => $mass->mass_date->toDateString()]) }}" class="mt-2 inline-block font-medium text-brand-700 hover:underline">{{ __("Read the day's readings") }} &rarr;</a>
            </aside>
        @endif

        @if ($mass->homily_summary)
            <p class="font-heading text-xl leading-relaxed text-ink">{{ $mass->homily_summary }}</p>
        @endif

        @if (filled($mass->homily))
            {{-- Sanitised on save, like every rich-text body. --}}
            <div class="rich-prose text-[15px] leading-relaxed text-slate-700">{!! $mass->homily !!}</div>
        @endif

        @if ($previous || $next)
            <nav aria-label="{{ __('More homilies') }}" class="grid gap-3 border-t border-slate-200 pt-6 sm:grid-cols-2">
                @if ($previous)
                    <a href="{{ route('mass.homily', $previous) }}" class="group rounded-xl border border-slate-200 bg-white p-4 hover:border-brand-400">
                        <span class="flex items-center gap-1 text-xs font-semibold tracking-wider text-brand-700 uppercase"><flux:icon.arrow-left variant="micro" /> {{ __('Previous') }} · {{ $previous->mass_date->format('j M Y') }}</span>
                        <span class="mt-1 block font-heading font-semibold text-ink group-hover:text-brand-700">{{ $previous->homily_title }}</span>
                    </a>
                @else
                    <span class="hidden sm:block"></span>
                @endif
                @if ($next)
                    <a href="{{ route('mass.homily', $next) }}" class="group rounded-xl border border-slate-200 bg-white p-4 text-right hover:border-brand-400">
                        <span class="flex items-center justify-end gap-1 text-xs font-semibold tracking-wider text-brand-700 uppercase">{{ $next->mass_date->format('j M Y') }} · {{ __('Next') }} <flux:icon.arrow-right variant="micro" /></span>
                        <span class="mt-1 block font-heading font-semibold text-ink group-hover:text-brand-700">{{ $next->homily_title }}</span>
                    </a>
                @endif
            </nav>
        @endif

        @if ($more->isNotEmpty())
            <section class="border-t border-slate-200 pt-8">
                <h2 class="font-heading text-xl font-bold text-ink">{{ __('More homilies') }}</h2>
                <div class="mt-4 grid gap-5 sm:grid-cols-3">
                    @foreach ($more as $other)
                        @include('site.mass.partials.homily-card', ['mass' => $other])
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</div>
</x-layouts.site>
