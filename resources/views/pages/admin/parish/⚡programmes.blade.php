<?php

use App\Enums\ProgrammeGroupEnum;
use App\Models\ParishProgramme;
use App\Services\OutstationService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The parish programme: confession and adoration times, catechism classes,
 * Bible study, the healing service, the marriage course and anything else
 * that recurs. The confession and adoration rows also show with the Mass
 * times and in the homepage's "today" box.
 */
new class extends Component
{
    use WithRecordEditor;

    #[Url]
    public string $section = '';

    /** "parish", an outstation's id, or "" for every church. */
    #[Url]
    public string $church = '';

    public function mount(): void
    {
        kSetSiteTitle('parish', 'programmes');
        $this->setPageGate('parish.programmes');
    }

    /**
     * @return Collection<string, Collection<int, ParishProgramme>>
     */
    #[Computed]
    public function programmes(): Collection
    {
        $rows = ParishProgramme::query()
            ->with('outstation:id,name')
            ->when(ProgrammeGroupEnum::tryFrom($this->section), fn (Builder $query, ProgrammeGroupEnum $group) => $query->where('programme_group', $group))
            ->when($this->church === 'parish', fn (Builder $query) => $query->whereNull('outstation_id'))
            ->when(ctype_digit($this->church), fn (Builder $query) => $query->where('outstation_id', (int) $this->church))
            ->inFlowOrder()
            ->get();

        return collect(ProgrammeGroupEnum::cases())
            ->mapWithKeys(fn (ProgrammeGroupEnum $group) => [$group->value => $rows->where('programme_group', $group)->values()])
            ->filter(fn (Collection $group) => $group->isNotEmpty());
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function churchOptions(): array
    {
        return app(OutstationService::class)->churchOptions();
    }

    protected function editorModel(): string
    {
        return ParishProgramme::class;
    }

    protected function editorSubject(): string
    {
        return 'programme';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.programmes', 'create' => 'admin.parish.programmes.create', 'edit' => 'admin.parish.programmes.edit'];
    }

    protected function afterEditorChange(): void
    {
        unset($this->programmes);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-3 sm:flex-row">
            <flux:select wire:model.live="section" class="sm:w-56">
                <flux:select.option value="">{{ __('Every section') }}</flux:select.option>
                @foreach (ProgrammeGroupEnum::cases() as $case)
                    <flux:select.option :value="$case->value">{{ __($case->label()) }}</flux:select.option>
                @endforeach
            </flux:select>
            @if ($this->churchOptions)
                <flux:select wire:model.live="church" class="sm:w-56">
                    <flux:select.option value="">{{ __('Every church') }}</flux:select.option>
                    @foreach ($this->churchOptions as $id => $name)
                        <flux:select.option :value="(string) $id">{{ $name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </div>
        <div class="flex gap-2">
            <flux:button :href="route('programmes')" target="_blank" variant="ghost" icon="arrow-top-right-on-square">{{ __('Public page') }}</flux:button>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add programme') }}</x-dashboard.gate.button>
        </div>
    </div>

    @forelse ($this->programmes as $group => $rows)
        @php($case = ProgrammeGroupEnum::from($group))
        <flux:card class="space-y-3" wire:key="section-{{ $group }}">
            <flux:heading size="lg" class="flex items-center gap-2 font-heading font-bold">
                <flux:icon :icon="$case->icon()" class="size-5 text-slate-400" /> {{ __($case->label()) }}
            </flux:heading>
            <div class="divide-y divide-slate-100 dark:divide-white/5">
                @foreach ($rows as $programme)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="programme-{{ $programme->id }}">
                        <div class="min-w-0">
                            <p class="font-medium">{{ $programme->title }} @if ($programme->audience)<span class="text-sm font-normal text-slate-500">· {{ $programme->audience }}</span>@endif</p>
                            <p class="text-sm text-slate-600 dark:text-slate-300">
                                {{ $programme->scheduleLabel() }}@if ($programme->timeLabel()) · {{ $programme->timeLabel() }}@endif
                                @if ($programme->placeLabel()) · {{ $programme->placeLabel() }}@endif
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <x-parish.status :enum="$programme->status" />
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $programme->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $programme->id }})">{{ $programme->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $programme->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </div>
                    </div>
                @endforeach
            </div>
        </flux:card>
    @empty
        <x-parish.empty icon="calendar-days" :title="__('No programmes yet')" />
    @endforelse

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this programme?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('To keep it without showing it, unpublish it instead.') }}
    </x-dashboard.confirm-modal>
</div>
