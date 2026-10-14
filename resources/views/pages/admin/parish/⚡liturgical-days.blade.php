<?php

use App\Enums\LiturgicalColourEnum;
use App\Enums\LiturgicalRankEnum;
use App\Models\LiturgicalDay;
use App\Traits\WithRecordEditor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Liturgical days: the title, rank and colour of each date, its reading
 * citations and its saint, entered from the parish's approved ordo. Nothing on
 * the public readings, saint or calendar pages exists until it is entered and
 * published here.
 */
new class extends Component
{
    use WithRecordEditor;

    #[Url]
    public string $month = '';

    public function mount(): void
    {
        kSetSiteTitle('mass', 'liturgical-days');
        $this->setPageGate('mass.liturgical-days');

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
     * Every row in the month, published or not - this is the editing view.
     */
    #[Computed]
    public function days(): Collection
    {
        return LiturgicalDay::query()->between($this->start->toDateString(), $this->start->endOfMonth()->toDateString())->get();
    }

    public function shiftMonth(int $months): void
    {
        $this->month = $this->start->addMonths($months)->format('Y-m');
        unset($this->start, $this->days);
    }

    protected function editorModel(): string
    {
        return LiturgicalDay::class;
    }

    protected function editorSubject(): string
    {
        return 'liturgical day';
    }

    protected function editorDefaults(): array
    {
        return [
            'liturgical_date' => kParishNow()->toDateString(), 'title' => '',
            'day_rank' => LiturgicalRankEnum::WEEKDAY->value, 'liturgical_colour' => LiturgicalColourEnum::GREEN->value,
            'first_reading' => '', 'first_reading_text' => '', 'psalm' => '', 'psalm_text' => '',
            'second_reading' => '', 'second_reading_text' => '', 'gospel' => '', 'gospel_text' => '',
            'saint_name' => '', 'saint_summary' => '', 'saint_image' => null, 'saint_prayer' => '',
            'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            // Compared by day: a date column comes back from SQLite with a midnight
            // time attached, which a plain unique rule never matches.
            'liturgical_date' => ['required', 'date', function (string $attribute, mixed $value, \Closure $fail) {
                if (LiturgicalDay::query()->onDate($value)->when($this->editingId, fn ($query) => $query->whereKeyNot($this->editingId))->exists()) {
                    $fail(__('This date has already been entered.'));
                }
            }],
            'title' => ['required', 'string', 'max:190'],
            'day_rank' => ['required', Rule::enum(LiturgicalRankEnum::class)],
            'liturgical_colour' => ['required', Rule::enum(LiturgicalColourEnum::class)],
            'first_reading' => ['nullable', 'string', 'max:120'],
            'first_reading_text' => ['nullable', 'string', 'max:10000'],
            'psalm' => ['nullable', 'string', 'max:120'],
            'psalm_text' => ['nullable', 'string', 'max:10000'],
            'second_reading' => ['nullable', 'string', 'max:120'],
            'second_reading_text' => ['nullable', 'string', 'max:10000'],
            'gospel' => ['nullable', 'string', 'max:120'],
            'gospel_text' => ['nullable', 'string', 'max:10000'],
            'saint_name' => ['nullable', 'string', 'max:190'],
            'saint_summary' => ['nullable', 'string', 'max:5000'],
            'saint_image' => ['nullable', 'string', 'max:500'],
            'saint_prayer' => ['nullable', 'string', 'max:2000'],
            'status' => ['boolean'],
        ];
    }

    protected function afterEditorChange(): void
    {
        unset($this->days);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-2">
            <flux:button size="sm" icon="chevron-left" wire:click="shiftMonth(-1)" aria-label="{{ __('Previous month') }}" />
            <flux:heading size="lg" class="min-w-40 text-center">{{ $this->start->format('F Y') }}</flux:heading>
            <flux:button size="sm" icon="chevron-right" wire:click="shiftMonth(1)" aria-label="{{ __('Next month') }}" />
        </div>
        <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add day') }}</x-dashboard.gate.button>
    </div>

    <flux:card>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Date') }}</flux:table.column>
                <flux:table.column>{{ __('Day') }}</flux:table.column>
                <flux:table.column>{{ __('Rank') }}</flux:table.column>
                <flux:table.column>{{ __('Gospel') }}</flux:table.column>
                <flux:table.column>{{ __('Saint') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->days as $day)
                    <flux:table.row wire:key="day-{{ $day->id }}">
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ $day->liturgical_date->format('D j M') }}</flux:table.cell>
                        <flux:table.cell class="font-medium">{{ $day->title }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$day->day_rank" /></flux:table.cell>
                        <flux:table.cell>{{ $day->gospel ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $day->saint_name ?? '—' }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$day->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $day->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $day->id }})">{{ $day->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $day->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="7" class="text-center text-slate-500">{{ __('No days entered for this month.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="md:w-3xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit liturgical day') : __('Add liturgical day') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input type="date" wire:model="form.liturgical_date" :label="__('Date')" badge="required" />
                <flux:select wire:model="form.day_rank" :label="__('Rank')">
                    @foreach (LiturgicalRankEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.liturgical_colour" :label="__('Colour')">
                    @foreach (LiturgicalColourEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:input wire:model="form.title" :label="__('Title of the day')" placeholder="Tuesday of the Twenty-Seventh Week in Ordinary Time" badge="required" />

            <flux:separator :text="__('Readings')" />
            <flux:text class="text-xs">{{ __('Citations always. Add the text only where the parish may reproduce it; otherwise the citation shows alone.') }}</flux:text>
            @foreach (['first_reading' => __('First reading'), 'psalm' => __('Responsorial psalm'), 'second_reading' => __('Second reading'), 'gospel' => __('Gospel')] as $key => $label)
                <div class="grid gap-3 sm:grid-cols-[14rem_1fr]">
                    <flux:input wire:model="form.{{ $key }}" :label="$label" placeholder="Luke 10:38-42" />
                    <flux:textarea wire:model="form.{{ $key }}_text" :label="__('Text (optional)')" rows="2" />
                </div>
            @endforeach

            <flux:separator :text="__('Saint of the day')" />
            <flux:input wire:model="form.saint_name" :label="__('Saint or celebration')" placeholder="Our Lady of the Rosary" />
            <x-parish.image-pick key="saint_image" :value="$form['saint_image'] ?? null" :label="__('Image')" />
            <flux:textarea wire:model="form.saint_summary" :label="__('Story')" rows="4" />
            <flux:textarea wire:model="form.saint_prayer" :label="__('Prayer')" rows="3" />

            <flux:switch wire:model="form.status" :label="__('Published')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this day?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('To keep the entry without showing it, unpublish it instead.') }}
    </x-dashboard.confirm-modal>

    <livewire:livewire.library.image-picker />
</div>
