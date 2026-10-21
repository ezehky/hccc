<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Parish calendar')" :crumbs="[__('Parish Life') => route('parish-life')]">
        {{ __('Masses and parish events, day by day.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-5xl px-4 py-12 sm:px-6">
        <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2">
                <flux:button size="sm" icon="chevron-left" :href="route('calendar', ['month' => $previous, 'masses' => (int) $masses, 'events' => (int) $events])" aria-label="{{ __('Previous month') }}" />
                <h2 class="min-w-40 text-center font-heading text-xl font-bold text-ink dark:text-white" aria-live="polite">{{ $start->format('F Y') }}</h2>
                <flux:button size="sm" icon="chevron-right" :href="route('calendar', ['month' => $next, 'masses' => (int) $masses, 'events' => (int) $events])" aria-label="{{ __('Next month') }}" />
            </div>
            {{-- The hidden 0 goes first so an unticked box still says "off": a
                 browser sends nothing at all for one, which would read as the
                 default "on". --}}
            <form method="GET" action="{{ route('calendar') }}" class="flex gap-4 text-sm font-medium text-slate-700 dark:text-slate-200">
                <input type="hidden" name="month" value="{{ $month }}">
                @foreach (['masses' => [__('Masses'), $masses], 'events' => [__('Events'), $events]] as $source => [$label, $shown])
                    <input type="hidden" name="{{ $source }}" value="0">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="{{ $source }}" value="1" @checked($shown) onchange="this.form.requestSubmit()" class="size-4 rounded border-slate-300 text-lime-600 focus:ring-lime-500">
                        {{ $label }}
                    </label>
                @endforeach
            </form>
        </div>

        @if ($days->isEmpty())
            <x-parish.empty icon="calendar" :title="__('Nothing on the calendar for this month')" />
        @else
            <ol class="space-y-4">
                @foreach ($days as $date => $day)
                    <li class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-slate-900">
                        <p class="font-heading text-lg font-bold text-ink dark:text-white">{{ \Carbon\CarbonImmutable::parse($date)->format('l j F') }}</p>
                        @if ($day['masses']->isNotEmpty())
                            <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">
                                <span class="font-medium">{{ __('Mass') }}:</span>
                                @foreach ($day['masses'] as $mass)
                                    <span @class(['tabular-nums', 'text-red-700 line-through dark:text-red-300' => $mass->status->isCancelled(), 'font-medium text-amber-700 dark:text-amber-300' => $mass->isMoved()])>{{ $mass->timeLabel() }}</span>@if (! $loop->last) · @endif
                                @endforeach
                            </p>
                        @endif
                        @foreach ($day['events'] as $slot)
                            <a href="{{ route('events.show', $slot['event']) }}" class="mt-2 flex items-center justify-between gap-3 rounded-lg bg-lime-50 px-3 py-2 text-sm hover:bg-lime-100 dark:bg-lime-500/10">
                                <span class="font-medium text-ink dark:text-white">{{ $slot['event']->title }}</span>
                                <span class="shrink-0 text-slate-600 tabular-nums dark:text-slate-300">{{ \App\Models\ParishEvent::hoursLabel($slot['start_time'], $slot['end_time']) }}</span>
                            </a>
                        @endforeach
                    </li>
                @endforeach
            </ol>
        @endif

        <p class="mt-8 text-sm text-slate-500">
            {{ __('Want to see a priest?') }} <a href="{{ route('appointments.book') }}" class="font-medium text-lime-700 underline dark:text-lime-300">{{ __('Book an appointment') }}</a> — {{ __('appointments are private and never shown here.') }}
        </p>
    </div>
</div>
</x-layouts.site>
