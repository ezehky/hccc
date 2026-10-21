<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\OfficeHourGroupEnum;
use App\Models\OfficeClosure;
use App\Models\OfficeHour;
use App\Models\OfficeService;
use App\Services\ActivityLogService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Office services, opening hours and closures.
 *
 * Three kinds of hours, kept apart on purpose: the parish office's reception
 * hours, the catechist office's hours, and each bookable service's own
 * availability. Appointment slots are only ever cut from the last.
 */
new class extends Component
{
    use WithRecordEditor;

    public string $hourGroup = 'parish-office';

    public ?int $hourService = null;

    public int $hourWeekday = 1;

    public string $hourOpens = '09:00';

    public string $hourCloses = '13:00';

    public string $closedOn = '';

    public ?int $closedService = null;

    public string $closedNote = '';

    public function mount(): void
    {
        kSetSiteTitle('office', 'services');
        $this->setPageGate('office.services');
    }

    #[Computed]
    public function services(): Collection
    {
        return OfficeService::query()->with('hours')->inFlowOrder()->get();
    }

    #[Computed]
    public function hours(): Collection
    {
        return OfficeHour::query()->with('service:id,name')->inWeekOrder()->get()->groupBy(fn (OfficeHour $hour) => $hour->office_hour_group->value.':'.($hour->office_service_id ?? ''));
    }

    #[Computed]
    public function closures(): Collection
    {
        return OfficeClosure::query()->with('service:id,name')->whereDate('closed_on', '>=', today())->orderBy('closed_on')->get();
    }

    protected function editorModel(): string
    {
        return OfficeService::class;
    }

    protected function editorSubject(): string
    {
        return 'office service';
    }

    protected function editorDefaults(): array
    {
        return ['name' => '', 'description' => '', 'provider_name' => '', 'duration_minutes' => 30, 'buffer_minutes' => 0, 'horizon_days' => 30, 'requires_approval' => true, 'flow_order' => 1, 'status' => false];
    }

    protected function editorRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'provider_name' => ['nullable', 'string', 'max:190'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'horizon_days' => ['required', 'integer', 'min:1', 'max:180'],
            'requires_approval' => ['boolean'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->name).'-'.substr(md5(uniqid()), 0, 4);
    }

    protected function afterEditorChange(): void
    {
        unset($this->services);
    }

    public function addHours(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->validate([
            'hourGroup' => ['required', Rule::enum(OfficeHourGroupEnum::class)],
            'hourService' => [Rule::requiredIf($this->hourGroup === 'service'), 'nullable', Rule::exists(OfficeService::class, 'id')],
            'hourWeekday' => ['required', 'integer', 'between:0,6'],
            'hourOpens' => ['required', 'date_format:H:i'],
            'hourCloses' => ['required', 'date_format:H:i', 'after:hourOpens'],
        ], [], ['hourService' => 'service', 'hourCloses' => 'closing time', 'hourOpens' => 'opening time']);

        $hour = OfficeHour::query()->create([
            'office_hour_group' => $this->hourGroup,
            'office_service_id' => $this->hourGroup === 'service' ? $this->hourService : null,
            'weekday' => $this->hourWeekday,
            'opens_at' => $this->hourOpens,
            'closes_at' => $this->hourCloses,
        ]);

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::CREATE, " office hours: {$hour->office_hour_group->label()} ".kWeekdayName($hour->weekday)." {$hour->opens_at}-{$hour->closes_at}", model: $hour);

        unset($this->hours, $this->services);

        return $this->respondSuccess(__('Hours added.'));
    }

    public function removeHours(int $id): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $hour = OfficeHour::query()->findOrFail($id);
        $hour->delete();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::DELETE, ' office hours: '.kWeekdayName($hour->weekday)." {$hour->opens_at}-{$hour->closes_at}");

        unset($this->hours, $this->services);

        return $this->respondSuccess(__('Removed.'));
    }

    public function addClosure(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->validate(['closedOn' => ['required', 'date', 'after_or_equal:today'], 'closedNote' => ['nullable', 'string', 'max:190']], [], ['closedOn' => 'date']);

        OfficeClosure::query()->create(['office_service_id' => $this->closedService ?: null, 'closed_on' => $this->closedOn, 'note' => $this->closedNote ?: null]);

        $this->reset('closedOn', 'closedNote', 'closedService');
        unset($this->closures);

        return $this->respondSuccess(__('Closure added.'));
    }
};
?>

