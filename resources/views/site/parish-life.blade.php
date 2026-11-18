<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Parish life')">
        {{ __('What is happening at :parish: notices, activities, the harvest and ways to serve.', ['parish' => data_get($_configs, 'name')]) }}
        <x-slot:actions>
            <flux:button :href="route('events')" variant="primary" icon="calendar">{{ __('Explore activities') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="space-y-14 py-12">
        <x-parish.section :title="__('Announcements')" :link="route('notices')" :link-label="__('All announcements')">
            @if ($notices->isEmpty())
                <x-parish.empty icon="megaphone" :title="__('No announcements right now')" />
            @else
                <div class="grid gap-5 md:grid-cols-2">
                    @foreach ($notices as $notice)
                        <x-parish.card :href="route('notices.show', $notice->slug)" :title="$notice->title" :eyebrow="$notice->society?->name ?? __('Parish')">{{ $notice->excerpt ?: str($notice->body)->stripTags()->limit(140) }}</x-parish.card>
                    @endforeach
                </div>
            @endif
        </x-parish.section>

        <x-parish.section :title="__('Upcoming events')" :link="route('calendar')" :link-label="__('Calendar')">
            @if ($events->isEmpty())
                <x-parish.empty icon="calendar" :title="__('No upcoming events have been published')" />
            @else
                <div class="grid gap-5 md:grid-cols-3">
                    @foreach ($events as $event)
                        <x-parish.card :href="route('events.show', $event)" :title="$event->title" :eyebrow="$event->whenLabel(short: true)">{{ $event->summary }}</x-parish.card>
                    @endforeach
                </div>
            @endif
        </x-parish.section>

        @if ($harvest)
            <x-parish.section :title="__('Harvest & Bazaar :year', ['year' => $harvest->year])" :link="route('harvest')" :link-label="__('Programme')">
                <p class="text-slate-700 dark:text-slate-300">{{ $harvest->theme }}</p>
            </x-parish.section>
        @endif

        <x-parish.section :title="__('Activities & vacancies')">
            <div class="grid gap-5 md:grid-cols-2">
                <a href="{{ route('activities') }}" class="rounded-2xl border border-slate-200 bg-white p-6 hover:border-brand-400 dark:border-white/10 dark:bg-slate-900">
                    <p class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Activities') }}</p>
                    <p class="text-sm text-slate-500">{{ __('Photos and videos from Mass and parish life.') }}</p>
                </a>
                <a href="{{ route('vacancies') }}" class="rounded-2xl border border-slate-200 bg-white p-6 hover:border-brand-400 dark:border-white/10 dark:bg-slate-900">
                    <p class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Vacancies') }}</p>
                    <p class="text-sm text-slate-500">{{ trans_choice('{0} No open vacancies|{1} :count open vacancy|[2,*] :count open vacancies', $vacancies->count()) }}</p>
                </a>
            </div>
        </x-parish.section>
    </div>
</div>
</x-layouts.site>
