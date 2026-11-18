<?php

use App\Enums\ClergyGroupEnum;
use App\Enums\ClergyRankEnum;
use App\Models\Clergy;
use App\Services\ParishContentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One clergy page, filtered by rank (?rank=archbishop). Those serving now are
 * few and shown whole; those who served before can run to hundreds (every
 * pope since Peter), so that list is searched, ordered, and read a page at a
 * time - more arrive as the visitor scrolls, or from the button for anyone
 * whose browser does not report the scroll.
 */
new #[Layout('layouts::site')] class extends Component
{
    private const STEP = 12;

    #[Url]
    public string $rank = '';

    #[Url]
    public string $q = '';

    #[Url]
    public string $order = '';

    public int $limit = self::STEP;

    public function mount(): void
    {
        $this->normalise();

        kSetSiteTitle('parish', 'clergy', $this->rankCase->isPriest() ? null : $this->rankCase->pluralLabel());
    }

    public function updated(): void
    {
        $this->normalise();
        $this->limit = self::STEP;
    }

    public function loadMore(): void
    {
        if ($this->hasMore) {
            $this->limit += self::STEP;
        }
    }

    public function clearFilters(): void
    {
        $this->reset('q', 'order', 'limit');
    }

    protected function normalise(): void
    {
        if (! ClergyRankEnum::tryFrom($this->rank) || $this->rank === ClergyRankEnum::PRIEST->value) {
            $this->rank = '';
        }

        if ($this->order !== 'oldest') {
            $this->order = '';
        }

        $this->q = mb_substr($this->q, 0, 100);
    }

    #[Computed]
    public function rankCase(): ClergyRankEnum
    {
        return ClergyRankEnum::tryFrom($this->rank) ?? ClergyRankEnum::PRIEST;
    }

    #[Computed]
    public function ranks(): array
    {
        return ClergyRankEnum::cases();
    }

    #[Computed]
    public function current(): Collection
    {
        return app(ParishContentService::class)->clergy($this->rankCase, ClergyGroupEnum::CURRENT);
    }

    protected function pastQuery(): Builder
    {
        $term = trim($this->q);

        return Clergy::query()
            ->active()
            ->where('clergy_rank', $this->rankCase)
            ->where('clergy_group', ClergyGroupEnum::PAST)
            ->when(mb_strlen($term) >= 2, fn ($query) => $query->where(fn ($query) => $query
                ->where('full_name', 'like', "%{$term}%")
                ->orWhere('position', 'like', "%{$term}%")
                ->orWhere('tenure_start', 'like', "%{$term}%")
                ->orWhere('tenure_end', 'like', "%{$term}%")
                ->orWhereHas('user', fn ($query) => $query->where('name', 'like', "%{$term}%"))));
    }

    #[Computed]
    public function pastTotal(): int
    {
        return $this->pastQuery()->count();
    }

    /** Whether the rank has anybody in its past at all, filters aside. */
    #[Computed]
    public function hasPast(): bool
    {
        return Clergy::query()->active()
            ->where('clergy_rank', $this->rankCase)
            ->where('clergy_group', ClergyGroupEnum::PAST)
            ->exists();
    }

    #[Computed]
    public function past(): Collection
    {
        $query = $this->pastQuery()->with('user:id,name,vocation,avatar');

        $query = $this->order === 'oldest'
            ? $query->orderByDesc('flow_order')->orderByDesc('id')
            : $query->inFlowOrder();

        return $query->limit($this->limit)->get();
    }

    #[Computed]
    public function hasMore(): bool
    {
        return $this->pastTotal > $this->limit;
    }

    public function rankLink(ClergyRankEnum $option): string
    {
        return route('about.clergy', $option->isPriest() ? [] : ['rank' => $option->value]);
    }

    public function neighbour(int $offset): ?ClergyRankEnum
    {
        $position = array_search($this->rankCase, $this->ranks, true);

        return $this->ranks[$position + $offset] ?? null;
    }
};
?>

