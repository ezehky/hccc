<?php

use App\Enums\StatusAppointment;
use App\Models\Appointment;
use App\Services\AppointmentService;
use App\Traits\WithFormResponseMessage;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    use WithFormResponseMessage;

    public function mount(): void
    {
        kSetSiteTitle('appointments');
    }

    #[Computed]
    public function appointments()
    {
        return auth()->user()->appointments()->with('service')->orderByDesc('starts_at')->paginate(15);
    }

    public function cancel(string $reference): bool
    {
        // Looked up through the signed-in account, so another person's reference
        // simply does not exist here.
        $appointment = auth()->user()->appointments()->where('reference', $reference)->firstOrFail();

        $this->respondError(__('This appointment can no longer be cancelled.'), ! $appointment->status->holdsSlot() || $appointment->starts_at->isPast());

        app(AppointmentService::class)->setStatus($appointment, StatusAppointment::CANCELLED);

        unset($this->appointments);

        return $this->respondSuccess(__('Appointment cancelled.'));
    }
};
?>

<div class="space-y-6">
    @session('status')
        <flux:callout variant="success" icon="check-circle">{{ $value }}</flux:callout>
    @endsession

    <div class="flex justify-end">
        <flux:button :href="route('appointments.book')" variant="primary" icon="plus" wire:navigate>{{ __('Book an appointment') }}</flux:button>
    </div>

    <flux:card>
        @if ($this->appointments->isEmpty())
            <x-parish.empty icon="calendar-days" :title="__('No appointments yet')" class="border-none bg-transparent" />
        @else
            <flux:table :paginate="$this->appointments">
                <flux:table.columns>
                    <flux:table.column>{{ __('When') }}</flux:table.column>
                    <flux:table.column>{{ __('With') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->appointments as $appointment)
                        <flux:table.row wire:key="appointment-{{ $appointment->id }}">
                            <flux:table.cell>{{ $appointment->starts_at->setTimezone(kParishTimezone())->format('D j M Y, g:i a') }}</flux:table.cell>
                            <flux:table.cell>{{ $appointment->service->name }}</flux:table.cell>
                            <flux:table.cell><x-parish.status :enum="$appointment->status" /></flux:table.cell>
                            <flux:table.cell class="text-right">
                                @if ($appointment->status->holdsSlot() && $appointment->starts_at->isFuture())
                                    <flux:button size="sm" variant="ghost" wire:click="cancel('{{ $appointment->reference }}')" wire:confirm="{{ __('Cancel this appointment?') }}">{{ __('Cancel') }}</flux:button>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </flux:card>
</div>
