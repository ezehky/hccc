<?php

use App\Models\Outstation;
use App\Services\OutstationService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The churches and chapels the parish serves away from its own. Their Masses
 * are set on the Mass schedule, which offers a church picker once one exists
 * here. Its catechist, executive, roll, notices and accounts are on its
 * community row, opened from "Members & executive" on the shared society
 * screen. An outstation with Masses on the schedule cannot be deleted - its key
 * restricts it - so it is hidden instead.
 */
new class extends Component
{
    use WithPagination, WithRecordEditor;

    #[Url]
    public string $search = '';

    public function mount(): void
    {
        kSetSiteTitle('parish', 'outstations');
        $this->setPageGate('parish.outstations');
    }

    #[Computed]
    public function outstations()
    {
        $search = trim($this->search);

        return Outstation::query()
            ->withCount(['massRules' => fn (Builder $query) => $query->active()])
            ->with(['community' => fn ($query) => $query->withCount(['members as roll_count' => fn ($members) => $members->onRoll()])])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('address', 'like', "%{$search}%")))
            ->inFlowOrder()
            ->paginate(20);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    protected function editorModel(): string
    {
        return Outstation::class;
    }

    protected function editorSubject(): string
    {
        return 'outstation';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.outstations', 'create' => 'admin.parish.outstations.create', 'edit' => 'admin.parish.outstations.edit'];
    }

    /**
     * Refused while the outstation has Masses, societies, members or officers
     * on record; otherwise its empty community row goes with it.
     */
    protected function editorBeforeDelete(Model $record): void
    {
        $problem = app(OutstationService::class)->deleteProblem($record);

        if ($problem) {
            $this->reset('deleteId');
        }

        $this->respondError(__($problem ?? ''), if: $problem !== null);
    }

    protected function afterEditorChange(): void
    {
        unset($this->outstations);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <flux:input class="sm:max-w-72" wire:model.live.debounce.350ms="search" :placeholder="__('Search name or address')" icon="magnifying-glass" />
        <div class="flex gap-2">
            <flux:button :href="route('admin.mass.schedule')" variant="ghost" icon="clock" wire:navigate>{{ __('Mass schedule') }}</flux:button>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add outstation') }}</x-dashboard.gate.button>
        </div>
    </div>

    <flux:card>
        <flux:table :paginate="$this->outstations">
            <flux:table.columns>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('In charge') }}</flux:table.column>
                <flux:table.column>{{ __('Members') }}</flux:table.column>
                <flux:table.column>{{ __('Weekly Masses') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->outstations as $outstation)
                    <flux:table.row wire:key="outstation-{{ $outstation->id }}">
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                @if ($outstation->image)
                                    <img src="{{ $outstation->imageUrl() }}" alt="{{ $outstation->name }}" loading="lazy" class="size-10 shrink-0 rounded-lg object-cover">
                                @else
                                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-400 dark:bg-white/10"><flux:icon.building-library class="size-5" /></span>
                                @endif
                                <div class="min-w-0">
                                    <p class="font-medium">{{ $outstation->name }}</p>
                                    @if ($outstation->address)
                                        <p class="truncate text-xs text-slate-500">{{ $outstation->address }}</p>
                                    @endif
                                </div>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $outstation->in_charge ?? '—' }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $outstation->community?->roll_count ?? 0 }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $outstation->mass_rules_count }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$outstation->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    @if ($outstation->community)
                                        <flux:menu.item icon="user-group" :href="route('admin.parish.societies.members', $outstation->community)" wire:navigate>{{ __('Members & executive') }}</flux:menu.item>
                                    @endif
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $outstation->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $outstation->id }})">{{ $outstation->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $outstation->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="6" class="text-center text-slate-500">{{ __('No outstations yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this outstation?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('An outstation with Masses on the schedule cannot be deleted. Unpublish it instead.') }}
    </x-dashboard.confirm-modal>
</div>
