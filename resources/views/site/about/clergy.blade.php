@php($rankLink = fn (\App\Enums\ClergyRankEnum $option) => route('about.clergy', $option->isPriest() ? [] : ['rank' => $option->value]))
<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Clergy')" :crumbs="[__('Parish') => route('about')]">
        {{ match ($rank) {
            \App\Enums\ClergyRankEnum::POPE => __('The Holy Father, chief shepherd of the Catholic Church.'),
            \App\Enums\ClergyRankEnum::ARCHBISHOP => __('The archbishops of the archdiocese the parish belongs to.'),
            \App\Enums\ClergyRankEnum::BISHOP => __('The bishops who serve the local Church.'),
            \App\Enums\ClergyRankEnum::OTHER => __('Deacons, religious and others who serve the parish.'),
            default => __('The priests serving :parish today, and those who served before.', ['parish' => data_get($_configs, 'name')]),
        } }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 pb-12 sm:px-6">
        {{-- Filters are plain links, so each rank has an address of its own. --}}
        <nav aria-label="{{ __('Clergy by rank') }}" class="mb-8 flex flex-wrap gap-2">
            @foreach ($ranks as $option)
                <a
                    href="{{ $rankLink($option) }}"
                    @if ($option === $rank) aria-current="page" @endif
                    @class([
                        'rounded-full border px-4 py-1.5 text-sm font-medium transition-colors',
                        'border-navy-900 bg-navy-900 text-white' => $option === $rank,
                        'border-slate-200 bg-white text-navy-900 hover:border-lime-400 dark:border-white/10 dark:bg-slate-900 dark:text-white' => $option !== $rank,
                    ])
                >{{ __($option->pluralLabel()) }}</a>
            @endforeach
        </nav>

        @if ($current->isEmpty() && $past->isEmpty())
            <x-parish.empty icon="user" :title="__('Nothing has been published here yet')" />
        @else
            <div class="space-y-12">
                {{-- Serving now first, then those who served before. --}}
                @foreach ([__($rank->pluralLabel()) => $current, __($rank->pastLabel()) => $past] as $heading => $people)
                    @continue($people->isEmpty())
                    <section>
                        <h2 class="mb-4 font-heading text-2xl font-semibold text-navy-900 dark:text-white">{{ $heading }}</h2>
                        <div class="grid gap-6 md:grid-cols-2">
                            @foreach ($people as $person)
                                @php($hasBio = filled($person->bio))
                                <article class="relative flex gap-5 rounded-2xl border border-slate-200 bg-white p-5 transition-colors dark:border-white/10 dark:bg-slate-900 {{ $hasBio ? 'hover:border-lime-400' : '' }}">
                                    <img src="{{ $person->photoUrl() ?? $person->imageUrl() }}" alt="{{ $person->personName() }}" class="h-24 w-24 shrink-0 rounded-xl object-cover">
                                    <div class="min-w-0">
                                        <h3 class="font-heading text-lg font-bold text-ink dark:text-white">
                                            @if ($hasBio)
                                                {{-- The whole card is the link; the stretched ::after covers it. --}}
                                                <a href="{{ route('about.clergy.show', $person) }}" class="after:absolute after:inset-0 after:rounded-2xl focus-visible:outline-2 focus-visible:outline-lime-500">{{ $person->displayName() }}</a>
                                            @else
                                                {{ $person->displayName() }}
                                            @endif
                                        </h3>
                                        @if ($person->position)
                                            <p class="text-sm text-slate-600 dark:text-slate-300">{{ $person->position }}</p>
                                        @endif
                                        @if ($person->tenure())
                                            <p class="mt-1 text-xs font-medium text-lime-700 dark:text-lime-300">{{ $person->tenure() }}</p>
                                        @endif
                                        @if ($hasBio)
                                            <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ str(strip_tags($person->bio))->squish()->limit(140) }}</p>
                                            <p class="mt-2 text-sm font-medium text-lime-700 dark:text-lime-300">{{ __('Read bio') }} &rarr;</p>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        @endif

        {{-- Walk the ranks in order: Pope, archbishops, bishops, priests, other. --}}
        <nav aria-label="{{ __('Other ranks') }}" class="mt-10 flex items-center justify-between gap-4 border-t border-slate-200 pt-6 dark:border-white/10">
            @if ($previous)
                <a href="{{ $rankLink($previous) }}" class="inline-flex items-center gap-2 text-sm font-medium text-lime-700 hover:underline dark:text-lime-300">
                    <flux:icon.arrow-left variant="micro" /> {{ __($previous->pluralLabel()) }}
                </a>
            @else
                <span></span>
            @endif
            @if ($next)
                <a href="{{ $rankLink($next) }}" class="inline-flex items-center gap-2 text-sm font-medium text-lime-700 hover:underline dark:text-lime-300">
                    {{ __($next->pluralLabel()) }} <flux:icon.arrow-right variant="micro" />
                </a>
            @endif
        </nav>
    </div>
</div>
</x-layouts.site>
