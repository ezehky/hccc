<?php

use App\Services\BlogService;
use App\Services\MassScheduleService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('mass-liturgy');
    }

    #[Computed]
    public function today(): Collection
    {
        return app(MassScheduleService::class)->forDate(kParishNow()->toDateString());
    }

    #[Computed]
    public function week(): Collection
    {
        return app(MassScheduleService::class)->weeklyTemplate();
    }

    #[Computed]
    public function exceptions(): Collection
    {
        return app(MassScheduleService::class)->upcomingExceptions(21);
    }

    #[Computed]
    public function reflections(): Collection
    {
        return app(BlogService::class)->publishedQuery()
            ->whereHas('categories', fn ($query) => $query->where('slug', 'reflections'))
            ->limit(3)->get();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Mass & Liturgy')" :title="__('Mass & Liturgy')">
        {{ __('The Holy Mass is the heart of our parish. Find today\'s Masses, the weekly schedule and any changes, and offer a Mass for your intentions.') }}
        <x-slot:actions>
            <flux:button :href="route('mass.book')" variant="primary" icon="book-open" wire:navigate>{{ __('Book a Mass') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="space-y-14 py-12">
        <div class="mx-auto grid w-full max-w-7xl gap-6 px-4 sm:px-6 lg:grid-cols-3">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Today') }}</h2>
                <p class="text-sm text-slate-500">{{ kParishNow()->format('l, j F') }}</p>
                @forelse ($this->today as $mass)
                    <p @class(['mt-3 flex items-center justify-between rounded-lg px-3 py-2', 'bg-red-50 text-red-800 dark:bg-red-500/10 dark:text-red-200' => $mass->status->isCancelled(), 'bg-slate-50 dark:bg-white/5' => ! $mass->status->isCancelled()])>
                        <span class="font-semibold tabular-nums">{{ $mass->timeLabel() }}</span>
                        <span class="text-xs">{{ $mass->status->isCancelled() ? __('Cancelled') : ($mass->isMoved() ? __('Moved') : ($mass->title ?? '')) }}</span>
                    </p>
                @empty
                    <p class="mt-3 text-sm text-slate-500">{{ __('No Mass is scheduled today.') }}</p>
                @endforelse
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 lg:col-span-2 dark:border-white/10 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Weekly schedule') }}</h2>
                    <a href="{{ route('mass.times') }}" wire:navigate class="text-sm font-medium text-lime-700 dark:text-lime-300">{{ __('Mass times') }} &rarr;</a>
                </div>
                <dl class="mt-4 grid gap-x-8 sm:grid-cols-2">
                    @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                        <div class="flex justify-between gap-4 border-b border-slate-100 py-2 text-sm dark:border-white/5">
                            <dt class="font-medium text-slate-700 dark:text-slate-200">{{ kWeekdayName($weekday) }}</dt>
                            <dd class="text-right text-slate-600 tabular-nums dark:text-slate-300">{{ ($this->week[$weekday] ?? collect())->map(fn ($rule) => kParishTime($rule->start_time))->implode(' · ') ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </div>

        @if ($this->exceptions->isNotEmpty())
            <x-parish.section :title="__('Temporary schedule changes')">
                <ul class="divide-y divide-slate-200 rounded-2xl border border-lime-300 bg-lime-50 dark:divide-white/10 dark:border-lime-500/30 dark:bg-lime-500/10">
                    @foreach ($this->exceptions as $exception)
                        <li class="flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                            <span class="font-medium text-ink dark:text-white">{{ $exception->mass_date->format('l j F') }}</span>
                            <span class="text-slate-700 dark:text-slate-200">
                                @if ($exception->status->isCancelled())
                                    {{ kParishTime($exception->start_time) }} — {{ __('cancelled') }}
                                @elseif ($exception->is_special)
                                    {{ $exception->timeLabel() }} — {{ $exception->title ?: __('Additional Mass') }}
                                @else
                                    {{ kParishTime($exception->original_time) }} → {{ $exception->timeLabel() }}
                                @endif
                                @if ($exception->note)
                                    <span class="text-slate-500">· {{ $exception->note }}</span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </x-parish.section>
        @endif

        <x-parish.section :title="__('Homilies & reflections')" :link="route('mass.reflections')" :link-label="__('All reflections')">
            @if ($this->reflections->isEmpty())
                <x-parish.empty icon="microphone" :title="__('No reflections have been published yet')" />
            @else
                <div class="grid gap-5 md:grid-cols-3">
                    @foreach ($this->reflections as $post)
                        <x-parish.card :href="route('blog.show', $post)" :image="$post->image?->url()" :title="$post->title">{{ str($post->excerpt)->limit(120) }}</x-parish.card>
                    @endforeach
                </div>
            @endif
        </x-parish.section>

        <x-parish.section :title="__('Readings & the liturgical year')">
            <div class="grid gap-4 md:grid-cols-3">
                @foreach ([
                    ['route' => 'mass.readings', 'icon' => 'book-open', 'title' => __('Daily readings')],
                    ['route' => 'mass.saints', 'icon' => 'star', 'title' => __('Saint of the day')],
                    ['route' => 'mass.calendar', 'icon' => 'calendar', 'title' => __('Liturgical calendar')],
                ] as $link)
                    <a href="{{ route($link['route']) }}" wire:navigate class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-5 hover:border-lime-400 dark:border-white/10 dark:bg-slate-900">
                        <flux:icon :icon="$link['icon']" class="h-6 w-6 text-lime-700 dark:text-lime-300" />
                        <span class="font-heading font-bold text-ink dark:text-white">{{ $link['title'] }}</span>
                    </a>
                @endforeach
            </div>
        </x-parish.section>
    </div>
</div>
