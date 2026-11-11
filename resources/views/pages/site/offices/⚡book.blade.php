<?php

use App\Models\OfficeService;
use App\Services\AppointmentService;
use App\Traits\WithFormResponseMessage;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Book an office appointment. Only real free slots, cut from the service's own
 * hours, are offered; the slot is claimed in the database on submit, so two
 * people choosing the same time cannot both get it.
 */
new #[Layout('layouts::site')] class extends Component
{
    use WithFormResponseMessage;

    public ?int $office_service_id = null;

    public string $date = '';

    public string $time = '';

    public string $reason = '';

    public string $phone = '';

    public function mount(): void
    {
        kSetSiteTitle('sacraments', 'book-appointment');

        $this->date = kParishNow()->addDay()->toDateString();
        $this->phone = (string) (auth()->user()?->phone_number ?? '');
    }

    #[Computed]
    public function services(): Collection
    {
        return OfficeService::query()->active()->inFlowOrder()->get();
    }

    #[Computed]
    public function service(): ?OfficeService
    {
        return $this->services->firstWhere('id', $this->office_service_id);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function slots(): array
    {
        return $this->service && $this->date ? app(AppointmentService::class)->freeSlots($this->service, $this->date) : [];
    }

    public function updated(string $property): void
    {
        if (\in_array($property, ['office_service_id', 'date'], true)) {
            $this->time = '';
        }
    }

    protected function rules(): array
    {
        return [
            'office_service_id' => ['required', Rule::in($this->services->pluck('id')->all())],
            'date' => ['required', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:40'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['office_service_id' => 'service'];
    }

    public function book(): mixed
    {
        if (! auth()->check()) {
            session()->put('url.intended', route('appointments.book'));

            return $this->redirectRoute('login', navigate: true);
        }

        $this->validate();

        $result = app(AppointmentService::class)->book(auth()->user(), $this->service, $this->date, $this->time, $this->reason ?: null, $this->phone ?: null);

        if (\is_string($result)) {
            unset($this->slots);
            $this->time = '';

            return $this->respondError($result, true, field: 'time');
        }

        session()->flash('status', $result->status->isPending()
            ? __('Appointment requested. The office will confirm it — you can follow it under Appointments.')
            : __('Appointment confirmed.'));

        return $this->redirectRoute('user.appointments', navigate: true);
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Offices')" :title="__('Book an appointment')" :crumbs="[__('Parish office') => route('parish-office')]">
        {{ __('Choose who you need to see and a free time. Your reason is private to the office.') }}
        @auth
            <x-slot:actions>
                <flux:button :href="route('user.appointments')" icon="calendar-days" wire:navigate>{{ __('My appointments') }}</flux:button>
            </x-slot:actions>
        @endauth
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
        @if ($this->services->isEmpty())
            <x-parish.empty icon="calendar-days" :title="__('Online appointments are not open yet')">{{ __('Please contact the parish office during office hours.') }}</x-parish.empty>
        @else
            <form wire:submit="book" class="space-y-6 rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                <flux:radio.group wire:model.live="office_service_id" :label="__('Who would you like to see?')" variant="cards" class="grid gap-3 sm:grid-cols-2">
                    @foreach ($this->services as $service)
                        <flux:radio :value="$service->id" :label="$service->name" :description="trim(($service->provider_name ? $service->provider_name.' · ' : '').$service->duration_minutes.' '.__('minutes'))" />
                    @endforeach
                </flux:radio.group>

                @if ($this->service)
                    <flux:input type="date" wire:model.live="date" :label="__('Date')" :min="kParishNow()->toDateString()" class="max-w-xs" />

                    <div>
                        <flux:label>{{ __('Free times') }}</flux:label>
                        <div wire:loading.delay wire:target="date, office_service_id" class="mt-2 text-sm text-slate-500">{{ __('Checking availability…') }}</div>
                        @if ($this->slots)
                            <flux:radio.group wire:model="time" variant="buttons" class="mt-2 flex flex-wrap gap-2">
                                @foreach ($this->slots as $slot)
                                    <flux:radio :value="$slot" :label="kParishTime($slot)" />
                                @endforeach
                            </flux:radio.group>
                        @else
                            <p class="mt-2 text-sm text-slate-500">{{ __('No free times on this date. Try another day.') }}</p>
                        @endif
                        <flux:error name="time" />
                    </div>

                    <flux:textarea wire:model="reason" :label="__('Reason (optional, private)')" rows="2" :description="__('A few words are enough. Seen only by the office.')" :placeholder="__('e.g. Baptism registration for my child')" />
                    <flux:input wire:model="phone" :label="__('Phone number for the office')" :placeholder="__('e.g. 0803 000 0000')" />
                @endif

                <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-white/5">
                    <flux:button type="submit" variant="primary" icon="calendar-days" wire:loading.attr="disabled">
                        @guest {{ __('Sign in to book') }} @else {{ $this->service?->requires_approval ? __('Request appointment') : __('Confirm appointment') }} @endguest
                    </flux:button>
                </div>
            </form>
        @endif
    </div>
</div>
