<?php

use App\Enums\ProjectStageEnum;
use App\Models\ImageFolder;
use App\Models\Project;
use App\Models\Video;
use App\Services\BlogService;
use App\Services\MarkdownService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Write or edit one parish project. A project collects only when it is ongoing
 * and switched on here, and shows progress only with a published target.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?Project $project = null;

    public function mount(): void
    {
        $this->loadEditor('parish.projects', $this->project);

        kSetSiteTitle('parish', 'projects', $this->project ? 'edit' : 'new');
    }

    protected function editorModel(): string
    {
        return Project::class;
    }

    protected function editorSubject(): string
    {
        return 'project';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.projects', 'create' => 'admin.parish.projects.create', 'edit' => 'admin.parish.projects.edit'];
    }

    #[Computed]
    public function options(): array
    {
        return [
            'albums' => ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']),
            'videos' => Video::query()->latest('id')->limit(100)->get(['id', 'title']),
        ];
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
        return [...$record->only(['title', 'summary', 'image', 'accepts_donations', 'show_progress', 'image_folder_id', 'video_id', 'flow_order']),
            'content' => app(MarkdownService::class)->richHtml($record->content),
            'project_stage' => $record->project_stage->value,
            'target_amount' => $record->target_amount !== null ? (float) $record->target_amount : null,
            'status' => $record->status->isActive(),
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 5);
        $record->content = filled($record->content) ? app(BlogService::class)->sanitize($record->content) : null;
        $record->currency = $record->currency ?: config('parish.currency', 'NGN');
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $project ? __('Edit project') : __('Add project') }}</flux:heading>
        </div>
        <flux:button :href="route('admin.parish.projects')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to projects') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. New parish hall')" />
            <flux:input wire:model="form.summary" :label="__('Summary')" :placeholder="__('One line on what the project is')" />
            <x-form.rich-text wire:model="form.content" :label="__('Description and updates')" :placeholder="__('e.g. What the project is, why it matters and how it is going')" />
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
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$project ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save project') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    @if ($project)
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Pledges') }}</flux:heading>
            <flux:text>{{ __('Redeemed pledges count towards the project’s verified total.') }}</flux:text>
            <livewire:livewire.pledges :target-type="$project->getMorphClass()" :target-id="$project->id" wire:key="project-pledges-{{ $project->id }}" />
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Inventory') }}</flux:heading>
            <flux:text>{{ __('What this project owns or has collected.') }}</flux:text>
            <livewire:livewire.inventory :owner-type="$project->getMorphClass()" :owner-id="$project->id" wire:key="project-inventory-{{ $project->id }}" />
        </flux:card>
    @endif

    <livewire:livewire.library.image-picker />
</div>
