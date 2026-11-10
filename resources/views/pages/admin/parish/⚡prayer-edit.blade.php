<?php

use App\Enums\PrayerCategoryEnum;
use App\Models\Prayer;
use App\Services\BlogService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Write or correct one prayer. The text is rich text, so a litany keeps its
 * responses in bold and a station keeps its versicle on its own line.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?Prayer $prayer = null;

    public function mount(): void
    {
        $this->loadEditor('mass.prayers', $this->prayer);

        // A prayer said on any day is stored as null; the checkboxes want a list.
        $this->form['prayer_days'] ??= [];

        kSetSiteTitle('mass', 'prayers', $this->prayer ? 'edit' : 'new');
    }

    protected function editorModel(): string
    {
        return Prayer::class;
    }

    protected function editorSubject(): string
    {
        return 'prayer';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.mass.prayers', 'create' => 'admin.mass.prayers.create', 'edit' => 'admin.mass.prayers.edit'];
    }

    protected function editorDefaults(): array
    {
        return [
            'prayer_category' => PrayerCategoryEnum::ESSENTIAL->value, 'title' => '', 'summary' => '', 'image' => null, 'content' => '',
            'prayer_days' => [], 'flow_order' => 0, 'status' => true,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'prayer_category' => ['required', Rule::enum(PrayerCategoryEnum::class)],
            'title' => ['required', 'string', 'max:190'],
            'summary' => ['nullable', 'string', 'max:255'],
            'image' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:60000'],
            'prayer_days' => ['nullable', 'array'],
            'prayer_days.*' => ['integer', 'between:0,6'],
            'flow_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'status' => ['boolean'],
        ];
    }

    /**
     * The slug is set once, so a corrected title never breaks a link somebody
     * has shared. The days arrive from checkboxes as strings and are stored as
     * sorted integers, or null for a prayer said on any day.
     */
    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 5);

        $days = collect($record->prayer_days ?? [])->map(fn ($day) => (int) $day)->unique()->sort()->values()->all();
        $record->prayer_days = $days ?: null;

        $record->content = app(BlogService::class)->sanitize((string) $record->content);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $prayer ? __('Edit prayer') : __('Add prayer') }}</flux:heading>
        </div>
        <div class="flex gap-2">
            @if ($prayer?->status->isActive())
                <flux:button :href="route('prayers.show', $prayer)" variant="ghost" icon="arrow-top-right-on-square" target="_blank">{{ __('View') }}</flux:button>
            @endif
            <flux:button :href="route('admin.mass.prayers')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to prayers') }}</flux:button>
        </div>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="form.prayer_category" :label="__('Section')" badge="required">
                    @foreach (PrayerCategoryEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Act of Contrition')" />
            </div>
            <flux:input wire:model="form.summary" :label="__('Summary')" :placeholder="__('e.g. Said before absolution in confession')" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" :label="__('Cover image (optional)')" />
            <x-form.rich-text wire:model="form.content" name="form.content" :label="__('Prayer text')" :placeholder="__('e.g. O my God, I am heartily sorry for having offended Thee…')" />
        </flux:card>

        <flux:card class="space-y-4">
            <flux:checkbox.group wire:model="form.prayer_days" :label="__('Prayed on (optional)')" :description="__('Tick the days this prayer belongs to - the Joyful Mysteries on Monday and Saturday, for example. The public page shows the Rosary mysteries for today from these.')">
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                        <flux:checkbox :value="$weekday" :label="kWeekdayName($weekday)" />
                    @endforeach
                </div>
            </flux:checkbox.group>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order within the section')" />
                <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Published')" /></div>
            </div>
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$prayer ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save prayer') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
</div>
