<?php

use App\Enums\SocietyGroupEnum;
use App\Models\Society;
use App\Services\OutstationService;
use App\Services\SocietyService;
use App\Services\ZoneService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Add or edit one society's directory entry - what the public page says about
 * it. The roll and the executive are not here: they are on the society's own
 * members screen, see pages::shared.society.
 *
 * Opened on a zone's society it is the zone's profile page: the category is
 * fixed, the name is the zone's public name, and saving copies the name and
 * status back onto the zone. A zone is only ever made from the Zones list.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?Society $society = null;

    public function mount(): void
    {
        // An outstation's community is edited as the outstation, which keeps
        // its name and status in step.
        abort_if((bool) $this->society?->isOutstation(), 404);

        $isZone = (bool) $this->society?->isZone();

        $this->loadEditor($isZone ? 'societies.zones' : 'societies.societies-list', $this->society);

        kSetSiteTitle('societies', $isZone ? 'zones' : 'societies-list', $this->society ? 'edit' : 'new');
    }

    public function isZone(): bool
    {
        return (bool) $this->society?->isZone();
    }

    /**
     * Empty for a parish with no outstations, and then no church picker shows.
     */
    #[Computed]
    public function outstations(): Collection
    {
        return app(OutstationService::class)->all();
    }

    #[Computed]
    public function parishChurch(): string
    {
        return app(OutstationService::class)->parishChurchLabel();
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
            'outstation_id' => null,
        ];
    }

    protected function editorRules(): array
    {
        return app(SocietyService::class)->formRules(zone: $this->isZone());
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $service = app(SocietyService::class);

        // A zone belongs to the parish as a whole.
        if ($record instanceof Society && $record->isZone()) {
            $record->outstation_id = null;
        }

        $record->slug = $service->slugFor($record);
        $record->description = $service->descriptionHtml($record->description);
    }

    protected function editorAfterSave(Model $record, bool $creating): void
    {
        if ($record instanceof Society && $record->isZone()) {
            app(ZoneService::class)->syncZoneFrom($record->load('zone'));
        }
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        @if ($this->isZone())
            <div>
                <flux:heading level="1" size="xl">{{ __('Zone page') }}</flux:heading>
                <flux:text class="mt-1">{{ $society->zone?->name }}</flux:text>
            </div>
            <flux:button :href="route('admin.parish.zones')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to zones') }}</flux:button>
        @else
            <flux:heading level="1" size="xl">{{ $society ? __('Edit society') : __('Add society') }}</flux:heading>
            <flux:button :href="route('admin.parish.societies')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to societies') }}</flux:button>
        @endif
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ $this->isZone() ? __('The zone') : __('The society') }}</flux:heading>
            @if ($this->isZone())
                <flux:input wire:model="form.name" :label="__('Name shown on the site')" badge="required" :placeholder="__('e.g. St. Peter\'s')" :description:trailing="__('Type the zone number to show the number. The number itself is changed on the Zones list.')" />
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.name" :label="__('Name')" badge="required" :placeholder="__('e.g. Catholic Women Organisation')" />
                    <flux:select wire:model="form.society_group" :label="__('Category')">
                        @foreach (SocietyGroupEnum::selectable() as $case)
                            <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                @if ($this->outstations->isNotEmpty())
                    <flux:select wire:model="form.outstation_id" :label="__('Church')" :description:trailing="__('Where this society meets. Choose the outstation for a branch that meets there.')">
                        <flux:select.option value="">{{ $this->parishChurch }}</flux:select.option>
                        @foreach ($this->outstations as $outstation)
                            <flux:select.option :value="$outstation->id">{{ $outstation->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
            @endif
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
            <x-dashboard.gate.button :gate="$pageGate" :level="$society ? $gateModify : $gateCreate" type="submit" variant="primary">{{ $this->isZone() ? __('Save zone') : __('Save society') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
</div>
