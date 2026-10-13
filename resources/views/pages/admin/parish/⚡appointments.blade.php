<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusAppointment;
use App\Models\Appointment;
use App\Services\ActivityLogService;
use App\Services\AppointmentService;
use App\Traits\WithGateProps;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Appointment requests and the diary. The private reason is shown here, to the
 * office, and nowhere else.
 */
new class extends Component
{
    use WithGateProps, WithPagination;

    #[Url]
    public string $status = '2';

    #[Url]
    public string $when = 'upcoming';

    public function mount(): void
    {
        kSetSiteTitle('office', 'appointments');
        $this->setPageGate('office.appointments');
    }

    #[Computed]
    public function appointments()
    {
        return Appointment::query()
            ->with('service:id,name', 'user:id,name,email')
            ->when($this->status !== '', fn ($query) => $query->where('status', (int) $this->status))
            ->when($this->when === 'upcoming', fn ($query) => $query->where('starts_at', '>=', now()->startOfDay())->orderBy('starts_at'), fn ($query) => $query->orderByDesc('starts_at'))
            ->paginate(25);
    }

    public function setStatus(int $id, int $status): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $appointment = Appointment::query()->findOrFail($id);
        $case = StatusAppointment::from($status);

        app(AppointmentService::class)->setStatus($appointment, $case, auth()->user());

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::UPDATE, " appointment {$appointment->reference}: {$case->label(true)}", model: $appointment);

        unset($this->appointments);

        return $this->respondSuccess(__('Appointment :status.', ['status' => $case->label(true)]));
    }

    public function updated(): void
    {
        $this->resetPage();
    }
};
?>

<div class="space-y-6">
    <div class="grid gap-3 sm:max-w-xl sm:grid-cols-2">
        <flux:select wire:model.live="status">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            @foreach (StatusAppointment::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
        </flux:select>
        <flux:select wire:model.live="when">
            <flux:select.option value="upcoming">{{ __('Upcoming') }}</flux:select.option>
            <flux:select.option value="all">{{ __('All, newest first') }}</flux:select.option>
        </flux:select>
    </div>

    <flux:card>
        <flux:table :paginate="$this->appointments">
            <flux:table.columns>
                <flux:table.column>{{ __('When') }}</flux:table.column>
                <flux:table.column>{{ __('Service') }}</flux:table.column>
                <flux:table.column>{{ __('Who') }}</flux:table.column>
                <flux:table.column>{{ __('Reason (private)') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->appointments as $appointment)
                    <flux:table.row wire:key="appointment-{{ $appointment->id }}">
                        <flux:table.cell class="whitespace-nowrap">{{ $appointment->starts_at->setTimezone(kParishTimezone())->format('D j M, g:i a') }}</flux:table.cell>
                        <flux:table.cell>{{ $appointment->service->name }}</flux:table.cell>
                        <flux:table.cell class="text-sm">{{ $appointment->user?->name }}<span class="block text-xs text-slate-500">{{ $appointment->contact_phone ?? $appointment->user?->email }}</span></flux:table.cell>
                        <flux:table.cell class="max-w-xs text-sm">{{ $appointment->reason ?? '—' }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$appointment->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    @if ($appointment->status->isPending())
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="check" wire:click="setStatus({{ $appointment->id }}, 1)">{{ __('Confirm') }}</x-dashboard.gate.menu-item>
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="x-mark" wire:click="setStatus({{ $appointment->id }}, 3)">{{ __('Decline') }}</x-dashboard.gate.menu-item>
                                    @endif
                                    @if ($appointment->status->isConfirmed())
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="check-badge" wire:click="setStatus({{ $appointment->id }}, 4)">{{ __('Mark completed') }}</x-dashboard.gate.menu-item>
                                    @endif
                                    @if ($appointment->status->holdsSlot())
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="trash" variant="danger" wire:click="setStatus({{ $appointment->id }}, 0)">{{ __('Cancel') }}</x-dashboard.gate.menu-item>
                                    @endif
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="6" class="text-center text-slate-500">{{ __('No appointments match.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>
