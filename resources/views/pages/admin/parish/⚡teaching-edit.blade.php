<?php

use App\Enums\TeachingCategoryEnum;
use App\Models\Teaching;
use App\Services\BlogService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Write or correct one lesson of "Learn the faith". A new lesson starts
 * unpublished: teaching goes out in the parish's name, so it is read before
 * it is published.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?Teaching $teaching = null;

    public function mount(): void
    {
        $this->loadEditor('parish.teachings', $this->teaching);

        kSetSiteTitle('parish', 'teachings', $this->teaching ? 'edit' : 'new');
    }

    protected function editorModel(): string
    {
        return Teaching::class;
    }

    protected function editorSubject(): string
    {
        return 'teaching';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.teachings', 'create' => 'admin.parish.teachings.create', 'edit' => 'admin.parish.teachings.edit'];
    }

    protected function editorDefaults(): array
    {
        return [
            'teaching_category' => TeachingCategoryEnum::CATECHISM->value, 'title' => '', 'summary' => '', 'image' => null,
            'content' => '', 'flow_order' => 0, 'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'teaching_category' => ['required', Rule::enum(TeachingCategoryEnum::class)],
            'title' => ['required', 'string', 'max:190'],
            'summary' => ['nullable', 'string', 'max:255'],
            'image' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:100000'],
            'flow_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'status' => ['boolean'],
        ];
    }

    /**
     * The slug is set once, so a corrected title never breaks a shared link.
     */
    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 5);

        $record->content = app(BlogService::class)->sanitize((string) $record->content);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $teaching ? __('Edit teaching') : __('Add teaching') }}</flux:heading>
        </div>
        <div class="flex gap-2">
            @if ($teaching?->status->isActive())
                <flux:button :href="route('teachings.show', $teaching)" variant="ghost" icon="arrow-top-right-on-square" target="_blank">{{ __('View') }}</flux:button>
            @endif
            <flux:button :href="route('admin.parish.teachings')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to teachings') }}</flux:button>
        </div>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="form.teaching_category" :label="__('Section')" badge="required">
                    @foreach (TeachingCategoryEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Lesson 1: Who made us?')" />
            </div>
            <flux:input wire:model="form.summary" :label="__('Summary')" :placeholder="__('e.g. God, creation, and why we are here')" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" :label="__('Cover image (optional)')" />
            <x-form.rich-text wire:model="form.content" name="form.content" :label="__('Teaching')" :placeholder="__('e.g. Q. Who made us? A. God made us…')" />
        </flux:card>

        <flux:card class="grid gap-4 sm:grid-cols-2">
            <x-form.number-field wire:model.number="form.flow_order" :label="__('Order within the section')" />
            <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Published')" /></div>
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$teaching ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save teaching') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
</div>
