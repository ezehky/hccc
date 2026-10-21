<?php

use App\Models\ParishEvent;
use App\Services\ParishEventService;
use App\Traits\WithRecordEditor;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Parish events. Whether an event is happening (scheduled, postponed,
 * cancelled) is kept apart from whether it is published, so a cancellation
 * stays visible as a cancellation instead of the event quietly vanishing.
 */
new class extends Component
{
    use WithPagination, WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'events');
        $this->setPageGate('parish.events');
    }

    #[Computed]
    public function events()
    {
        return ParishEvent::query()->with('society', 'days')->orderByDesc('starts_at')->paginate(20);
    }

    protected function editorModel(): string
    {
        return ParishEvent::class;
    }

    protected function editorSubject(): string
    {
        return 'event';
    }

    /**
     * The form lives on its own page - a run of days with exceptions and a
     * rich-text description is too long for a modal.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.events', 'create' => 'admin.parish.events.create', 'edit' => 'admin.parish.events.edit'];
    }

    protected function editorDefaults(): array
    {
        return app(ParishEventService::class)->formDefaults();
    }

    protected function editorRules(): array
    {
        return app(ParishEventService::class)->formRules(isNew: $this->editingId === null);
    }

    protected function afterEditorChange(): void
    {
        unset($this->events);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex justify-end">
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add event') }}</x-dashboard.gate.button>
        </div>
        <flux:table :paginate="$this->events">
            <flux:table.columns>
                <flux:table.column>{{ __('When') }}</flux:table.column>
                <flux:table.column>{{ __('Event') }}</flux:table.column>
                <flux:table.column>{{ __('Happening') }}</flux:table.column>
                <flux:table.column>{{ __('Published') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->events as $event)
                    <flux:table.row wire:key="event-{{ $event->id }}">
                        <flux:table.cell class="whitespace-nowrap">{{ $event->datesLabel(short: true) }}<span class="block text-xs text-slate-500">{{ ParishEvent::hoursLabel($event->start_time, $event->end_time) }}@if ($event->hasIrregularDays()) · {{ __('some days differ') }}@endif</span></flux:table.cell>
                        <flux:table.cell class="font-medium">{{ $event->title }}@if ($event->society)<span class="block text-xs text-slate-500">{{ $event->society->name }}</span>@endif</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$event->event_status" /></flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$event->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $event->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $event->id }})">{{ $event->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $event->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5" class="text-center text-slate-500">{{ __('No events yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this event?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('To keep a record that it was cancelled, mark it cancelled instead.') }}
    </x-dashboard.confirm-modal>
</div>
