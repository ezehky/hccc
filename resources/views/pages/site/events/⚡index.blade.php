<?php

use App\Services\ParishContentService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::site')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $when = 'upcoming';

    public function mount(): void
    {
        kSetSiteTitle('parish-life', 'events');
    }

    #[Computed]
    public function events()
    {
        $service = app(ParishContentService::class);

        return ($this->when === 'past' ? $service->pastEvents() : $service->upcomingEvents())->paginate(12);
    }

    public function updatedWhen(): void
    {
        $this->resetPage();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Events & activities')" :crumbs="[__('Parish Life') => route('parish-life')]">
        <x-slot:actions>
            <flux:button :href="route('calendar')" icon="calendar" wire:navigate>{{ __('Calendar view') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        <flux:radio.group wire:model.live="when" variant="segmented" class="mb-8 max-w-xs">
            <flux:radio value="upcoming" :label="__('Upcoming')" />
            <flux:radio value="past" :label="__('Past')" />
        </flux:radio.group>

        @if ($this->events->isEmpty())
            <x-parish.empty icon="calendar" :title="$when === 'past' ? __('No past events to show') : __('No upcoming events have been published')" />
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->events as $event)
                    <x-parish.card wire:key="event-{{ $event->id }}" :href="route('events.show', $event)" :image="$event->image ? $event->imageUrl() : null" :title="$event->title" :eyebrow="$event->starts_at->setTimezone(kParishTimezone())->format('D j M Y · g:i a')">
                        <x-slot:badge>
                            @unless ($event->event_status->isScheduled())
                                <x-parish.status :enum="$event->event_status" />
                            @endunless
                        </x-slot:badge>
                        {{ $event->summary }}
                        @if ($event->location)
                            <span class="mt-2 block text-xs text-slate-500">{{ $event->location }}</span>
                        @endif
                    </x-parish.card>
                @endforeach
            </div>
            <div class="mt-8">{{ $this->events->links() }}</div>
        @endif
    </div>
</div>
