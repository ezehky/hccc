<?php

use App\Enums\SocietyGroupEnum;
use App\Models\Society;
use App\Services\SocietyService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * Add or edit one society's directory entry - what the public page says about
 * it. The roll and the executive are not here: they are on the society's own
 * members screen, see pages::shared.society.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?Society $society = null;

    public function mount(): void
    {
        $this->loadEditor('societies.societies-list', $this->society);

        kSetSiteTitle('societies', 'societies-list', $this->society ? 'edit' : 'new');
    }

    protected function editorModel(): string
    {
        return Society::class;
    }

    protected function editorSubject(): string
    {
        return 'society';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.societies', 'create' => 'admin.parish.societies.create', 'edit' => 'admin.parish.societies.edit'];
    }

    protected function editorDefaults(): array
    {
        return [
            'name' => '', 'society_group' => SocietyGroupEnum::SOCIETY->value, 'summary' => '', 'description' => '',
            'meeting_schedule' => '', 'public_contact' => '', 'image' => null, 'flow_order' => 0, 'status' => true,
        ];
    }

    protected function editorRules(): array
    {
        return app(SocietyService::class)->formRules();
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $service = app(SocietyService::class);

        $record->slug = $service->slugFor($record);
        $record->description = $service->descriptionHtml($record->description);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ $society ? __('Edit society') : __('Add society') }}</flux:heading>
        <flux:button :href="route('admin.parish.societies')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to societies') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('The society') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.name" :label="__('Name')" badge="required" :placeholder="__('e.g. Catholic Women Organisation')" />
                <flux:select wire:model="form.society_group" :label="__('Category')">
                    @foreach (SocietyGroupEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:input wire:model="form.summary" :label="__('Summary')" :placeholder="__('e.g. Women of the parish in prayer and service')" :description="__('One line, shown on the directory card.')" />
            <x-form.rich-text wire:model="form.description" name="form.description" :label="__('Approved description')" :placeholder="__('e.g. Who the society is, what it does and when it was founded')" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" :label="__('Picture')" />
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('Meeting and joining') }}</flux:heading>
            <flux:input wire:model="form.meeting_schedule" :label="__('Meeting schedule')" :placeholder="__('e.g. First Sunday, after the 10am Mass')" />
            <flux:textarea wire:model="form.public_contact" :label="__('Public contact / how to join')" rows="2" :description="__('Never a private phone number.')" :placeholder="__('e.g. Speak to the secretary after Sunday Mass, or write to cwo@holycross.example')" />
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('Directory') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" :description="__('Lower numbers are listed first.')" />
                <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Active')" /></div>
            </div>
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$society ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save society') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
</div>