@php($rankCase = $this->rankCase)
@php($previous = $this->neighbour(-1))
@php($next = $this->neighbour(1))
<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Clergy')" :crumbs="[__('Parish') => route('about')]">
        {{ match ($rankCase) {
            \App\Enums\ClergyRankEnum::POPE => __('The Holy Father, chief shepherd of the Catholic Church.'),
            \App\Enums\ClergyRankEnum::ARCHBISHOP => __('The archbishops of the archdiocese the parish belongs to.'),
            \App\Enums\ClergyRankEnum::BISHOP => __('The bishops who serve the local Church.'),
            \App\Enums\ClergyRankEnum::OTHER => __('Deacons, religious and others who serve the parish.'),
            default => __('The priests serving :parish today, and those who served before.', ['parish' => data_get($_configs ?? [], 'name')]),
        } }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 pb-12 sm:px-6">
        {{-- Ranks are plain links, so each rank has an address of its own. --}}
        <nav aria-label="{{ __('Clergy by rank') }}" class="mb-8 flex flex-wrap gap-2">
            @foreach ($this->ranks as $option)
                <a
                    href="{{ $this->rankLink($option) }}"
                    @if ($option === $rankCase) aria-current="page" @endif
                    @class([
                        'rounded-full border px-4 py-1.5 text-sm font-medium transition-colors',
                        'border-navy-900 bg-navy-900 text-white' => $option === $rankCase,
                        'border-slate-200 bg-white text-navy-900 hover:border-brand-400 dark:border-white/10 dark:bg-slate-900 dark:text-white' => $option !== $rankCase,
                    ])
                >{{ __($option->pluralLabel()) }}</a>
            @endforeach
        </nav>

        @if ($this->current->isEmpty() && ! $this->hasPast)
            <x-parish.empty icon="user" :title="__('Nothing has been published here yet')" />
        @else
            <div class="space-y-12">
                @if ($this->current->isNotEmpty())
                    <section>
                        <h2 class="mb-4 font-heading text-2xl font-semibold text-navy-900 dark:text-white">{{ __($rankCase->pluralLabel()) }}</h2>
                        <div class="grid gap-6 md:grid-cols-2">
                            @foreach ($this->current as $person)
                                @include('site.about.partials.clergy-card', ['person' => $person])
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($this->hasPast)
                    <section>
                        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                            <h2 class="font-heading text-2xl font-semibold text-navy-900 dark:text-white">
                                {{ __($rankCase->pastLabel()) }}
                                <span class="text-base font-normal text-slate-500 dark:text-slate-400">({{ number_format($this->pastTotal) }})</span>
                            </h2>
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <flux:input wire:model.live.debounce.300ms="q" icon="magnifying-glass" :placeholder="__('Search by name or year')" :aria-label="__('Search')" clearable class="sm:w-64" />
                                <flux:select wire:model.live="order" :aria-label="__('Order')" class="sm:w-44">
                                    <flux:select.option value="">{{ __('Most recent first') }}</flux:select.option>
                                    <flux:select.option value="oldest">{{ __('Earliest first') }}</flux:select.option>
                                </flux:select>
                            </div>
                        </div>

                        @if ($this->past->isEmpty())
                            <div class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-600 dark:border-white/15 dark:text-slate-300">
                                {{ __('No one matches that search.') }}
                                <button type="button" wire:click="clearFilters" class="ml-1 font-medium text-brand-700 hover:underline dark:text-brand-300">{{ __('Clear search') }}</button>
                            </div>
                        @else
                            <div class="grid gap-6 md:grid-cols-2" wire:loading.class="opacity-60" wire:target="q,order">
                                @foreach ($this->past as $person)
                                    @include('site.about.partials.clergy-card', ['person' => $person])
                                @endforeach
                            </div>

                            @if ($this->hasMore)
                                {{-- Scrolling near the end asks for more; the button does the same. --}}
                                <div wire:key="more-{{ $limit }}" x-intersect.margin.400px="$wire.loadMore()" class="mt-8 flex justify-center">
                                    <flux:button wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore">
                                        <span wire:loading.remove wire:target="loadMore">{{ __('Load more') }}</span>
                                        <span wire:loading wire:target="loadMore">{{ __('Loading…') }}</span>
                                    </flux:button>
                                </div>
                            @else
                                <p class="mt-8 text-center text-sm text-slate-500 dark:text-slate-400">{{ __('Showing all :count.', ['count' => number_format($this->pastTotal)]) }}</p>
                            @endif
                        @endif
                    </section>
                @endif
            </div>
        @endif

        {{-- Walk the ranks in order: Pope, archbishops, bishops, priests, other. --}}
        <nav aria-label="{{ __('Other ranks') }}" class="mt-10 flex items-center justify-between gap-4 border-t border-slate-200 pt-6 dark:border-white/10">
            @if ($previous)
                <a href="{{ $this->rankLink($previous) }}" class="inline-flex items-center gap-2 text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">
                    <flux:icon.arrow-left variant="micro" /> {{ __($previous->pluralLabel()) }}
                </a>
            @else
                <span></span>
            @endif
            @if ($next)
                <a href="{{ $this->rankLink($next) }}" class="inline-flex items-center gap-2 text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">
                    {{ __($next->pluralLabel()) }} <flux:icon.arrow-right variant="micro" />
                </a>
            @endif
        </nav>
    </div>
</div>
