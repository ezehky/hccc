<?php

use App\Models\HistoryMilestone;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    /** A decade filter, "1990" for the 1990s. */
    #[Url]
    public ?string $decade = null;

    public function mount(): void
    {
        kSetSiteTitle('about', 'history');
    }

    #[Computed]
    public function milestones(): Collection
    {
        return HistoryMilestone::query()
            ->active()
            ->when($this->decade, fn ($query) => $query->whereBetween('year', [(int) $this->decade, (int) $this->decade + 9]))
            ->chronological()
            ->get();
    }

    /**
     * @return array<int, int>
     */
    #[Computed]
    public function decades(): array
    {
        return HistoryMilestone::query()->active()->pluck('year')
            ->map(fn ($year) => intdiv((int) $year, 10) * 10)
            ->unique()->sort()->values()->all();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('About')" :title="__('Parish history')" :crumbs="[__('About') => route('about')]">
        {{ __('Milestones in the life of the parish, dated as precisely as the record allows.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-4xl px-4 py-12 sm:px-6">
        @if ($this->decades)
            <div class="mb-8 flex flex-wrap gap-2" role="group" aria-label="{{ __('Filter by decade') }}">
                <flux:button size="sm" :variant="$decade ? 'ghost' : 'primary'" wire:click="$set('decade', null)">{{ __('All years') }}</flux:button>
                @foreach ($this->decades as $item)
                    <flux:button size="sm" :variant="(string) $item === $decade ? 'primary' : 'ghost'" wire:click="$set('decade', '{{ $item }}')">{{ $item }}s</flux:button>
                @endforeach
            </div>
        @endif

        @if ($this->milestones->isEmpty())
            <x-parish.empty icon="clock" :title="__('No milestones have been published yet')">{{ __('The parish history is published only once each fact has been verified.') }}</x-parish.empty>
        @else
            <ol class="relative space-y-8 border-s-2 border-lime-200 ps-6 dark:border-lime-500/30">
                @foreach ($this->milestones as $milestone)
                    <li class="relative" wire:key="milestone-{{ $milestone->id }}">
                        <span class="absolute -start-[31px] top-1.5 h-3 w-3 rounded-full bg-lime-600 ring-4 ring-parchment dark:ring-slate-950"></span>
                        <p class="text-sm font-semibold text-lime-700 dark:text-lime-300">{{ $milestone->dateLabel() }}</p>
                        <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ $milestone->title }}</h2>
                        @if ($milestone->image)
                            <img src="{{ $milestone->imageUrl() }}" alt="{{ $milestone->title }}" loading="lazy" class="mt-3 max-h-80 rounded-xl object-cover">
                        @endif
                        @if ($milestone->body)
                            <div class="mt-2 text-[15px] leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $milestone->body }}</div>
                        @endif
                        @if ($milestone->image_folder_id)
                            <a href="{{ route('gallery.show', $milestone->image_folder_id) }}" class="mt-2 inline-block text-sm font-medium text-lime-700 dark:text-lime-300">{{ __('View photographs') }} &rarr;</a>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</div>
