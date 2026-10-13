<?php

use App\Services\ParishContentService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Site search, over published public content only. See
 * ParishContentService::search() for exactly which tables are asked.
 */
new #[Layout('layouts::site')] class extends Component
{
    #[Url]
    public string $q = '';

    public function mount(): void
    {
        kSetSiteTitle('search');
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function results(): array
    {
        return app(ParishContentService::class)->search($this->q);
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Help')" :title="__('Search')" />

    <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
        <flux:input wire:model.live.debounce.400ms="q" icon="magnifying-glass" :placeholder="__('Search announcements, events, news, societies and projects')" :aria-label="__('Search')" autofocus />

        <div wire:loading.delay class="mt-4 text-sm text-slate-500">{{ __('Searching…') }}</div>

        <div wire:loading.remove class="mt-8 space-y-8" aria-live="polite">
            @if (mb_strlen(trim($q)) < 2)
                <p class="text-sm text-slate-500">{{ __('Type at least two letters.') }}</p>
            @elseif (! $this->results)
                <x-parish.empty icon="magnifying-glass" :title="__('Nothing found for “:term”', ['term' => $q])" />
            @else
                @foreach ($this->results as $heading => $items)
                    <section>
                        <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ $heading }}</h2>
                        <ul class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-slate-900">
                            @foreach ($items as $item)
                                <li><a href="{{ $item['url'] }}" wire:navigate class="block px-4 py-3 hover:bg-slate-50 dark:hover:bg-white/5"><span class="font-medium text-ink dark:text-white">{{ $item['title'] }}</span>@if ($item['excerpt'])<span class="block text-sm text-slate-500">{{ str($item['excerpt'])->limit(120) }}</span>@endif</a></li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            @endif
        </div>
    </div>
</div>
