<?php

use App\Models\HistoryMilestone;
use App\Models\ImageFolder;
use App\Services\BlogService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Write or correct one milestone of the parish's history. Month and day stay
 * optional: a milestone known only to the year is entered as the year.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?HistoryMilestone $milestone = null;

    public function mount(): void
    {
        $this->loadEditor('parish.history', $this->milestone);

        kSetSiteTitle('parish', 'history', $this->milestone ? 'edit' : 'new');
    }

    protected function editorModel(): string
    {
        return HistoryMilestone::class;
    }

    protected function editorSubject(): string
    {
        return 'history milestone';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.history', 'create' => 'admin.parish.history.create', 'edit' => 'admin.parish.history.edit'];
    }

    protected function editorDefaults(): array
    {
        return ['year' => (int) date('Y'), 'month' => null, 'day' => null, 'title' => '', 'body' => '', 'image' => null, 'image_folder_id' => null, 'flow_order' => 0, 'status' => false];
    }

    protected function editorRules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:1800', 'max:2200'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'title' => ['required', 'string', 'max:190'],
            'body' => ['nullable', 'string', 'max:10000'],
            'image' => ['nullable', 'string', 'max:500'],
            'image_folder_id' => ['nullable', 'integer'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
    }

    /**
     * A day without a month is not a date anybody can read, so it is dropped
     * rather than stored as a half-precision guess. The description is editor
     * HTML, cleaned the way a post body is before the public page prints it.
     */
    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        if (! $record->month) {
            $record->day = null;
        }

        $record->body = filled($record->body) ? app(BlogService::class)->sanitize($record->body) : null;
    }

    #[Computed]
    public function albums(): Collection
    {
        return ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $milestone ? __('Edit milestone') : __('Add milestone') }}</flux:heading>
        </div>
        <flux:button :href="route('admin.parish.history')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to history') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.number-field wire:model.number="form.year" :label="__('Year')" badge="required" />
                <x-form.number-field wire:model.number="form.month" :label="__('Month (1–12)')" />
                <x-form.number-field wire:model.number="form.day" :label="__('Day')" />
            </div>
            <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Parish church dedicated')" />
            <x-form.rich-text wire:model="form.body" name="form.body" :label="__('Description')" :placeholder="__('What happened and why it mattered')" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="form.image_folder_id" :label="__('Album (optional)')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->albums as $album)
                        <flux:select.option :value="$album->id">{{ $album->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order within the year')" />
            </div>
            <flux:switch wire:model="form.status" :label="__('Published')" />
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$milestone ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save milestone') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
</div>
