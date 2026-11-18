<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Models\Society;
use App\Services\ActivityLogService;
use App\Services\ExportService;
use App\Services\SocietyService;
use App\Traits\WithFileImport;
use App\Traits\WithRecordEditor;
use Flux\Flux;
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
    // Both traits carry WithFormResponseMessage, so PHP needs telling which
    // validationAttributes() wins. The form itself is on society-edit.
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
        return Society::query()->societiesOnly()->with('outstation:id,name')->withCount(['members as roll_count' => fn ($query) => $query->onRoll(), 'officers as officer_count' => fn ($query) => $query->current()])->inFlowOrder()->orderBy('name')->get();
    }

    protected function editorModel(): string
    {
        return Society::class;
    }

    protected function editorSubject(): string
    {
        return 'society';
    }

    /**
     * The form lives on its own page: the approved description is rich text, and
     * an editor inside a modal loses its binding.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.societies', 'create' => 'admin.parish.societies.create', 'edit' => 'admin.parish.societies.edit'];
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
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                @if ($society->image)
                                    <img src="{{ $society->imageUrl() }}" alt="{{ $society->name }}" class="h-9 w-9 shrink-0 rounded object-cover">
                                @else
                                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded bg-slate-100 text-slate-400 dark:bg-white/10">
                                        <flux:icon.user-group variant="micro" />
                                    </span>
                                @endif
                                <div>
                                    <span class="font-medium">{{ $society->name }}</span>
                                    <span class="block text-xs text-slate-500">{{ $society->society_group->label() }}@if ($society->outstation) · {{ $society->outstation->name }}@endif</span>
                                </div>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $society->officer_count }}</flux:table.cell>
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
</div>
