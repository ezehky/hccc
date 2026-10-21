<?php

use App\Models\HarvestActivity;
use App\Models\HarvestYear;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public HarvestYear $harvest;

    public HarvestActivity $activity;

    public function mount(int $harvestYear, string $slug): void
    {
        $this->harvest = HarvestYear::query()->active()->where('year', $harvestYear)->firstOrFail();
        $this->activity = $this->harvest->activities()->where('slug', $slug)->with('society', 'zone', 'video')->firstOrFail();

        kSetSiteTitle('parish-life', $this->activity->title);
    }

    #[Computed]
    public function photos(): Collection
    {
        return $this->activity->gallery ? app(ParishContentService::class)->albumImages($this->activity->gallery)->limit(24)->get() : collect();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="$activity->harvest_stage->label()" :title="$activity->title" :crumbs="[__('Harvest :year', ['year' => $harvest->year]) => route('harvest.year', $harvest->year)]">
        {{ $activity->activity_date?->format('l j F Y') ?? __('Date to be announced') }}@if ($activity->start_time), {{ kParishTime($activity->start_time) }}@endif
        @if ($harvest->acceptsPayments())
            <x-slot:actions>
                <flux:button :href="route('harvest.levy', $harvest->year)" variant="primary" icon="heart">{{ __('Contribute') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-4xl space-y-8 px-4 py-12 sm:px-6">
        @unless ($activity->activity_status->isScheduled())
            <flux:callout icon="information-circle">{{ __('This activity is :status.', ['status' => $activity->activity_status->label(true)]) }}</flux:callout>
        @endunless

        <dl class="grid gap-4 text-sm sm:grid-cols-3">
            @if ($activity->location)
                <div><dt class="text-slate-500">{{ __('Where') }}</dt><dd class="font-medium">{{ $activity->location }}</dd></div>
            @endif
            @if ($activity->society)
                <div><dt class="text-slate-500">{{ __('Society') }}</dt><dd class="font-medium">{{ $activity->society->name }}</dd></div>
            @endif
            @if ($activity->zone)
                <div><dt class="text-slate-500">{{ __('Zone') }}</dt><dd class="font-medium">{{ $activity->zone->name }}</dd></div>
            @endif
        </dl>

        @if ($activity->description)
            {{-- Sanitised on save by the activity editor. --}}
            <div class="rich-prose text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">{!! $activity->description !!}</div>
        @endif

        @if ($activity->video)
            <div class="aspect-video overflow-hidden rounded-2xl">
                <iframe src="{{ $activity->video->embedUrl() }}" title="{{ $activity->video->title }}" class="h-full w-full" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
            </div>
        @endif

        @if ($this->photos->isNotEmpty())
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($this->photos as $photo)
                    <img src="{{ $photo->url() }}" alt="{{ $photo->alt_text ?? '' }}" loading="lazy" class="aspect-square rounded-xl object-cover">
                @endforeach
            </div>
        @endif

        <a href="{{ route('harvest.year', $harvest->year) }}" class="inline-block text-sm font-medium text-lime-700 dark:text-lime-300">&larr; {{ __('Back to the programme') }}</a>
    </div>
</div>
