<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Mass & Liturgy')" :title="__('Mass times')" :crumbs="[__('Mass & Liturgy') => route('mass')]">
        {{ __('All times are parish time (:zone).', ['zone' => kParishNow()->format('T')]) }}
        <x-slot:actions>
            <flux:button :href="route('mass.book')" variant="primary" icon="book-open">{{ __('Book a Mass') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div class="space-y-8 lg:col-span-2">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900" aria-live="polite">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ $current->format('l, j F Y') }}</h2>
                    <form method="GET" action="{{ route('mass.times') }}" class="flex items-center gap-2">
                        <flux:button size="sm" icon="chevron-left" :href="route('mass.times', ['date' => $previous])" aria-label="{{ __('Previous day') }}" />
                        <flux:input type="date" size="sm" name="date" :value="$date" class="w-40" onchange="this.form.requestSubmit()" aria-label="{{ __('Choose a date') }}" />
                        <flux:button size="sm" icon="chevron-right" :href="route('mass.times', ['date' => $next])" aria-label="{{ __('Next day') }}" />
                    </form>
                </div>

                <ul class="mt-4 space-y-2">
                    @forelse ($selected as $mass)
                        <li @class(['flex items-center justify-between rounded-xl border px-4 py-3', 'border-red-200 bg-red-50 dark:border-red-500/30 dark:bg-red-500/10' => $mass->status->isCancelled(), 'border-slate-200 dark:border-white/10' => ! $mass->status->isCancelled()])>
                            <span class="font-heading text-lg font-bold tabular-nums text-ink dark:text-white">
                                {{ $mass->timeLabel() }}
                                @if ($mass->outstation)
                                    <span class="block font-sans text-sm font-medium text-slate-600 dark:text-slate-300">{{ $mass->outstation->name }}</span>
                                @endif
                            </span>
                            <span class="text-right text-sm">
                                @if ($mass->status->isCancelled())
                                    <span class="font-medium text-red-700 dark:text-red-300">{{ __('Cancelled') }}</span>
                                @elseif ($mass->isMoved())
                                    <span class="font-medium text-amber-700 dark:text-amber-300">{{ __('Moved from :time', ['time' => kParishTime($mass->original_time)]) }}</span>
                                @elseif ($mass->is_special)
                                    <span class="font-medium text-brand-700 dark:text-brand-300">{{ $mass->title ?: __('Additional Mass') }}</span>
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
                {{-- One table per church. A parish without outstations has one,
                     and it carries no church heading. --}}
                @forelse ($churches as $church)
                    @if ($churches->count() > 1)
                        <h3 class="mt-6 flex flex-wrap items-baseline justify-between gap-2 font-heading text-lg font-semibold text-ink dark:text-white">
                            {{ $church['name'] }}
                            @if ($church['outstation'])
                                <a href="{{ route('outstations.show', $church['outstation']) }}" class="font-sans text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">{{ __('Directions') }} &rarr;</a>
                            @endif
                        </h3>
                    @endif
                    <div class="mt-3 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-white/10 dark:bg-slate-900">
                        <table class="w-full text-sm">
                            <caption class="sr-only">{{ __('Standard weekly Mass times') }} · {{ $church['name'] }}</caption>
                            <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                                    <tr>
                                        <th scope="row" class="px-5 py-3 text-left font-medium text-slate-700 dark:text-slate-200">{{ kWeekdayName($weekday) }}</th>
                                        <td class="px-5 py-3 text-right text-slate-600 tabular-nums dark:text-slate-300">{{ ($church['week'][$weekday] ?? collect())->map(fn ($rule) => kParishTime($rule->start_time))->implode(' · ') ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @empty
                    <p class="mt-2 text-sm text-slate-500">{{ __('The weekly schedule has not been published yet.') }}</p>
                @endforelse
            </section>

            <section>
                <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Upcoming changes') }}</h2>
                @if ($exceptions->isEmpty())
                    <p class="mt-2 text-sm text-slate-500">{{ __('No changes to the standard schedule are planned.') }}</p>
                @else
                    <ul class="mt-4 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-slate-900">
                        @foreach ($exceptions as $exception)
                            <li class="flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:justify-between">
                                <span class="font-medium text-ink dark:text-white">{{ $exception->mass_date->format('D j M Y') }}</span>
                                <span class="text-slate-600 dark:text-slate-300">
                                    @if ($exception->status->isCancelled())
                                        {{ $exception->timeAndPlace() }} {{ __('cancelled') }}
                                    @elseif ($exception->is_special)
                                        {{ $exception->timeAndPlace() }} · {{ $exception->title ?: __('Additional Mass') }}
                                    @else
                                        {{ kParishTime($exception->original_time) }} → {{ $exception->timeAndPlace() }}
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="space-y-6">
            @if ($confessionSchedule->isNotEmpty() || $confessionPrayers->isNotEmpty())
                <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                    <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Confession & adoration') }}</h2>
                    @if ($confessionSchedule->isNotEmpty())
                        <dl class="mt-2 space-y-2 text-sm">
                            @foreach ($confessionSchedule as $row)
                                <div>
                                    <dt class="font-semibold text-ink dark:text-white">{{ $row['title'] }} · {{ $row['day_label'] }}</dt>
                                    @if (filled($row['note']))
                                        <dd class="text-slate-600 dark:text-slate-300">{{ $row['note'] }}</dd>
                                    @endif
                                </div>
                            @endforeach
                        </dl>
                    @endif

                    @if ($confessionPrayers->isNotEmpty())
                        <h3 class="mt-4 text-sm font-semibold text-ink dark:text-white">{{ __('Preparing for confession?') }}</h3>
                        <ul class="mt-2 space-y-1.5 text-sm">
                            @foreach ($confessionPrayers as $prayer)
                                <li>
                                    <a href="{{ route('prayers.show', $prayer) }}" class="font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $prayer->title }}</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Catechist office') }}</h2>
                <div class="mt-3"><x-parish.hours :hours="$catechistHours" /></div>
                <a href="{{ route('catechist-office') }}" class="mt-4 inline-block text-sm font-medium text-brand-700 dark:text-brand-300">{{ __('Mass intention guidance') }} &rarr;</a>
            </div>
        </aside>
    </div>
</div>
</x-layouts.site>
