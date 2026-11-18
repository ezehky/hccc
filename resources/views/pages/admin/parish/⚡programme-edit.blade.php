<?php

use App\Enums\ProgrammeGroupEnum;
use App\Enums\ProgrammeRepeatEnum;
use App\Models\ParishProgramme;
use App\Services\OutstationService;
use App\Services\ParishProgrammeService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Add or edit one programme: what it is, how it recurs, when and where.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?ParishProgramme $programme = null;

    public function mount(): void
    {
        $this->loadEditor('parish.programmes', $this->programme);

        // The checkboxes speak strings.
        $this->form['weekdays'] = array_map('strval', (array) ($this->form['weekdays'] ?? []));

        kSetSiteTitle('parish', 'programmes', $this->programme ? 'edit' : 'new');
    }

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
        return ParishProgramme::class;
    }

    protected function editorSubject(): string
    {
        return 'programme';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.programmes', 'create' => 'admin.parish.programmes.create', 'edit' => 'admin.parish.programmes.edit'];
    }

    protected function editorDefaults(): array
    {
        return [
            'title' => '', 'programme_group' => ProgrammeGroupEnum::CATECHISM->value, 'programme_repeat' => ProgrammeRepeatEnum::WEEKLY->value,
            'weekdays' => [], 'month_week' => null, 'month_weekday' => null, 'start_time' => '', 'end_time' => '', 'time_note' => '',
            'outstation_id' => null, 'venue' => '', 'audience' => '', 'note' => '', 'online_url' => '', 'flow_order' => 0, 'status' => true,
        ];
    }

    protected function editorRules(): array
    {
        return app(ParishProgrammeService::class)->formRules();
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        app(ParishProgrammeService::class)->tidy($record);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ $programme ? __('Edit programme') : __('Add programme') }}</flux:heading>
        <flux:button :href="route('admin.parish.programmes')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to programmes') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('What') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.title" :label="__('Title')" badge="required" class="sm:col-span-2" :placeholder="__('e.g. Infant Baptism Class with Parents & Godparents')" />
                <flux:select wire:model="form.programme_group" :label="__('Section')">
                    @foreach (ProgrammeGroupEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ __($case->label()) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.audience" :label="__('For (optional)')" :placeholder="__('e.g. Teens, or Parents & godparents')" />
                <flux:input wire:model="form.note" :label="__('Note (optional)')" :placeholder="__('e.g. Bring your baptismal certificate')" />
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('When') }}</flux:heading>
            <flux:radio.group wire:model.live="form.programme_repeat" variant="segmented" class="w-fit max-w-full">
                @foreach (ProgrammeRepeatEnum::cases() as $case)
                    <flux:radio :value="$case->value" :label="__($case->label())" />
                @endforeach
            </flux:radio.group>

            @if (($form['programme_repeat'] ?? '') === ProgrammeRepeatEnum::WEEKLY->value)
                <flux:checkbox.group wire:model="form.weekdays" :label="__('On')" variant="buttons" class="flex flex-wrap gap-2">
                    @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                        <flux:checkbox :value="(string) $weekday" :label="kWeekdayName($weekday, short: true)" />
                    @endforeach
                </flux:checkbox.group>
            @elseif (($form['programme_repeat'] ?? '') === ProgrammeRepeatEnum::MONTHLY->value)
                <div class="grid gap-4 sm:grid-cols-2 sm:max-w-md">
                    <flux:select wire:model="form.month_week" :label="__('Every')">
                        <flux:select.option value="">{{ __('Choose') }}</flux:select.option>
                        @foreach (ProgrammeRepeatEnum::monthWeeks() as $value => $label)
                            <flux:select.option :value="$value">{{ __($label) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="form.month_weekday" :label="__('Day of the month')">
                        <flux:select.option value="">{{ __('Choose') }}</flux:select.option>
                        @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                            <flux:select.option :value="$weekday">{{ kWeekdayName($weekday) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            @endif

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input type="time" wire:model="form.start_time" :label="__('From (optional)')" />
                <flux:input type="time" wire:model="form.end_time" :label="__('Until (optional)')" />
                <flux:input wire:model="form.time_note" :label="__('Or, in words')" :placeholder="__('e.g. After the morning Mass')" />
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('Where') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                @if ($this->outstations->isNotEmpty())
                    <flux:select wire:model="form.outstation_id" :label="__('Church')">
                        <flux:select.option value="">{{ $this->parishChurch }}</flux:select.option>
                        @foreach ($this->outstations as $outstation)
                            <flux:select.option :value="$outstation->id">{{ $outstation->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                <flux:input wire:model="form.venue" :label="__('Room or venue (optional)')" :placeholder="__('e.g. Parish Office Complex')" />
            </div>
            <flux:input wire:model="form.online_url" type="url" :label="__('Join online (optional)')" placeholder="https://" :description:trailing="__('A Zoom or YouTube link shows as a Join online button.')" />
        </flux:card>

        <flux:card class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" :description:trailing="__('Lower numbers are listed first in their section.')" />
                <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Published')" /></div>
            </div>
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$programme ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save programme') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>
</div>
