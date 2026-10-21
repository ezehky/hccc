<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Models\Zone;
use App\Services\ActivityLogService;
use App\Services\ExportService;
use App\Services\ZoneService;
use App\Traits\WithFileImport;
use App\Traits\WithRecordEditor;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

/**
 * Parish zones. Renaming one does not rewrite history - every payment kept the
 * zone's name as it was - and a zone in use is deactivated, never deleted.
 */
new class extends Component
{
    // Both traits carry WithFormResponseMessage; the editor's field names are
    // the ones this page's form needs.
    use WithFileImport, WithRecordEditor {
        WithRecordEditor::validationAttributes insteadof WithFileImport;
    }

    public function mount(): void
    {
        kSetSiteTitle('societies', 'zones');
        $this->setPageGate('societies.zones');
    }

    #[Computed]
    public function zones(): Collection
    {
        return Zone::query()->withCount('members')->inFlowOrder()->get();
    }

    protected function editorModel(): string
    {
        return Zone::class;
    }

    protected function editorSubject(): string
    {
        return 'zone';
    }

    protected function editorDefaults(): array
    {
        return ['name' => '', 'description' => '', 'status' => true];
    }

    protected function editorRules(): array
    {
        return app(ZoneService::class)->formRules();
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = app(ZoneService::class)->slugFor($record);
    }

    protected function afterEditorChange(): void
    {
        unset($this->zones);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // SPREADSHEET

    /**
     * The zone list as a CSV - names, descriptions, status and how many members
     * each holds. Never the members themselves.
     */
    public function export(): ?Response
    {
        $this->checkGate(GateAccessEnum::VIEW, 'You do not have access to export zones.');

        $service = app(ZoneService::class);
        $rows = $service->spreadsheetRows();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::EXPORT, ' '.number_format($rows->count()).' zones as CSV');

        return app(ExportService::class)->download('zones', $service->spreadsheetHeaders(), $rows);
    }

    protected function importColumns(): array
    {
        return ['name'];
    }

    protected function importSubject(): string
    {
        return 'zones';
    }

    protected function importRow(array $row, int $line): bool
    {
        return app(ZoneService::class)->importRow($row);
    }

    protected function afterImport(): void
    {
        unset($this->zones);

        if ($this->importSkipped === []) {
            Flux::modal('importModal')->close();
        }
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex justify-end gap-2">
            <flux:button icon="arrow-down-tray" wire:click="export">{{ __('Export') }}</flux:button>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="filled" icon="arrow-up-tray" wire:click="startImport">{{ __('Import') }}</x-dashboard.gate.button>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add zone') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Zone') }}</flux:table.column>
                <flux:table.column>{{ __('Members') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->zones as $zone)
                    <flux:table.row wire:key="zone-{{ $zone->id }}">
                        <flux:table.cell class="font-medium">{{ $zone->name }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $zone->members_count }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$zone->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $zone->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $zone->id }})">{{ $zone->status->isActive() ? __('Deactivate') : __('Activate') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="4" class="text-center text-slate-500">{{ __('No zones yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.import-modal :heading="__('Import zones')" :skipped="$importSkipped">
        {{ __('Columns headed name, and optionally description and status (Active or Inactive). A zone already on the list is matched by name and takes only the cells you filled in, so an exported file can be corrected and sent back up.') }}
    </x-dashboard.import-modal>

    <flux:modal name="recordModal" class="modal-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit zone') : __('Add zone') }}</flux:heading>
            <flux:input wire:model="form.name" :label="__('Name')" badge="required" :placeholder="__('e.g. Zone 1')" />
            <flux:input wire:model="form.description" :label="__('Description')" :placeholder="__('Streets or estates in the zone')" />
            <flux:switch wire:model="form.status" :label="__('Active')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
