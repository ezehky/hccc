<?php

use App\Enums\PrayerCategoryEnum;
use App\Models\Prayer;
use App\Traits\WithRecordEditor;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The parish prayer book - everyday prayers, the Order of Mass, the Rosary
 * mysteries, Benediction, the Stations and the rest. The seeder lays down the
 * traditional texts; the parish corrects them, reorders them and adds its own.
 */
new class extends Component
{
    use WithRecordEditor;

    #[Url(as: 'section')]
    public string $category = '';

    public function mount(): void
    {
        kSetSiteTitle('mass', 'prayers');
        $this->setPageGate('mass.prayers');

        // A section that is not one of the enum's reads as every section.
        if (! PrayerCategoryEnum::tryFrom($this->category)) {
            $this->category = '';
        }
    }

    #[Computed]
    public function prayers(): Collection
    {
        return Prayer::query()
            ->when($this->category, fn ($query) => $query->where('prayer_category', $this->category))
            ->inFlowOrder()
            ->get(['id', 'prayer_category', 'title', 'slug', 'prayer_days', 'flow_order', 'status'])
            ->groupBy(fn (Prayer $prayer) => $prayer->prayer_category->value);
    }

    public function updatedCategory(): void
    {
        if (! PrayerCategoryEnum::tryFrom($this->category)) {
            $this->category = '';
        }

        unset($this->prayers);
    }

    protected function editorModel(): string
    {
        return Prayer::class;
    }

    protected function editorSubject(): string
    {
        return 'prayer';
    }

    /**
     * A prayer is a rich-text body, so the form lives on its own page.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.mass.prayers', 'create' => 'admin.mass.prayers.create', 'edit' => 'admin.mass.prayers.edit'];
    }

    protected function afterEditorChange(): void
    {
        unset($this->prayers);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="w-full sm:max-w-xs">
            <flux:select wire:model.live="category" :label="__('Section')">
                <flux:select.option value="">{{ __('All sections') }}</flux:select.option>
                @foreach (PrayerCategoryEnum::cases() as $case)
                    <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex gap-2">
            <flux:button :href="route('prayers')" variant="ghost" icon="arrow-top-right-on-square" target="_blank">{{ __('View public page') }}</flux:button>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add prayer') }}</x-dashboard.gate.button>
        </div>
    </div>

    @forelse ($this->prayers as $categoryValue => $section)
        @php($sectionCategory = PrayerCategoryEnum::from($categoryValue))
        <flux:card class="space-y-4" wire:key="section-{{ $categoryValue }}">
            <div>
                <flux:heading size="lg">{{ $sectionCategory->label() }}</flux:heading>
                <flux:text>{{ $sectionCategory->description() }}</flux:text>
            </div>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Order') }}</flux:table.column>
                    <flux:table.column>{{ __('Prayer') }}</flux:table.column>
                    <flux:table.column>{{ __('Days') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($section as $prayer)
                        <flux:table.row wire:key="prayer-{{ $prayer->id }}">
                            <flux:table.cell class="tabular-nums">{{ $prayer->flow_order }}</flux:table.cell>
                            <flux:table.cell class="font-medium">{{ $prayer->title }}</flux:table.cell>
                            <flux:table.cell class="text-slate-500">{{ $prayer->daysLabel() ?? '—' }}</flux:table.cell>
                            <flux:table.cell><x-parish.status :enum="$prayer->status" /></flux:table.cell>
                            <flux:table.cell class="text-right">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                    <flux:menu>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $prayer->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $prayer->id }})">{{ $prayer->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $prayer->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @empty
        <flux:card>
            <flux:text class="text-center">{{ __('No prayers yet. Run the prayer seeder for the traditional texts, or add the first one.') }}</flux:text>
        </flux:card>
    @endforelse

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this prayer?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete" />
</div>
