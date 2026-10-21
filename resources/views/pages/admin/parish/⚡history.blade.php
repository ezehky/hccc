<?php

use App\Models\HistoryMilestone;
use App\Models\ImageFolder;
use App\Traits\WithRecordEditor;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Parish history. Month and day are optional on purpose: a milestone known only
 * to the year is entered as the year and shown as the year.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'history');
        $this->setPageGate('parish.history');
    }

    #[Computed]
    public function milestones(): Collection
    {
        return HistoryMilestone::query()->chronological()->get();
    }

    #[Computed]
    public function albums(): Collection
    {
        return ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']);
    }

    protected function editorModel(): string
    {
        return HistoryMilestone::class;
    }

    protected function editorSubject(): string
    {
        return 'history milestone';
    }

    protected function editorDefaults(): array
    {
        return ['year' => (int) date('Y'), 'month' => null, 'day' => null, 'title' => '', 'body' => '', 'image' => null, 'image_folder_id' => null, 'flow_order' => 0, 'status' => false];
    }

    protected function editorRules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:1800', 'max:2200'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'title' => ['required', 'string', 'max:190'],
            'body' => ['nullable', 'string', 'max:10000'],
            'image' => ['nullable', 'string', 'max:500'],
            'image_folder_id' => ['nullable', 'integer'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
    }

    /**
     * A day without a month is not a date anybody can read, so it is dropped
     * rather than stored as a half-precision guess.
     */
    protected function editorBeforeSave(\Illuminate\Database\Eloquent\Model $record, bool $creating): void
    {
        if (! $record->month) {
            $record->day = null;
        }
    }

    protected function afterEditorChange(): void
    {
        unset($this->milestones);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:text>{{ __('Only verified facts. Leave month and day empty when the record does not give them.') }}</flux:text>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add milestone') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Date') }}</flux:table.column>
                <flux:table.column>{{ __('Milestone') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->milestones as $milestone)
                    <flux:table.row wire:key="milestone-{{ $milestone->id }}">
                        <flux:table.cell class="tabular-nums">{{ $milestone->dateLabel() }}</flux:table.cell>
                        <flux:table.cell class="font-medium">{{ $milestone->title }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$milestone->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $milestone->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $milestone->id }})">{{ $milestone->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $milestone->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="4" class="text-center text-slate-500">{{ __('No milestones yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit milestone') : __('Add milestone') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.number-field wire:model.number="form.year" :label="__('Year')" badge="required" />
                <x-form.number-field wire:model.number="form.month" :label="__('Month (1–12)')" />
                <x-form.number-field wire:model.number="form.day" :label="__('Day')" />
            </div>
            <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Parish church dedicated')" />
            <flux:textarea wire:model="form.body" :label="__('Description')" rows="5" :placeholder="__('What happened and why it mattered')" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="form.image_folder_id" :label="__('Album (optional)')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->albums as $album)
                        <flux:select.option :value="$album->id">{{ $album->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order within the year')" />
            </div>
            <flux:switch wire:model="form.status" :label="__('Published')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this milestone?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete" />

    <livewire:livewire.library.image-picker />
</div>
