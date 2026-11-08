<?php

use App\Models\LiturgicalDay;
use App\Traits\WithRecordEditor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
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

    /**
     * The form lives on its own page: four readings, a saint and a reflection,
     * each in the rich-text editor, are too long for a modal.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.mass.liturgical-days', 'create' => 'admin.mass.liturgical-days.create', 'edit' => 'admin.mass.liturgical-days.edit'];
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
                {{-- <flux:table.column>{{ __('Saint') }}</flux:table.column> --}}
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->days as $day)
                    <flux:table.row wire:key="day-{{ $day->id }}">
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ $day->liturgical_date->format('D j M') }}</flux:table.cell>
                        <flux:table.cell class="font-medium">{{ $day->title }}@if ($day->content_source->isFetched())<flux:badge size="sm" :color="$day->content_source->color()" class="ml-2">{{ $day->content_source->label() }}</flux:badge>@endif</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$day->day_rank" /></flux:table.cell>
                        <flux:table.cell>{{ $day->gospel ?? '—' }}</flux:table.cell>
                        {{-- <flux:table.cell>{{ $day->saint_name ?? '—' }}</flux:table.cell> --}}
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


    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this day?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('To keep the entry without showing it, unpublish it instead.') }}
    </x-dashboard.confirm-modal>
</div>
