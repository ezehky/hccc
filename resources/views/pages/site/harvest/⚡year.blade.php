<?php

use App\Models\HarvestActivity;
use App\Models\HarvestYear;
use App\Services\HarvestService;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * A harvest year. /harvest is the year an administrator marked current;
 * /harvest/{year} is any published year, current or archived. Nothing here is
 * keyed to the calendar year - a harvest that runs into January is still the
 * same harvest.
 */
new #[Layout('layouts::site')] class extends Component
{
    public ?HarvestYear $harvest = null;

    public function mount(?int $harvestYear = null): void
    {
        $this->harvest = $harvestYear
            ? HarvestYear::query()->active()->where('year', $harvestYear)->firstOrFail()
            : app(HarvestService::class)->current();

        kSetSiteTitle('parish-life', $this->harvest ? 'harvest-'.$this->harvest->year : 'harvest');
    }

    #[Computed]
    public function programme(): Collection
    {
        return $this->harvest?->activities()->inProgrammeOrder()->get() ?? collect();
    }

    #[Computed]
    public function committee(): Collection
    {
        return $this->harvest?->committee()->active()->inFlowOrder()->get() ?? collect();
    }

    #[Computed]
    public function next(): ?HarvestActivity
    {
        return $this->harvest ? app(HarvestService::class)->nextActivity($this->harvest) : null;
    }

    #[Computed]
    public function progress(): ?float
    {
        return $this->harvest?->show_progress ? app(HarvestService::class)->verifiedTotal($this->harvest) : null;
    }

    #[Computed]
    public function photos(): Collection
    {
        return $this->harvest?->gallery ? app(ParishContentService::class)->albumImages($this->harvest->gallery)->limit(8)->get() : collect();
    }
};
?>

<div>
    @if (! $harvest)
        <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Harvest & Bazaar')" />
        <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
            <x-parish.empty icon="sparkles" :title="__('This year\'s harvest has not been announced yet')">
                <a href="{{ route('harvest.archive') }}" wire:navigate class="font-medium text-lime-700 underline dark:text-lime-300">{{ __('See previous harvests') }}</a>
            </x-parish.empty>
        </div>
    @else
        <x-parish.page-intro :eyebrow="__('Harvest & Bazaar')" :title="__('Harvest :year', ['year' => $harvest->year])" :crumbs="[__('Parish Life') => route('parish-life')]">
            @if ($harvest->theme)<span class="font-heading text-lg italic">“{{ $harvest->theme }}”</span>@endif
            <span class="mt-2 block"><x-parish.status :enum="$harvest->harvest_stage" /></span>
            <x-slot:actions>
                @if ($harvest->acceptsPayments())
                    <flux:button :href="route('harvest.levy', $harvest->year)" variant="primary" icon="heart" wire:navigate>{{ __('Pay levy / contribute') }}</flux:button>
                @endif
                <flux:button :href="route('harvest.archive')" wire:navigate>{{ __('Previous years') }}</flux:button>
            </x-slot:actions>
        </x-parish.page-intro>

        <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
            <div class="space-y-10 lg:col-span-2">
                @if ($harvest->intro)
                    <div class="text-[15px] leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $harvest->intro }}</div>
                @endif

                @if ($this->next)
                    <div class="rounded-2xl bg-lime-50 p-6 dark:bg-lime-500/10">
                        <p class="text-xs font-semibold tracking-wider text-lime-800 uppercase dark:text-lime-300">{{ __('Next') }}</p>
                        <a href="{{ route('harvest.activity', [$harvest->year, $this->next->slug]) }}" wire:navigate class="mt-1 block font-heading text-xl font-bold text-ink hover:underline dark:text-white">{{ $this->next->title }}</a>
                        <p class="text-sm text-slate-600 dark:text-slate-300">{{ $this->next->activity_date?->format('l j F Y') }}@if ($this->next->start_time), {{ kParishTime($this->next->start_time) }}@endif</p>
                    </div>
                @endif

                <section>
                    <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ __('Programme') }}</h2>
                    @if ($this->programme->isEmpty())
                        <p class="mt-2 text-sm text-slate-500">{{ __('The programme will be published by the harvest committee.') }}</p>
                    @else
                        <ol class="mt-4 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-slate-900">
                            @foreach ($this->programme as $activity)
                                <li class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between" wire:key="activity-{{ $activity->id }}">
                                    <div>
                                        <p class="text-xs font-medium text-lime-700 dark:text-lime-300">{{ $activity->harvest_stage->label() }}</p>
                                        <a href="{{ route('harvest.activity', [$harvest->year, $activity->slug]) }}" wire:navigate class="font-medium text-ink hover:underline dark:text-white">{{ $activity->title }}</a>
                                        @if ($activity->society || $activity->zone)
                                            <p class="text-xs text-slate-500">{{ collect([$activity->society?->name, $activity->zone?->name])->filter()->implode(' · ') }}</p>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                                        <span>{{ $activity->activity_date?->format('D j M') ?? __('Date to be announced') }}</span>
                                        @unless ($activity->activity_status->isScheduled())
                                            <x-parish.status :enum="$activity->activity_status" />
                                        @endunless
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>

                @if ($this->photos->isNotEmpty())
                    <section>
                        <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ __('Gallery') }}</h2>
                        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                            @foreach ($this->photos as $photo)
                                <img src="{{ $photo->url() }}" alt="{{ $photo->alt_text ?? '' }}" loading="lazy" class="aspect-square rounded-xl object-cover">
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>

            <aside class="space-y-5">
                @if ($this->committee->isNotEmpty())
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-white/10 dark:bg-slate-900">
                        <p class="font-heading font-bold text-ink dark:text-white">{{ __('Harvest committee') }}</p>
                        <ul class="mt-2 space-y-1">
                            @foreach ($this->committee as $member)
                                <li class="flex justify-between gap-3"><span>{{ $member->full_name }}</span><span class="text-right text-slate-500">{{ $member->committee_role }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($harvest->levy_guidance)
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-white/10 dark:bg-slate-900">
                        <p class="font-heading font-bold text-ink dark:text-white">{{ __('Levies & contributions') }}</p>
                        <p class="mt-1 whitespace-pre-line text-slate-600 dark:text-slate-300">{{ $harvest->levy_guidance }}</p>
                    </div>
                @endif

                @if ($this->progress !== null)
                    <div class="rounded-2xl bg-ink p-5 text-sm text-slate-200">
                        <p class="text-xs font-semibold tracking-wider text-lime-300 uppercase">{{ __('Verified so far') }}</p>
                        <p class="mt-1 font-heading text-2xl font-bold text-white">{!! kMoneyFormat($this->progress, convert: false) !!}</p>
                        <p class="mt-1 text-xs text-slate-400">{{ __('Counts verified payments only.') }}</p>
                    </div>
                @endif
            </aside>
        </div>
    @endif
</div>
