<?php

use App\Enums\OfficeHourGroupEnum;
use App\Services\AppointmentService;
use App\Services\MassScheduleService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Mass times. The permanent weekly schedule and the dated exceptions are shown
 * apart on purpose: "every Monday at 06:00" and "this Monday at 07:00" are
 * different kinds of fact, and mixing them is how people turn up at the wrong
 * time.
 */
new #[Layout('layouts::site')] class extends Component
{
    #[Url]
    public string $date = '';

    public function mount(): void
    {
        kSetSiteTitle('mass-liturgy', 'mass-times');

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date)) {
            $this->date = kParishNow()->toDateString();
        }
    }

    #[Computed]
    public function selected(): Collection
    {
        return app(MassScheduleService::class)->forDate($this->date);
    }

    #[Computed]
    public function week(): Collection
    {
        return app(MassScheduleService::class)->weeklyTemplate();
    }

    #[Computed]
    public function exceptions(): Collection
    {
        return app(MassScheduleService::class)->upcomingExceptions(60);
    }

    #[Computed]
    public function catechistHours(): Collection
    {
        return app(AppointmentService::class)->officeHours(OfficeHourGroupEnum::CATECHIST_OFFICE);
    }

    public function shiftDay(int $days): void
    {
        $this->date = \Carbon\CarbonImmutable::parse($this->date)->addDays($days)->toDateString();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Mass & Liturgy')" :title="__('Mass times')" :crumbs="[__('Mass & Liturgy') => route('mass')]">
        {{ __('All times are in Abuja time (WAT).') }}
        <x-slot:actions>
            <flux:button :href="route('mass.book')" variant="primary" icon="book-open" wire:navigate>{{ __('Book a Mass') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div class="space-y-8 lg:col-span-2">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900" aria-live="polite">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ \Carbon\CarbonImmutable::parse($date)->format('l, j F Y') }}</h2>
                    <div class="flex items-center gap-2">
                        <flux:button size="sm" icon="chevron-left" wire:click="shiftDay(-1)" aria-label="{{ __('Previous day') }}" />
                        <flux:input type="date" size="sm" wire:model.live="date" class="w-40" aria-label="{{ __('Choose a date') }}" />
                        <flux:button size="sm" icon="chevron-right" wire:click="shiftDay(1)" aria-label="{{ __('Next day') }}" />
                    </div>
                </div>

                <div wire:loading.delay class="mt-4 text-sm text-slate-500">{{ __('Loading…') }}</div>

                <ul wire:loading.remove class="mt-4 space-y-2">
                    @forelse ($this->selected as $mass)
                        <li @class(['flex items-center justify-between rounded-xl border px-4 py-3', 'border-red-200 bg-red-50 dark:border-red-500/30 dark:bg-red-500/10' => $mass->status->isCancelled(), 'border-slate-200 dark:border-white/10' => ! $mass->status->isCancelled()])>
                            <span class="font-heading text-lg font-bold tabular-nums text-ink dark:text-white">{{ $mass->timeLabel() }}</span>
                            <span class="text-right text-sm">
                                @if ($mass->status->isCancelled())
                                    <span class="font-medium text-red-700 dark:text-red-300">{{ __('Cancelled') }}</span>
                                @elseif ($mass->isMoved())
                                    <span class="font-medium text-amber-700 dark:text-amber-300">{{ __('Moved from :time', ['time' => kParishTime($mass->original_time)]) }}</span>
                                @elseif ($mass->is_special)
                                    <span class="font-medium text-lime-700 dark:text-lime-300">{{ $mass->title ?: __('Additional Mass') }}</span>
                                @endif
                                @if ($mass->note)
                                    <span class="block text-slate-500">{{ $mass->note }}</span>
                                @endif
                            </span>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">{{ __('No Mass is scheduled on this date, or the schedule has not been published this far ahead.') }}</li>
                    @endforelse
                </ul>
            </section>

            <section>
                <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Standard weekly schedule') }}</h2>
                <p class="text-sm text-slate-500">{{ __('The usual pattern. Dated changes are listed separately below.') }}</p>
                <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-white/10 dark:bg-slate-900">
                    <table class="w-full text-sm">
                        <caption class="sr-only">{{ __('Standard weekly Mass times') }}</caption>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                            @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                                <tr>
                                    <th scope="row" class="px-5 py-3 text-left font-medium text-slate-700 dark:text-slate-200">{{ kWeekdayName($weekday) }}</th>
                                    <td class="px-5 py-3 text-right text-slate-600 tabular-nums dark:text-slate-300">{{ ($this->week[$weekday] ?? collect())->map(fn ($rule) => kParishTime($rule->start_time))->implode(' · ') ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section>
                <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Upcoming changes') }}</h2>
                @if ($this->exceptions->isEmpty())
                    <p class="mt-2 text-sm text-slate-500">{{ __('No changes to the standard schedule are planned.') }}</p>
                @else
                    <ul class="mt-4 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-slate-900">
                        @foreach ($this->exceptions as $exception)
                            <li class="flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:justify-between">
                                <span class="font-medium text-ink dark:text-white">{{ $exception->mass_date->format('D j M Y') }}</span>
                                <span class="text-slate-600 dark:text-slate-300">
                                    @if ($exception->status->isCancelled())
                                        {{ kParishTime($exception->start_time) }} {{ __('cancelled') }}
                                    @elseif ($exception->is_special)
                                        {{ $exception->timeLabel() }} · {{ $exception->title ?: __('Additional Mass') }}
                                    @else
                                        {{ kParishTime($exception->original_time) }} → {{ $exception->timeLabel() }}
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="space-y-6">
            @if (filled(data_get($_configs, 'parish.confession_times')))
                <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                    <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Confession & adoration') }}</h2>
                    <p class="mt-2 text-sm whitespace-pre-line text-slate-600 dark:text-slate-300">{{ data_get($_configs, 'parish.confession_times') }}</p>
                </div>
            @endif

            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Catechist office') }}</h2>
                <div class="mt-3"><x-parish.hours :hours="$this->catechistHours" /></div>
                <a href="{{ route('catechist-office') }}" wire:navigate class="mt-4 inline-block text-sm font-medium text-lime-700 dark:text-lime-300">{{ __('Mass intention guidance') }} &rarr;</a>
            </div>
        </aside>
    </div>
</div>
