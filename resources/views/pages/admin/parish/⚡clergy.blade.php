<?php

use App\Enums\ClergyGroupEnum;
use App\Enums\ClergyRankEnum;
use App\Models\Clergy;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Clergy, past priests and local ordinaries. Every profile starts unpublished,
 * and a tenure is free text so a year-only record stays year-only.
 *
 * One rank at a time, paginated: the Pope tab alone holds every pope since
 * Peter, so all ranks stacked on one page would run to hundreds of rows.
 * Opens on the priests, the parish's own, like the public page.
 */
new class extends Component
{
    use WithPagination, WithRecordEditor;

    #[Url]
    public string $rank = 'priest';

    #[Url]
    public string $search = '';

    #[Url]
    public string $group = '';

    public function mount(): void
    {
        kSetSiteTitle('parish', 'clergy');
        $this->setPageGate('parish.clergy');

        if (! ClergyRankEnum::tryFrom($this->rank)) {
            $this->rank = ClergyRankEnum::PRIEST->value;
        }
    }

    #[Computed]
    public function people()
    {
        $search = trim($this->search);

        return Clergy::query()
            ->with('user:id,name,vocation,avatar')
            ->where('clergy_rank', ClergyRankEnum::tryFrom($this->rank) ?? ClergyRankEnum::PRIEST)
            ->when(ClergyGroupEnum::tryFrom($this->group), fn (Builder $query, ClergyGroupEnum $group) => $query->where('clergy_group', $group))
            // A linked priest is named on his account, not in full_name.
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('full_name', 'like', "%{$search}%")
                ->orWhere('position', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%{$search}%"))))
            ->inFlowOrder()
            ->paginate(20);
    }

    /**
     * How many of each rank, for the tab labels.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        return Clergy::query()->selectRaw('clergy_rank, count(*) as total')->groupBy('clergy_rank')->pluck('total', 'clergy_rank')->all();
    }

    public function updatedRank(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedGroup(): void
    {
        $this->resetPage();
    }

    protected function editorModel(): string
    {
        return Clergy::class;
    }

    protected function editorSubject(): string
    {
        return 'clergy profile';
    }

    /**
     * The form lives on its own page, where a profile is linked to the priest's own account.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.clergy', 'create' => 'admin.parish.clergy.create', 'edit' => 'admin.parish.clergy.edit'];
    }

    protected function afterEditorChange(): void
    {
        unset($this->people, $this->counts);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <flux:radio.group wire:model.live="rank" variant="segmented" class="w-fit max-w-full overflow-x-auto">
            @foreach (ClergyRankEnum::cases() as $case)
                <flux:radio value="{{ $case->value }}" :label="__($case->pluralLabel()).' ('.($this->counts[$case->value] ?? 0).')'" />
            @endforeach
        </flux:radio.group>

        <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add profile') }}</x-dashboard.gate.button>
    </div>

    <flux:card class="space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row">
            <flux:input class="sm:min-w-60" wire:model.live.debounce.350ms="search" :placeholder="__('Search name or position')" icon="magnifying-glass" />
            <flux:select wire:model.live="group" class="sm:max-w-48">
                <flux:select.option value="">{{ __('Serving and past') }}</flux:select.option>
                @foreach (ClergyGroupEnum::cases() as $case)
                    <flux:select.option value="{{ $case->value }}">{{ __($case->label()) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <flux:table :paginate="$this->people">
            <flux:table.columns>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Position') }}</flux:table.column>
                <flux:table.column>{{ __('Tenure') }}</flux:table.column>
                <flux:table.column>{{ __('Serving') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->people as $person)
                    <flux:table.row wire:key="clergy-{{ $person->id }}">
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                @if ($photo = $person->photoUrl())
                                    <img src="{{ $photo }}" alt="{{ $person->displayName() }}" loading="lazy" class="size-10 shrink-0 rounded-full object-cover object-top">
                                @else
                                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-400 dark:bg-white/10"><flux:icon.user class="size-5" /></span>
                                @endif
                                <span class="font-medium">{{ $person->displayName() }}</span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $person->position ?? '—' }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $person->tenure() ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ __($person->clergy_group->label()) }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$person->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $person->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $person->id }})">{{ $person->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $person->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="6" class="text-center text-slate-500">{{ __('None found.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this profile?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('To keep the record without showing it, unpublish it instead.') }}
    </x-dashboard.confirm-modal>
</div>
