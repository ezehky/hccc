<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Mass & Liturgy')" :title="__('Catholic prayers')" :crumbs="[__('Mass & Liturgy') => route('mass')]">
        {{ __('The prayers of the Church for every day: the Order of Mass, the Rosary, Benediction, the Stations of the Cross and more.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-5xl space-y-12 px-4 py-12 sm:px-6">
        @if ($rosary)
            <a href="{{ route('prayers.show', $rosary) }}" class="flex flex-col gap-2 rounded-2xl border border-lime-300 bg-lime-50 p-6 transition-colors hover:border-lime-500 sm:flex-row sm:items-center sm:justify-between dark:border-lime-500/30 dark:bg-lime-500/10">
                <div>
                    <p class="text-xs font-semibold tracking-wider text-lime-700 uppercase dark:text-lime-300">{{ __('Today\'s Rosary · :day', ['day' => kWeekdayName(kParishNow()->dayOfWeek)]) }}</p>
                    <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ $rosary->title }}</h2>
                    @if ($rosary->summary)
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $rosary->summary }}</p>
                    @endif
                </div>
                <span class="text-sm font-medium text-lime-700 dark:text-lime-300">{{ __('Pray now') }} &rarr;</span>
            </a>
        @endif

        @if ($sections->isEmpty())
            <x-parish.empty icon="book-open" :title="__('No prayers have been published yet')" />
        @else
            <nav class="flex flex-wrap gap-2" aria-label="{{ __('Sections') }}">
                @foreach ($sections as $categoryValue => $prayers)
                    <flux:button size="sm" variant="ghost" href="#{{ $categoryValue }}">{{ App\Enums\PrayerCategoryEnum::from($categoryValue)->label() }}</flux:button>
                @endforeach
            </nav>

            @foreach ($sections as $categoryValue => $prayers)
                @php($sectionCategory = App\Enums\PrayerCategoryEnum::from($categoryValue))
                <section id="{{ $categoryValue }}" class="scroll-mt-28 space-y-4">
                    <div>
                        <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ $sectionCategory->label() }}</h2>
                        <p class="text-sm text-slate-600 dark:text-slate-400">{{ $sectionCategory->description() }}</p>
                    </div>
                    <ul class="grid gap-3 sm:grid-cols-2">
                        @foreach ($prayers as $prayer)
                            <li>
                                <a href="{{ route('prayers.show', $prayer) }}" class="flex h-full items-start justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 transition-colors hover:border-lime-400 dark:border-white/10 dark:bg-slate-900">
                                    <span>
                                        <span class="block font-heading font-semibold text-ink dark:text-white">{{ $prayer->title }}</span>
                                        @if ($prayer->daysLabel())
                                            <span class="block text-xs font-medium text-lime-700 dark:text-lime-300">{{ $prayer->daysLabel() }}</span>
                                        @endif
                                        @if ($prayer->summary)
                                            <span class="mt-1 block text-sm text-slate-600 dark:text-slate-400">{{ $prayer->summary }}</span>
                                        @endif
                                    </span>
                                    <flux:icon.arrow-right variant="micro" class="mt-1 size-4 shrink-0 text-slate-400" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
    </div>
</div>
</x-layouts.site>
