{{--
    Opening hours, one row per weekday that has any. Takes the rows as a prop;
    the page reads them through AppointmentService.

        <x-parish.hours :hours="$this->officeHours" empty="Office hours have not been published yet." />
--}}
@props([
    'hours',
    'empty' => null,
])

@php($byDay = collect($hours)->groupBy('weekday')->sortKeys())

@if ($byDay->isEmpty())
    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $empty ?? __('Hours have not been published yet.') }}</p>
@else
    <dl class="divide-y divide-slate-200 text-sm dark:divide-white/10">
        @foreach ($byDay as $weekday => $rows)
            <div class="flex justify-between gap-4 py-2">
                <dt class="font-medium text-slate-700 dark:text-slate-200">{{ kWeekdayName($weekday) }}</dt>
                <dd class="text-right text-slate-600 tabular-nums dark:text-slate-300">
                    {{ $rows->map(fn ($row) => kParishTime($row->opens_at).' – '.kParishTime($row->closes_at))->implode(', ') }}
                </dd>
            </div>
        @endforeach
    </dl>
@endif