<div class="space-y-6">
    <div class="grid gap-6 xl:grid-cols-2">
        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Bookable services') }}</flux:heading>
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" size="sm" variant="primary" icon="plus" wire:click="create">{{ __('Add') }}</x-dashboard.gate.button>
            </div>
            @forelse ($this->services as $service)
                <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10" wire:key="service-{{ $service->id }}">
                    <div>
                        <p class="font-medium">{{ $service->name }} <span class="text-slate-500">· {{ $service->duration_minutes }} {{ __('min') }}</span></p>
                        <p class="text-xs text-slate-500">{{ $service->provider_name }} · {{ $service->requires_approval ? __('Needs confirmation') : __('Confirmed on booking') }} · {{ trans_choice(':count window|:count windows', $service->hours->count()) }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-parish.status :enum="$service->status" />
                        <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $service->id }})" />
                    </div>
                </div>
            @empty
                <flux:text>{{ __('No services yet. Add one per priest or office desk people book time with.') }}</flux:text>
            @endforelse
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg" class="font-heading font-bold">{{ __('Opening hours') }}</flux:heading>
            <form wire:submit="addHours" class="grid gap-3 sm:grid-cols-6">
                <flux:select wire:model.live="hourGroup" class="sm:col-span-2">
                    @foreach (OfficeHourGroupEnum::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                @if ($hourGroup === 'service')
                    <flux:select wire:model="hourService" class="sm:col-span-2">
                        <flux:select.option value="">{{ __('Service…') }}</flux:select.option>
                        @foreach ($this->services as $service)<flux:select.option :value="$service->id">{{ $service->name }}</flux:select.option>@endforeach
                    </flux:select>
                @endif
                <flux:select wire:model="hourWeekday">
                    @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)<flux:select.option :value="$weekday">{{ kWeekdayName($weekday, short: true) }}</flux:select.option>@endforeach
                </flux:select>
                <flux:input type="time" wire:model="hourOpens" />
                <flux:input type="time" wire:model="hourCloses" />
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="submit" icon="plus">{{ __('Add') }}</x-dashboard.gate.button>
            </form>
            <flux:error name="hourCloses" /><flux:error name="hourService" />

            @forelse ($this->hours as $key => $rows)
                <div>
                    <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase">{{ $rows->first()->office_hour_group->label() }}@if ($rows->first()->service) · {{ $rows->first()->service->name }}@endif</p>
                    <ul class="mt-1 flex flex-wrap gap-2">
                        @foreach ($rows as $hour)
                            <li class="flex items-center gap-1 rounded-md bg-slate-100 px-2 py-1 text-sm dark:bg-white/10">{{ kWeekdayName($hour->weekday, short: true) }} {{ kParishTime($hour->opens_at) }}–{{ kParishTime($hour->closes_at) }}<button type="button" wire:click="removeHours({{ $hour->id }})" class="text-slate-400 hover:text-red-600" aria-label="{{ __('Remove') }}">&times;</button></li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <flux:text>{{ __('No hours published yet.') }}</flux:text>
            @endforelse
        </flux:card>
    </div>

    <flux:card class="space-y-4">
        <flux:heading size="lg" class="font-heading font-bold">{{ __('Closures') }}</flux:heading>
        <form wire:submit="addClosure" class="grid gap-3 sm:grid-cols-4">
            <flux:input type="date" wire:model="closedOn" />
            <flux:select wire:model="closedService">
                <flux:select.option value="">{{ __('Every service') }}</flux:select.option>
                @foreach ($this->services as $service)<flux:select.option :value="$service->id">{{ $service->name }}</flux:select.option>@endforeach
            </flux:select>
            <flux:input wire:model="closedNote" :placeholder="__('Note (optional)')" />
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="submit">{{ __('Close that day') }}</x-dashboard.gate.button>
        </form>
        <ul class="text-sm">
            @forelse ($this->closures as $closure)
                <li>{{ $closure->closed_on->format('D j M Y') }} · {{ $closure->service?->name ?? __('Every service') }} @if ($closure->note)· {{ $closure->note }}@endif</li>
            @empty
                <li class="text-slate-500">{{ __('No upcoming closures.') }}</li>
            @endforelse
        </ul>
    </flux:card>

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit service') : __('Add service') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.name" :label="__('Name')" badge="required" :placeholder="__('e.g. Baptism registration')" />
                <flux:input wire:model="form.provider_name" :label="__('Who is seen (public)')" :placeholder="__('e.g. Parish Secretary')" />
            </div>
            <flux:input wire:model="form.description" :label="__('Description')" :placeholder="__('What the appointment is for')" />
            <div class="grid gap-4 sm:grid-cols-4">
                <x-form.number-field wire:model.number="form.duration_minutes" :label="__('Minutes')" />
                <x-form.number-field wire:model.number="form.buffer_minutes" :label="__('Buffer')" />
                <x-form.number-field wire:model.number="form.horizon_days" :label="__('Days ahead')" />
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" />
            </div>
            <flux:switch wire:model="form.requires_approval" :label="__('The office confirms each request')" />
            <flux:switch wire:model="form.status" :label="__('Taking bookings')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
