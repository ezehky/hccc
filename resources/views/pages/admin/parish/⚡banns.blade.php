<?php

use App\Models\MarriageBann;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Marriage banns. The form has no field for an address, a phone number or an
 * identity document, so none can reach the public page. Publishing records the
 * approver; a bann shows only inside its publication window.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'banns');
        $this->setPageGate('parish.banns');
    }

    #[Computed]
    public function banns(): Collection
    {
        return MarriageBann::query()->with('approvedBy:id,name')->orderByDesc('publish_from')->get();
    }

    protected function editorModel(): string
    {
        return MarriageBann::class;
    }

    protected function editorSubject(): string
    {
        return 'marriage bann';
    }

    protected function editorDefaults(): array
    {
        return [
            'groom_name' => '',
            'groom_parish' => 'Holy Cross Parish Gwarinpa II',
            'bride_name' => '',
            'bride_parish' => 'Holy Cross Parish Gwarinpa II',
            'publish_from' => kParishNow()->toDateString(), 'publish_until' => kParishNow()->addWeeks(3)->toDateString(),
            'rounds' => 3, 'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'groom_name' => ['required', 'string', 'max:190'],
            'groom_parish' => ['nullable', 'string', 'max:190'],
            'bride_name' => ['required', 'string', 'max:190'],
            'bride_parish' => ['nullable', 'string', 'max:190'],
            'publish_from' => ['required', 'date'],
            'publish_until' => ['required', 'date', 'after_or_equal:form.publish_from'],
            'rounds' => ['required', 'integer', 'min:1', 'max:5'],
            'status' => ['boolean'],
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->groom_name.' '.$record->bride_name).'-'.substr(md5(uniqid()), 0, 5);

        if ($record->status->isActive() && $record->isDirty('status')) {
            $record->approved_by = auth()->id();
        }
    }

    protected function afterEditorChange(): void
    {
        unset($this->banns);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:text>{{ __('Names and parishes only. Publish once the parish priest has approved; each bann shows on the public page only between its dates.') }}</flux:text>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add bann') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Couple') }}</flux:table.column>
                <flux:table.column>{{ __('Published') }}</flux:table.column>
                <flux:table.column>{{ __('Approved by') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->banns as $bann)
                    <flux:table.row wire:key="bann-{{ $bann->id }}">
                        <flux:table.cell class="font-medium">{{ $bann->label() }}</flux:table.cell>
                        <flux:table.cell>{{ $bann->publish_from->format('j M') }} – {{ $bann->publish_until->format('j M Y') }}</flux:table.cell>
                        <flux:table.cell>{{ $bann->approvedBy?->name ?? '—' }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$bann->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $bann->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $bann->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5" class="text-center text-slate-500">{{ __('No banns.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit bann') : __('Add bann') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.groom_name" :label="__('Groom')" badge="required" :placeholder="__('Full name of the groom')" />
                <flux:input wire:model="form.groom_parish" :label="__('Groom\'s parish')" :placeholder="__('e.g. St. Mary’s, Wuse')" />
                <flux:input wire:model="form.bride_name" :label="__('Bride')" badge="required" :placeholder="__('Full name of the bride')" />
                <flux:input wire:model="form.bride_parish" :label="__('Bride\'s parish')" :placeholder="__('e.g. Holy Cross, Gwarinpa')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input type="date" wire:model="form.publish_from" :label="__('Publish from')" />
                <flux:input type="date" wire:model="form.publish_until" :label="__('Until')" />
                <x-form.number-field wire:model.number="form.rounds" :label="__('Rounds')" />
            </div>
            <flux:switch wire:model="form.status" :label="__('Approved for publication')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this bann?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete" />
</div>
