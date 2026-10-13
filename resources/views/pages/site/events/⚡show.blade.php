<?php

use App\Models\ParishEvent;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public ParishEvent $event;

    public function mount(ParishEvent $event): void
    {
        // An unpublished event is not reachable by guessing its slug.
        abort_unless($event->status->isActive(), 404);

        $this->event = $event->load('society', 'video');

        kSetSiteTitle('parish-life', $event->title);
    }

    #[Computed]
    public function photos(): Collection
    {
        return $this->event->gallery ? app(ParishContentService::class)->albumImages($this->event->gallery)->limit(12)->get() : collect();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="$event->starts_at->setTimezone(kParishTimezone())->format('l j F Y · g:i a')" :title="$event->title" :crumbs="[__('Events') => route('events')]">
        {{ $event->summary }}
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <article class="space-y-6 lg:col-span-2">
            @unless ($event->event_status->isScheduled())
                <flux:callout :variant="$event->event_status->isCancelled() ? 'danger' : 'warning'" icon="exclamation-triangle">
                    {{ __('This event is :status.', ['status' => $event->event_status->label(true)]) }}
                </flux:callout>
            @endunless

            @if ($event->image)
                <img src="{{ $event->imageUrl() }}" alt="" class="w-full rounded-2xl object-cover">
            @endif

            @if ($event->description)
                <div class="text-[15px] leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $event->description }}</div>
            @endif

            @if ($event->video)
                <div class="aspect-video overflow-hidden rounded-2xl">
                    <iframe src="{{ $event->video->embedUrl() }}" title="{{ $event->video->title }}" class="h-full w-full" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </div>
            @endif

            @if ($this->photos->isNotEmpty())
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach ($this->photos as $photo)
                        <img src="{{ $photo->url() }}" alt="{{ $photo->alt_text ?? '' }}" loading="lazy" class="aspect-square rounded-xl object-cover">
                    @endforeach
                </div>
            @endif
        </article>

        <aside class="space-y-3 rounded-2xl border border-slate-200 bg-white p-6 text-sm dark:border-white/10 dark:bg-slate-900">
            <p><span class="block text-slate-500">{{ __('When') }}</span><span class="font-medium">{{ $event->starts_at->setTimezone(kParishTimezone())->format('l j F Y, g:i a') }}@if ($event->ends_at) – {{ $event->ends_at->setTimezone(kParishTimezone())->format('g:i a') }}@endif</span></p>
            @if ($event->location)
                <p><span class="block text-slate-500">{{ __('Where') }}</span><span class="font-medium">{{ $event->location }}</span></p>
            @endif
            @if ($event->society)
                <p><span class="block text-slate-500">{{ __('Organised by') }}</span><a href="{{ route('societies.show', $event->society) }}" wire:navigate class="font-medium text-lime-700 dark:text-lime-300">{{ $event->society->name }}</a></p>
            @endif
        </aside>
    </div>
</div>
