{{--
    The search half of App\Traits\WithMassPicker: one date, one week or a run of
    dates, the weekdays and the Mass times. Included, not a component, so it reads
    the Livewire page's own properties.

        @include('components.parish._mass-picker')

    The list of Masses found is the page's own - ticked on the booking page,
    added to a basket on the office entry.
--}}
<flux:radio.group wire:model.live="mode" :label="__('How many Masses?')" variant="segmented">
    <flux:radio value="single" :label="__('One date')" />
    <flux:radio value="week" :label="__('One week')" />
    <flux:radio value="range" :label="__('From date to date')" />
</flux:radio.group>

@if ($mode === 'single')
    <flux:input type="date" wire:model.live="single_date" :label="__('Date')" :min="kParishNow()->toDateString()" class="max-w-xs" />
@else
    @if ($mode === 'week')
        <flux:input type="date" wire:model.live="range_from" :label="__('Week starting')" :min="kParishNow()->toDateString()" :description="__('The week runs for seven days from this date.')" class="max-w-xs" />
    @else
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input type="date" wire:model.live="range_from" :label="__('From (inclusive)')" :min="kParishNow()->toDateString()" />
            <flux:input type="date" wire:model.live="range_until" :label="__('Until (inclusive)')" :min="$range_from ?: kParishNow()->toDateString()" />
        </div>
    @endif

    <div class="space-y-2">
        <flux:checkbox.group wire:model.live="weekdays" :label="__('On these days')" variant="buttons" class="flex flex-wrap gap-2">
            @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                <flux:checkbox :value="(string) $weekday" :label="kWeekdayName($weekday, short: true)" />
            @endforeach
        </flux:checkbox.group>
        <div class="flex flex-wrap gap-2">
            <flux:button size="xs" variant="ghost" type="button" wire:click="pickDays('all')">{{ __('Every day') }}</flux:button>
            <flux:button size="xs" variant="ghost" type="button" wire:click="pickDays('weekdays')">{{ __('Weekdays only (Mon–Fri)') }}</flux:button>
            <flux:button size="xs" variant="ghost" type="button" wire:click="pickDays('weekend')">{{ __('Weekends') }}</flux:button>
        </div>
    </div>

    @if ($this->usualTimes)
        <flux:radio.group wire:model.live="time_mode" :label="__('Mass time')" variant="segmented" class="max-w-sm">
            <flux:radio value="all" :label="__('All Mass times')" />
            <flux:radio value="specific" :label="__('Specific times')" />
        </flux:radio.group>
        @if ($time_mode === 'specific')
            <flux:checkbox.group wire:model.live="times" :label="__('At these times')" variant="buttons" class="flex flex-wrap gap-2">
                @foreach ($this->usualTimes as $time)
                    <flux:checkbox :value="$time" :label="kParishTime($time)" />
                @endforeach
            </flux:checkbox.group>
        @endif
    @endif
@endif
