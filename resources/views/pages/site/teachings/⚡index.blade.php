<?php

use App\Enums\TeachingCategoryEnum;
use App\Models\Teaching;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "Learn the faith": the catechism, the sacraments explained, Church
 * teaching and history, the saints and the liturgical year.
 *
 * Livewire, like the prayer book, so the list narrows as the visitor types;
 * both filters stay in the query string so a filtered list is a shareable link.
 */
new #[Layout('layouts::site')] class extends Component
{
    #[Url]
    public string $section = '';

    #[Url]
    public string $q = '';

    public function mount(): void
    {
        kSetSiteTitle('sacraments', 'learn-the-faith');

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
        if (! TeachingCategoryEnum::tryFrom($this->section)) {
            $this->section = '';
        }

        $this->q = mb_substr($this->q, 0, 100);
    }

    #[Computed]
    public function category(): ?TeachingCategoryEnum
    {
        return TeachingCategoryEnum::tryFrom($this->section);
    }

    #[Computed]
    public function filtered(): bool
    {
        return $this->category !== null || mb_strlen(trim($this->q)) >= 2;
    }

    /**
     * @return Collection<string, Collection<int, Teaching>>
     */
    #[Computed]
    public function sections(): Collection
    {
        return app(ParishContentService::class)->teachingBook($this->category, $this->q);
    }

    /**
     * @return Collection<string, int>
     */
    #[Computed]
    public function counts(): Collection
    {
        return app(ParishContentService::class)->teachingCounts();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Sacraments')" :title="__('Learn the faith')" :crumbs="[__('Sacraments') => route('sacraments')]">
        {{ __('A little catechism, the sacraments explained, the story of the Church and the seasons of the year - for anyone who wants to know the Catholic faith better.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-5xl space-y-12 px-4 py-12 sm:px-6">
        @if ($this->counts->isNotEmpty())
            <div class="space-y-4">
                <div class="max-w-xl" role="search">
                    <flux:input wire:model.live.debounce.300ms="q" icon="magnifying-glass" clearable :placeholder="__('e.g. Eucharist, Trinity, Lent')" :aria-label="__('Search the teachings')" />
                </div>

                <nav class="flex flex-wrap gap-2" aria-label="{{ __('Sections') }}">
                    <flux:button size="sm" :variant="$this->category ? 'ghost' : 'primary'" wire:click="chooseSection('')">
                        {{ __('All') }} <span class="tabular-nums opacity-70">{{ $this->counts->sum() }}</span>
                    </flux:button>
                    @foreach (TeachingCategoryEnum::cases() as $case)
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
                        {{ trans_choice(':count teaching found|:count teachings found', $found, ['count' => $found]) }}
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
                    <x-parish.empty icon="magnifying-glass" :title="__('No teachings match your search')">{{ __('Try another word, or choose a different section.') }}</x-parish.empty>
                @else
                    <x-parish.empty icon="academic-cap" :title="__('No teachings have been published yet')" />
                @endif
            @else
                @foreach ($this->sections as $categoryValue => $teachings)
                    @php($sectionCategory = TeachingCategoryEnum::from($categoryValue))
                    <section id="{{ $categoryValue }}" class="scroll-mt-28 space-y-4" wire:key="section-{{ $categoryValue }}">
                        <div>
                            <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ $sectionCategory->label() }}</h2>
                            <p class="text-sm text-slate-600 dark:text-slate-400">{{ $sectionCategory->description() }}</p>
                        </div>
                        <ul class="grid gap-3 sm:grid-cols-2">
                            @foreach ($teachings as $teaching)
                                <li wire:key="teaching-{{ $teaching->id }}">
                                    <a href="{{ route('teachings.show', $teaching) }}" class="flex h-full items-start gap-3 rounded-xl border border-slate-200 bg-white p-4 transition-colors hover:border-brand-400 dark:border-white/10 dark:bg-slate-900">
                                        @if ($teaching->image)
                                            <img src="{{ $teaching->imageUrl() }}" alt="{{ $teaching->title }}" loading="lazy" class="h-16 w-16 shrink-0 rounded-lg object-cover">
                                        @endif
                                        <span class="flex-1">
                                            <span class="block font-heading font-semibold text-ink dark:text-white">{{ $teaching->title }}</span>
                                            @if ($teaching->summary)
                                                <span class="mt-1 block text-sm text-slate-600 dark:text-slate-400">{{ $teaching->summary }}</span>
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
