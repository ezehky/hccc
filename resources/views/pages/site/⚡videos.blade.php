<?php

use App\Services\ParishContentService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Videos from the kit's video library - references, never uploads, rebuilt from
 * provider and id on every render. No live indicator is shown unless the parish
 * has configured a livestream link, and even then it is a link, not a claim
 * that something is broadcasting right now.
 */
new #[Layout('layouts::site')] class extends Component
{
    use WithPagination;

    public function mount(): void
    {
        kSetSiteTitle('news', 'videos');
    }

    #[Computed]
    public function videos()
    {
        return app(ParishContentService::class)->videos()->paginate(12);
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('News & Media')" :title="__('Videos')">
        @if (filled(data_get($_configs, 'parish.livestream_url')))
            <x-slot:actions>
                <flux:button :href="data_get($_configs, 'parish.livestream_url')" target="_blank" rel="noopener" variant="primary" icon="play">{{ __('Parish livestream channel') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        @if ($this->videos->isEmpty())
            <x-parish.empty icon="film" :title="__('No videos have been published yet')" />
        @else
            <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->videos as $video)
                    <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-white/10 dark:bg-slate-900" wire:key="video-{{ $video->id }}">
                        {{-- Click to load: no third-party player is fetched until asked for. --}}
                        <div x-data="{ play: false }" class="aspect-video bg-slate-900">
                            <template x-if="play">
                                <iframe src="{{ $video->embedUrl() }}" title="{{ $video->title }}" class="h-full w-full" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                            </template>
                            <button x-show="! play" type="button" @click="play = true" class="relative block h-full w-full" aria-label="{{ __('Play :title', ['title' => $video->title]) }}">
                                @if ($video->thumbnailUrl())
                                    <img src="{{ $video->thumbnailUrl() }}" alt="{{ $video->title }}" loading="lazy" class="h-full w-full object-cover opacity-80">
                                @endif
                                <span class="absolute inset-0 grid place-items-center"><flux:icon.play-circle class="h-14 w-14 text-white" /></span>
                            </button>
                        </div>
                        <div class="p-4">
                            <h2 class="font-heading font-bold text-ink dark:text-white">{{ $video->title }}</h2>
                            @if ($video->description)<p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ str($video->description)->limit(120) }}</p>@endif
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="mt-8">{{ $this->videos->links() }}</div>
        @endif
    </div>
</div>
