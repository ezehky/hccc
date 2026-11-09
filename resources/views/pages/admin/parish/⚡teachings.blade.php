<?php

use App\Enums\TeachingCategoryEnum;
use App\Models\Teaching;
use App\Traits\WithRecordEditor;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "Learn the faith" - the catechism, the sacraments explained, Church
 * teaching, Church history, the saints and the liturgical year. The seeder
 * lays down a starter catechism as drafts; nothing is public until somebody
 * who answers for the parish's teaching has read it and published it.
 */
new class extends Component
{
    use WithRecordEditor;

    #[Url(as: 'section')]
    public string $category = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        kSetSiteTitle('parish', 'teachings');
        $this->setPageGate('parish.teachings');

        $this->normaliseFilters();
    }

    #[Computed]
    public function teachings(): Collection
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';

        return Teaching::query()
            ->when($this->category, fn ($query) => $query->where('teaching_category', $this->category))
            ->when(mb_strlen(trim($this->search)) >= 2, fn ($query) => $query->where(fn ($query) => $query
                ->where('title', 'like', $like)
                ->orWhere('summary', 'like', $like)))
            ->inFlowOrder()
            ->get(['id', 'teaching_category', 'title', 'slug', 'image', 'flow_order', 'status'])
            ->groupBy(fn (Teaching $teaching) => $teaching->teaching_category->value);
    }

    public function updated(): void
    {
        $this->normaliseFilters();

        unset($this->teachings);
    }

    /**
     * A section that is not one of the enum's reads as every section.
     */
    protected function normaliseFilters(): void
    {
        if (! TeachingCategoryEnum::tryFrom($this->category)) {
            $this->category = '';
        }

        $this->search = mb_substr($this->search, 0, 100);
    }

    protected function editorModel(): string
    {
        return Teaching::class;
    }

    protected function editorSubject(): string
    {
        return 'teaching';
    }

    /**
     * A lesson is a rich-text body, so the form lives on its own page.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.teachings', 'create' => 'admin.parish.teachings.create', 'edit' => 'admin.parish.teachings.edit'];
    }

    protected function afterEditorChange(): void
    {
        unset($this->teachings);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div class="grid w-full gap-3 sm:grid-cols-2 lg:max-w-2xl">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" clearable :label="__('Search')" :placeholder="__('e.g. Eucharist')" />
            <flux:select wire:model.live="category" :label="__('Section')">
                <flux:select.option value="">{{ __('All sections') }}</flux:select.option>
                @foreach (TeachingCategoryEnum::cases() as $case)
                    <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex gap-2">
            <flux:button :href="route('teachings')" variant="ghost" icon="arrow-top-right-on-square" target="_blank">{{ __('View public page') }}</flux:button>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add teaching') }}</x-dashboard.gate.button>
        </div>
    </div>

    @forelse ($this->teachings as $categoryValue => $section)
        @php($sectionCategory = TeachingCategoryEnum::from($categoryValue))
        <flux:card class="space-y-4" wire:key="section-{{ $categoryValue }}">
            <div>
                <flux:heading size="lg">{{ $sectionCategory->label() }}</flux:heading>
                <flux:text>{{ $sectionCategory->description() }}</flux:text>
            </div>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Order') }}</flux:table.column>
                    <flux:table.column>{{ __('Teaching') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($section as $teaching)
                        <flux:table.row wire:key="teaching-{{ $teaching->id }}">
                            <flux:table.cell class="tabular-nums">{{ $teaching->flow_order }}</flux:table.cell>
                            <flux:table.cell>
                                <div class="flex items-center gap-3">
                                    @if ($teaching->image)
                                        <img src="{{ $teaching->imageUrl() }}" alt="{{ $teaching->title }}" class="h-8 w-8 rounded object-cover">
                                    @endif
                                    <span class="font-medium">{{ $teaching->title }}</span>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell><x-parish.status :enum="$teaching->status" /></flux:table.cell>
                            <flux:table.cell class="text-right">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                    <flux:menu>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $teaching->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $teaching->id }})">{{ $teaching->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $teaching->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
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
            <flux:text class="text-center">{{ $category || $search ? __('No teachings match the filter.') : __('No teachings yet. Run the teaching seeder for a starter catechism, or add the first lesson.') }}</flux:text>
        </flux:card>
    @endforelse

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this teaching?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete" />
</div>
