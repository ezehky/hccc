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
 *
 * Each zone's executive, roll, notices, accounts and public page live on its
 * linked society; the menu opens those screens, and every save here copies the
 * zone's name and status across through ZoneService::syncSociety().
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
        return Zone::query()->withCount('members')
            ->with(['society' => fn ($query) => $query->withCount(['officers as officer_count' => fn ($officers) => $officers->current()])])
            ->inFlowOrder()->get();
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
        return ['name' => '', 'display_name' => '', 'description' => '', 'status' => true];
    }

    protected function editorRules(): array
    {
        return app(ZoneService::class)->formRules();
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = app(ZoneService::class)->slugFor($record);
        $record->display_name = filled($record->display_name) ? trim($record->display_name) : null;
    }

    protected function editorAfterSave(Model $record, bool $creating): void
    {
        app(ZoneService::class)->syncSociety($record);
    }

    /**
     * Runs after a save and after the status switch alike. Fourteen-odd rows, so
     * every zone's society is brought into line rather than working out which.
     */
    protected function afterEditorChange(): void
    {
        $service = app(ZoneService::class);

        Zone::query()->get()->each(fn (Zone $zone) => $service->syncSociety($zone));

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
                <flux:table.column>{{ __('Officers') }}</flux:table.column>
                <flux:table.column>{{ __('Residents') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->zones as $zone)
                    <flux:table.row wire:key="zone-{{ $zone->id }}">
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                @if ($zone->society?->image)
                                    <img src="{{ $zone->society->imageUrl() }}" alt="{{ $zone->publicName() }}" class="h-9 w-9 shrink-0 rounded object-cover">
                                @else
                                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded bg-slate-100 text-slate-400 dark:bg-white/10">
                                        <flux:icon.map-pin variant="micro" />
                                    </span>
                                @endif
                                <div>
                                    <span class="font-medium">{{ $zone->publicName() }}</span>
                                    @if (filled($zone->display_name))
                                        <span class="block text-xs text-slate-500">{{ $zone->name }}</span>
                                    @endif
                                </div>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $zone->society?->officer_count ?? 0 }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $zone->members_count }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$zone->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $zone->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    @if ($zone->society)
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="document-text" :href="route('admin.parish.societies.edit', $zone->society)" wire:navigate>{{ __('Profile & page') }}</x-dashboard.gate.menu-item>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" level="view" icon="user-group" :href="route('admin.parish.societies.members', $zone->society)" wire:navigate>{{ __('Roll & executive') }}</x-dashboard.gate.menu-item>
                                    @endif
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $zone->id }})">{{ $zone->status->isActive() ? __('Deactivate') : __('Activate') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5" class="text-center text-slate-500">{{ __('No zones yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.import-modal :heading="__('Import zones')" :skipped="$importSkipped">
        {{ __('Columns headed name, and optionally zone name, description and status (Active or Inactive). A zone already on the list is matched by name and takes only the cells you filled in, so an exported file can be corrected and sent back up.') }}
    </x-dashboard.import-modal>

    <flux:modal name="recordModal" class="modal-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit zone') : __('Add zone') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.name" :label="__('Zone number')" badge="required" :placeholder="__('e.g. Zone 1')" />
                <flux:input wire:model="form.display_name" :label="__('Zone name')" :placeholder="__('e.g. St. Peter\'s')" :description:trailing="__('Shown on the site in place of the number.')" />
            </div>
            <flux:input wire:model="form.description" :label="__('Description')" :placeholder="__('e.g. Streets or estates in the zone')" />
            <flux:switch wire:model="form.status" :label="__('Active')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
