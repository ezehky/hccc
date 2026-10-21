<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Events & activities')" :crumbs="[__('Parish Life') => route('parish-life')]">
        <x-slot:actions>
            <flux:button :href="route('calendar')" icon="calendar">{{ __('Calendar view') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        <nav class="mb-8 flex gap-2" aria-label="{{ __('Show') }}">
            <flux:button size="sm" :variant="$when === 'upcoming' ? 'primary' : 'ghost'" :href="route('events')">{{ __('Upcoming') }}</flux:button>
            <flux:button size="sm" :variant="$when === 'past' ? 'primary' : 'ghost'" :href="route('events', ['when' => 'past'])">{{ __('Past') }}</flux:button>
        </nav>

        @if ($events->isEmpty())
            <x-parish.empty icon="calendar" :title="$when === 'past' ? __('No past events to show') : __('No upcoming events have been published')" />
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($events as $event)
                    <x-parish.card :href="route('events.show', $event)" :image="$event->image ? $event->imageUrl() : null" :title="$event->title" :eyebrow="$event->whenLabel(short: true)">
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
            <div class="mt-8">{{ $events->links() }}</div>
        @endif
    </div>
</div>
</x-layouts.site>
