<?php

use App\Models\HarvestYear;
use App\Services\HarvestService;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('parish-life');
    }

    #[Computed]
    public function notices(): Collection
    {
        return app(ParishContentService::class)->notices()->limit(4)->get();
    }

    #[Computed]
    public function events(): Collection
    {
        return app(ParishContentService::class)->upcomingEvents()->limit(6)->get();
    }

    #[Computed]
    public function harvest(): ?HarvestYear
    {
        return app(HarvestService::class)->current();
    }

    #[Computed]
    public function vacancies(): Collection
    {
        return app(ParishContentService::class)->openVacancies();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Parish life')">
        {{ __('What is happening at Holy Cross: notices, activities, the harvest and ways to serve.') }}
        <x-slot:actions>
            <flux:button :href="route('events')" variant="primary" icon="calendar" wire:navigate>{{ __('Explore activities') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="space-y-14 py-12">
        <x-parish.section :title="__('Announcements')" :link="route('notices')" :link-label="__('All announcements')">
            @if ($this->notices->isEmpty())
                <x-parish.empty icon="megaphone" :title="__('No announcements right now')" />
            @else
                <div class="grid gap-5 md:grid-cols-2">
                    @foreach ($this->notices as $notice)
                        <x-parish.card :href="route('notices.show', $notice->slug)" :title="$notice->title" :eyebrow="$notice->society?->name ?? __('Parish')">{{ $notice->excerpt ?: str($notice->body)->stripTags()->limit(140) }}</x-parish.card>
                    @endforeach
                </div>
            @endif
        </x-parish.section>

        <x-parish.section :title="__('Upcoming events')" :link="route('calendar')" :link-label="__('Calendar')">
            @if ($this->events->isEmpty())
                <x-parish.empty icon="calendar" :title="__('No upcoming events have been published')" />
            @else
                <div class="grid gap-5 md:grid-cols-3">
                    @foreach ($this->events as $event)
                        <x-parish.card :href="route('events.show', $event)" :title="$event->title" :eyebrow="$event->starts_at->setTimezone(kParishTimezone())->format('D j M · g:i a')">{{ $event->summary }}</x-parish.card>
                    @endforeach
                </div>
            @endif
        </x-parish.section>

        @if ($this->harvest)
            <x-parish.section :title="__('Harvest & Bazaar :year', ['year' => $this->harvest->year])" :link="route('harvest')" :link-label="__('Programme')">
                <p class="text-slate-700 dark:text-slate-300">{{ $this->harvest->theme }}</p>
            </x-parish.section>
        @endif

        <x-parish.section :title="__('Gallery & vacancies')">
            <div class="grid gap-5 md:grid-cols-2">
                <a href="{{ route('gallery') }}" wire:navigate class="rounded-2xl border border-slate-200 bg-white p-6 hover:border-lime-400 dark:border-white/10 dark:bg-slate-900">
                    <p class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Photo gallery') }}</p>
                    <p class="text-sm text-slate-500">{{ __('Albums from parish life.') }}</p>
                </a>
                <a href="{{ route('vacancies') }}" wire:navigate class="rounded-2xl border border-slate-200 bg-white p-6 hover:border-lime-400 dark:border-white/10 dark:bg-slate-900">
                    <p class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Vacancies') }}</p>
                    <p class="text-sm text-slate-500">{{ trans_choice('{0} No open vacancies|{1} :count open vacancy|[2,*] :count open vacancies', $this->vacancies->count()) }}</p>
                </a>
            </div>
        </x-parish.section>
    </div>
</div>
