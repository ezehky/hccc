<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\SocietyGroupEnum;
use App\Models\Society;
use App\Services\ActivityLogService;
use App\Services\ExportService;
use App\Services\SocietyService;
use App\Traits\WithFileImport;
use App\Traits\WithRecordEditor;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

/**
 * Societies. Each society's roll and executive are on its own members screen,
 * which officers reach from their own dashboard - see pages::shared.society.
 * Holding a current office there is the only way an account gains society
 * access.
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
        kSetSiteTitle('societies', 'societies-list');
        $this->setPageGate('societies.societies-list');
    }

    #[Computed]
    public function societies(): Collection
    {
        return Society::query()->withCount(['members as roll_count' => fn ($query) => $query->onRoll()])->with(['officers' => fn ($query) => $query->current()->with('user:id,name')])->inFlowOrder()->orderBy('name')->get();
    }

    protected function editorModel(): string
    {
        return Society::class;
    }

    protected function editorSubject(): string
    {
        return 'society';
    }

    protected function editorDefaults(): array
    {
        return [
            'name' => '', 'society_group' => SocietyGroupEnum::SOCIETY->value, 'summary' => '', 'description' => '',
            'meeting_schedule' => '', 'public_contact' => '', 'image' => null, 'flow_order' => 0, 'status' => true,
        ];
    }

    protected function editorRules(): array
    {
        return app(SocietyService::class)->formRules();
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = app(SocietyService::class)->slugFor($record);
    }

    protected function afterEditorChange(): void
    {
        unset($this->societies);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // SPREADSHEET

    /**
     * The directory as a CSV. Public details and a roll count only - see
     * SocietyService::spreadsheetRows() for why the roll itself stays put.
     */
    public function export(): ?Response
    {
        $this->checkGate(GateAccessEnum::VIEW, 'You do not have access to export societies.');

        $service = app(SocietyService::class);
        $rows = $service->spreadsheetRows();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::EXPORT, ' '.number_format($rows->count()).' societies as CSV');

        return app(ExportService::class)->download('societies', $service->spreadsheetHeaders(), $rows);
    }

    protected function importColumns(): array
    {
        return ['name'];
    }

    protected function importSubject(): string
    {
        return 'societies';
    }

    protected function importRow(array $row, int $line): bool
    {
        return app(SocietyService::class)->importRow($row);
    }

    protected function afterImport(): void
    {
        unset($this->societies);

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
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add society') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Society') }}</flux:table.column>
                <flux:table.column>{{ __('Officers') }}</flux:table.column>
                <flux:table.column>{{ __('Members') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->societies as $society)
                    <flux:table.row wire:key="society-{{ $society->id }}">
                        <flux:table.cell class="font-medium">{{ $society->name }}<span class="block text-xs text-slate-500">{{ $society->society_group->label() }}</span></flux:table.cell>
                        <flux:table.cell class="text-sm">{{ $society->officers->map(fn ($officer) => $officer->user?->name.' ('.$officer->officer_role->label().')')->implode(', ') ?: '—' }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $society->roll_count }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$society->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $society->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <flux:menu.item icon="user-group" :href="route('admin.parish.societies.members', $society)" wire:navigate>{{ __('Members & executive') }}</flux:menu.item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $society->id }})">{{ $society->status->isActive() ? __('Deactivate') : __('Activate') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5" class="text-center text-slate-500">{{ __('No societies yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.import-modal :heading="__('Import societies')" :skipped="$importSkipped">
        {{ __('Columns headed name, and optionally category, summary, description, meeting schedule, public contact, order and status (Active or Inactive). A society already in the directory is matched by name and takes only the cells you filled in. Members and officers are never imported - they are kept on each society’s own screen.') }}
    </x-dashboard.import-modal>

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit society') : __('Add society') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.name" :label="__('Name')" badge="required" :placeholder="__('e.g. Catholic Women Organisation')" />
                <flux:select wire:model="form.society_group" :label="__('Category')">
                    @foreach (SocietyGroupEnum::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
            </div>
            <flux:input wire:model="form.summary" :label="__('Summary')" :placeholder="__('One line on what the society does')" />
            <flux:textarea wire:model="form.description" :label="__('Approved description')" rows="4" :placeholder="__('The approved description')" />
            <flux:input wire:model="form.meeting_schedule" :label="__('Meeting schedule')" :placeholder="__('e.g. First Sunday, after the 10am Mass')" />
            <flux:textarea wire:model="form.public_contact" :label="__('Public contact / how to join')" rows="2" :description="__('Never a private phone number.')" :placeholder="__('How to join, or a society office email')" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" />
                <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Active')" /></div>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <livewire:livewire.library.image-picker />
</div>
