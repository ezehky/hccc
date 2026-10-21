<?php

use App\Enums\ProjectStageEnum;
use App\Enums\TransactionGroupEnum;
use App\Models\ImageFolder;
use App\Models\Project;
use App\Models\Video;
use App\Services\ParishPaymentService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Parish projects. A project collects only when it is ongoing and switched on
 * here, and shows progress only with a published target - verified money only.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'projects');
        $this->setPageGate('parish.projects');
    }

    #[Computed]
    public function projects(): Collection
    {
        return Project::query()->inFlowOrder()->get()->each(function (Project $project) {
            $project->setAttribute('verified_total', app(ParishPaymentService::class)->verifiedTotalFor($project, TransactionGroupEnum::PROJECT));
        });
    }

    #[Computed]
    public function options(): array
    {
        return [
            'albums' => ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']),
            'videos' => Video::query()->latest('id')->limit(100)->get(['id', 'title']),
        ];
    }

    protected function editorModel(): string
    {
        return Project::class;
    }

    protected function editorSubject(): string
    {
        return 'project';
    }

    protected function editorDefaults(): array
    {
        return [
            'title' => '', 'summary' => '', 'content' => '', 'image' => null, 'project_stage' => ProjectStageEnum::PLANNED->value,
            'target_amount' => null, 'accepts_donations' => false, 'show_progress' => false,
            'image_folder_id' => null, 'video_id' => null, 'flow_order' => 1, 'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'summary' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string', 'max:20000'],
            'image' => ['nullable', 'string', 'max:500'],
            'project_stage' => ['required', Rule::enum(ProjectStageEnum::class)],
            'target_amount' => ['nullable', 'numeric', 'min:0'],
            'accepts_donations' => ['boolean'],
            'show_progress' => ['boolean'],
            'image_folder_id' => ['nullable', 'integer'],
            'video_id' => ['nullable', 'integer'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
    }

    protected function editorFill(Model $record): array
    {
        return [...$record->only(['title', 'summary', 'content', 'image', 'accepts_donations', 'show_progress', 'image_folder_id', 'video_id', 'flow_order']),
            'project_stage' => $record->project_stage->value,
            'target_amount' => $record->target_amount !== null ? (float) $record->target_amount : null,
            'status' => $record->status->isActive(),
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 5);
        $record->currency = $record->currency ?: config('parish.currency', 'NGN');
    }

    protected function afterEditorChange(): void
    {
        unset($this->projects);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex justify-end">
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add project') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Project') }}</flux:table.column>
                <flux:table.column>{{ __('Stage') }}</flux:table.column>
                <flux:table.column>{{ __('Verified') }}</flux:table.column>
                <flux:table.column>{{ __('Target') }}</flux:table.column>
                <flux:table.column>{{ __('Collecting') }}</flux:table.column>
                <flux:table.column>{{ __('Published') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->projects as $project)
                    <flux:table.row wire:key="project-{{ $project->id }}">
                        <flux:table.cell class="font-medium">{{ $project->title }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$project->project_stage" /></flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! kMoneyFormat($project->verified_total, convert: false) !!}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! $project->target_amount ? kMoneyFormat($project->target_amount, convert: false) : '—' !!}</flux:table.cell>
                        <flux:table.cell>{{ $project->isCollecting() ? __('Yes') : __('No') }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$project->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $project->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $project->id }})">{{ $project->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $project->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="7" class="text-center text-slate-500">{{ __('No projects yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit project') : __('Add project') }}</flux:heading>
            <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. New parish hall')" />
            <flux:input wire:model="form.summary" :label="__('Summary')" :placeholder="__('One line on what the project is')" />
            <x-form.markdown-field wire:model="form.content" :label="__('Description and updates')" rows="6" markdown />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:select wire:model="form.project_stage" :label="__('Stage')">
                    @foreach (ProjectStageEnum::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <x-form.money-field wire:model="form.target_amount" :label="__('Target (optional)')" />
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="form.image_folder_id" :label="__('Album')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['albums'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="form.video_id" :label="__('Video')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['videos'] as $item)<flux:select.option :value="$item->id">{{ $item->title }}</flux:select.option>@endforeach
                </flux:select>
            </div>
            <div class="space-y-3">
                <flux:switch wire:model="form.accepts_donations" :label="__('Accept donations')" :description="__('Never for a planned project.')" />
                <flux:switch wire:model="form.show_progress" :label="__('Show verified progress publicly')" :description="__('Needs a target. Counts verified gifts only.')" />
                <flux:switch wire:model="form.status" :label="__('Published')" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this project?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('A project that has received gifts keeps its history — unpublish it instead.') }}
    </x-dashboard.confirm-modal>

    <livewire:livewire.library.image-picker />
</div>
