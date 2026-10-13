<?php

use App\Models\MassOccurrence;
use App\Services\ParishContentService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The parish calendar, as a list - the accessible form a month grid falls back
 * to on a phone anyway. Masses and events are separate sources with their own
 * filter. Appointments are never a source: a private meeting with a priest has
 * no business on a public calendar, not even as "busy".
 */
new #[Layout('layouts::site')] class extends Component
{
    #[Url]
    public string $month = '';

    #[Url]
    public bool $masses = true;

    #[Url]
    public bool $events = true;

    public function mount(): void
    {
        kSetSiteTitle('parish-life', 'calendar');

        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = kParishNow()->format('Y-m');
        }
    }

    #[Computed]
    public function start(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->month.'-01', kParishTimezone())->startOfMonth();
    }

    /**
     * @return Collection<string, array{masses: Collection, events: Collection}>
     */
    #[Computed]
    public function days(): Collection
    {
        $from = $this->start->toDateString();
        $until = $this->start->endOfMonth()->toDateString();

        $masses = $this->masses
            ? MassOccurrence::query()->whereDate('mass_date', '>=', $from)->whereDate('mass_date', '<=', $until)->chronological()->get()->groupBy(fn ($mass) => $mass->mass_date->toDateString())
            : collect();

        $events = $this->events
            ? app(ParishContentService::class)->eventsBetween($from, $until)->groupBy(fn ($event) => $event->starts_at->setTimezone(kParishTimezone())->toDateString())
            : collect();

        return collect(array_unique([...$masses->keys(), ...$events->keys()]))
            ->sort()
            ->filter(fn ($date) => $date >= kParishNow()->toDateString() || $this->start->isBefore(kParishNow()->startOfMonth()))
            ->mapWithKeys(fn ($date) => [$date => ['masses' => $masses[$date] ?? collect(), 'events' => $events[$date] ?? collect()]]);
    }

    public function shiftMonth(int $months): void
    {
        $this->month = $this->start->addMonths($months)->format('Y-m');
        unset($this->start, $this->days);
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Parish calendar')" :crumbs="[__('Parish Life') => route('parish-life')]">
        {{ __('Masses and parish events, day by day.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-5xl px-4 py-12 sm:px-6">
        <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2">
                <flux:button size="sm" icon="chevron-left" wire:click="shiftMonth(-1)" aria-label="{{ __('Previous month') }}" />
                <h2 class="min-w-40 text-center font-heading text-xl font-bold text-ink dark:text-white" aria-live="polite">{{ $this->start->format('F Y') }}</h2>
                <flux:button size="sm" icon="chevron-right" wire:click="shiftMonth(1)" aria-label="{{ __('Next month') }}" />
            </div>
            <div class="flex gap-4">
                <flux:checkbox wire:model.live="masses" :label="__('Masses')" />
                <flux:checkbox wire:model.live="events" :label="__('Events')" />
            </div>
        </div>

        <div wire:loading.delay class="text-sm text-slate-500">{{ __('Loading…') }}</div>

        @if ($this->days->isEmpty())
            <x-parish.empty icon="calendar" :title="__('Nothing on the calendar for this month')" />
        @else
            <ol wire:loading.remove class="space-y-4">
                @foreach ($this->days as $date => $day)
                    <li class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-slate-900" wire:key="day-{{ $date }}">
                        <p class="font-heading text-lg font-bold text-ink dark:text-white">{{ CarbonImmutable::parse($date)->format('l j F') }}</p>
                        @if ($day['masses']->isNotEmpty())
                            <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">
                                <span class="font-medium">{{ __('Mass') }}:</span>
                                @foreach ($day['masses'] as $mass)
                                    <span @class(['tabular-nums', 'text-red-700 line-through dark:text-red-300' => $mass->status->isCancelled(), 'font-medium text-amber-700 dark:text-amber-300' => $mass->isMoved()])>{{ $mass->timeLabel() }}</span>@if (! $loop->last) · @endif
                                @endforeach
                            </p>
                        @endif
                        @foreach ($day['events'] as $event)
                            <a href="{{ route('events.show', $event) }}" wire:navigate class="mt-2 flex items-center justify-between gap-3 rounded-lg bg-lime-50 px-3 py-2 text-sm hover:bg-lime-100 dark:bg-lime-500/10">
                                <span class="font-medium text-ink dark:text-white">{{ $event->title }}</span>
                                <span class="shrink-0 text-slate-600 tabular-nums dark:text-slate-300">{{ $event->starts_at->setTimezone(kParishTimezone())->format('g:i a') }}</span>
                            </a>
                        @endforeach
                    </li>
                @endforeach
            </ol>
        @endif

        <p class="mt-8 text-sm text-slate-500">
            {{ __('Want to see a priest?') }} <a href="{{ route('appointments.book') }}" wire:navigate class="font-medium text-lime-700 underline dark:text-lime-300">{{ __('Book an appointment') }}</a> — {{ __('appointments are private and never shown here.') }}
        </p>
    </div>
</div>
