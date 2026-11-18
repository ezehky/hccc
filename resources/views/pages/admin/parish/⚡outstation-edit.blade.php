<?php

use App\Models\Outstation;
use App\Services\BlogService;
use App\Services\OutstationService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * Add or edit one outstation. Its Masses are not here: they are set on the Mass
 * schedule, where each recurring or special Mass picks its church.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?Outstation $outstation = null;

    public function mount(): void
    {
        $this->loadEditor('parish.outstations', $this->outstation);

        kSetSiteTitle('parish', 'outstations', $this->outstation ? 'edit' : 'new');
    }

    protected function editorModel(): string
    {
        return Outstation::class;
    }

    protected function editorSubject(): string
    {
        return 'outstation';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.outstations', 'create' => 'admin.parish.outstations.create', 'edit' => 'admin.parish.outstations.edit'];
    }

    protected function editorDefaults(): array
    {
        return [
            'name' => '', 'address' => '', 'in_charge' => '', 'phone' => '', 'description' => '',
            'image' => null, 'map_embed' => '', 'flow_order' => 1, 'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
            'in_charge' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:10000'],
            'image' => ['nullable', 'string', 'max:500'],
            'map_embed' => ['nullable', 'string', 'max:1000'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
    }

    /**
     * The slug is made once, so a renamed outstation keeps its address. The
     * description is editor HTML, cleaned the way a post body is.
     */
    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = app(OutstationService::class)->slugFor($record);
        $record->description = filled($record->description) ? app(BlogService::class)->sanitize($record->description) : null;
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ $outstation ? __('Edit outstation') : __('Add outstation') }}</flux:heading>
        <flux:button :href="route('admin.parish.outstations')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to outstations') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.name" :label="__('Name')" class="sm:col-span-2" :placeholder="__('e.g. St Joseph\'s Chapel')" />
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" />
            </div>
            <flux:input wire:model="form.address" :label="__('Address')" :placeholder="__('e.g. Beside the village square')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.in_charge" :label="__('In charge (optional)')" :placeholder="__('e.g. Catechist Paul Eze')" />
                <flux:input wire:model="form.phone" type="tel" :label="__('Phone (optional)')" :placeholder="__('e.g. 0803 000 0000')" />
            </div>
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" :label="__('Picture')" />
            <x-form.rich-text wire:model="form.description" name="form.description" :label="__('About')" :placeholder="__('A short history and anything a visitor should know')" />
            <flux:textarea wire:model="form.map_embed" rows="2" :label="__('Google Maps embed (optional)')" :placeholder="__('e.g. https://www.google.com/maps/embed?pb=…')" :description:trailing="__('Paste the embed link or the whole iframe from Google Maps → Share → Embed a map.')" />
            <flux:switch wire:model="form.status" :label="__('Published')" />
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$outstation ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save outstation') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
</div>
