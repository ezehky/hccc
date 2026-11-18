<?php

use App\Enums\PrayerCategoryEnum;
use App\Models\Prayer;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The prayer book, a section per category, with today's Rosary mysteries
 * lifted to the top so nobody has to remember which day is which.
 *
 * A Livewire page rather than a controller one so that, with a hundred
 * prayers in it, the list narrows as the visitor types. Both filters stay in
 * the query string - "?section=rosary&q=sorrow" - so a filtered list is still
 * a link that can be shared, and opens already filtered.
 */
new #[Layout('layouts::site')] class extends Component
{
    #[Url]
    public string $section = '';

    #[Url]
    public string $q = '';

    public function mount(): void
    {
        kSetSiteTitle('mass', 'prayers');

        $this->normalise();
    }

    public function updated(): void
    {
        $this->normalise();
    }

    public function chooseSection(string $section = ''): void
    {
        $this->section = $section;

        $this->normalise();
    }

    public function clearFilters(): void
    {
        $this->reset('section', 'q');
    }

    /**
     * A section that is not one of the enum's reads as every section, and a
     * search longer than anybody types is cut rather than refused.
     */
    protected function normalise(): void
    {
        if (! PrayerCategoryEnum::tryFrom($this->section)) {
            $this->section = '';
        }

        $this->q = mb_substr($this->q, 0, 100);
    }

    #[Computed]
    public function category(): ?PrayerCategoryEnum
    {
        return PrayerCategoryEnum::tryFrom($this->section);
    }

    #[Computed]
    public function filtered(): bool
    {
        return $this->category !== null || mb_strlen(trim($this->q)) >= 2;
    }

    /**
     * @return Collection<string, Collection<int, Prayer>>
     */
    #[Computed]
    public function sections(): Collection
    {
        return app(ParishContentService::class)->prayerBook($this->category, $this->q);
    }

    /**
     * @return Collection<string, int>
     */
    #[Computed]
    public function counts(): Collection
    {
        return app(ParishContentService::class)->prayerCounts();
    }

    /**
     * Only on the unfiltered book: a search for "Memorare" is not the moment
     * to be shown the Sorrowful Mysteries.
     */
    #[Computed]
    public function rosary(): ?Prayer
    {
        return $this->filtered ? null : app(ParishContentService::class)->rosaryForDay();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Mass & Liturgy')" :title="__('Catholic prayers')" :crumbs="[__('Mass & Liturgy') => route('mass')]">
        {{ __('The prayers of the Church for every day: the Order of Mass, the Rosary, Benediction, the Stations of the Cross and more.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-5xl space-y-12 px-4 py-12 sm:px-6">
        @if ($this->rosary)
            <a href="{{ route('prayers.show', $this->rosary) }}" class="flex flex-col gap-4 rounded-2xl border border-brand-300 bg-brand-50 p-6 transition-colors hover:border-brand-500 sm:flex-row sm:items-center dark:border-brand-500/30 dark:bg-brand-500/10">
                @if ($this->rosary->image)
                    <img src="{{ $this->rosary->imageUrl() }}" alt="{{ $this->rosary->title }}" loading="lazy" class="h-24 w-full rounded-xl object-cover sm:w-32">
                @endif
                <div class="flex-1">
                    <p class="text-xs font-semibold tracking-wider text-brand-700 uppercase dark:text-brand-300">{{ __('Today\'s Rosary · :day', ['day' => kWeekdayName(kParishNow()->dayOfWeek)]) }}</p>
                    <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ $this->rosary->title }}</h2>
                    @if ($this->rosary->summary)
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $this->rosary->summary }}</p>
                    @endif
                </div>
                <span class="text-sm font-medium text-brand-700 dark:text-brand-300">{{ __('Pray now') }} &rarr;</span>
            </a>
        @endif

        @if ($this->counts->isNotEmpty())
            <div class="space-y-4">
                <div class="max-w-xl" role="search">
                    <flux:input wire:model.live.debounce.300ms="q" icon="magnifying-glass" clearable :placeholder="__('e.g. contrition, Memorare, Lamb of God')" :aria-label="__('Search the prayers')" />
                </div>

                <nav class="flex flex-wrap gap-2" aria-label="{{ __('Sections') }}">
                    <flux:button size="sm" :variant="$this->category ? 'ghost' : 'primary'" wire:click="chooseSection('')">
                        {{ __('All') }} <span class="tabular-nums opacity-70">{{ $this->counts->sum() }}</span>
                    </flux:button>
                    @foreach (PrayerCategoryEnum::cases() as $case)
                        @if ($this->counts->has($case->value))
                            <flux:button size="sm" :variant="$this->category === $case ? 'primary' : 'ghost'" wire:click="chooseSection('{{ $case->value }}')" wire:key="chip-{{ $case->value }}">
                                {{ $case->label() }} <span class="tabular-nums opacity-70">{{ $this->counts->get($case->value) }}</span>
                            </flux:button>
                        @endif
                    @endforeach
                </nav>

                @if ($this->filtered)
                    <p class="text-sm text-slate-600 dark:text-slate-400">
                        @php($found = $this->sections->sum(fn ($section) => $section->count()))
                        {{ trans_choice(':count prayer found|:count prayers found', $found, ['count' => $found]) }}
                        @if (mb_strlen(trim($q)) >= 2)
                            {{ __('for ":q"', ['q' => trim($q)]) }}
                        @endif
                        · <button type="button" wire:click="clearFilters" class="font-medium text-brand-700 dark:text-brand-300">{{ __('Clear filters') }}</button>
                    </p>
                @endif
            </div>
        @endif

        <div class="space-y-12" wire:loading.class="opacity-60" wire:target="q, chooseSection, clearFilters">
            @if ($this->sections->isEmpty())
                @if ($this->filtered)
                    <x-parish.empty icon="magnifying-glass" :title="__('No prayers match your search')">{{ __('Try another word, or choose a different section.') }}</x-parish.empty>
                @else
                    <x-parish.empty icon="book-open" :title="__('No prayers have been published yet')" />
                @endif
            @else
                @foreach ($this->sections as $categoryValue => $prayers)
                    @php($sectionCategory = PrayerCategoryEnum::from($categoryValue))
                    <section id="{{ $categoryValue }}" class="scroll-mt-28 space-y-4" wire:key="section-{{ $categoryValue }}">
                        <div>
                            <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ $sectionCategory->label() }}</h2>
                            <p class="text-sm text-slate-600 dark:text-slate-400">{{ $sectionCategory->description() }}</p>
                        </div>
                        <ul class="grid gap-3 sm:grid-cols-2">
                            @foreach ($prayers as $prayer)
                                <li wire:key="prayer-{{ $prayer->id }}">
                                    <a href="{{ route('prayers.show', $prayer) }}" class="flex h-full items-start gap-3 rounded-xl border border-slate-200 bg-white p-4 transition-colors hover:border-brand-400 dark:border-white/10 dark:bg-slate-900">
                                        @if ($prayer->image)
                                            <img src="{{ $prayer->imageUrl() }}" alt="{{ $prayer->title }}" loading="lazy" class="h-16 w-16 shrink-0 rounded-lg object-cover">
                                        @endif
                                        <span class="flex-1">
                                            <span class="block font-heading font-semibold text-ink dark:text-white">{{ $prayer->title }}</span>
                                            @if ($prayer->daysLabel())
                                                <span class="block text-xs font-medium text-brand-700 dark:text-brand-300">{{ $prayer->daysLabel() }}</span>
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
</div>
