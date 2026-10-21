<?php

use App\Enums\GateAccessEnum;
use App\Enums\StatusMassBooking;
use App\Enums\UserTypeEnum;
use App\Models\MassBooking;
use App\Models\User;
use App\Services\MassBookingService;
use App\Traits\WithGateProps;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mass bookings for the catechist office: the list, approvals, cancellations
 * and linking a walk-in booking to an account. A booking for somebody who paid
 * at the office is entered on its own page - see mass-booking-entry.
 */
new class extends Component
{
    use WithGateProps, WithPagination;

    #[Url]
    public string $status = '';

    #[Url]
    public string $search = '';

    public ?int $actionId = null;

    public string $actionNote = '';

    public ?int $linkUserId = null;

    public function mount(): void
    {
        kSetSiteTitle('mass', 'bookings');
        $this->setPageGate('mass.bookings');
    }

    #[Computed]
    public function bookings()
    {
        return MassBooking::query()
            ->when($this->status !== '', fn ($query) => $query->where('status', (int) $this->status))
            ->when($this->search, fn ($query) => $query->where(fn ($inner) => $inner
                ->where('reference', 'like', "%{$this->search}%")
                ->orWhere('payer_name', 'like', "%{$this->search}%")
                ->orWhere('intention', 'like', "%{$this->search}%")))
            ->with(['intentionType', 'transaction', 'items.occurrence'])
            ->newestFirst()
            ->paginate(20);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // ACTIONS

    public function approve(int $id): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $reason = app(MassBookingService::class)->approve(MassBooking::query()->findOrFail($id), auth()->user());
        $this->respondError($reason ?? '', $reason !== null);

        unset($this->bookings);

        return $this->respondSuccess(__('Mass booking confirmed.'));
    }

    public function startCancel(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->actionId = $id;
        $this->reset('actionNote');
        Flux::modal('cancelModal')->show();
    }

    public function cancel(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);
        $this->validate(['actionNote' => ['required', 'string', 'max:255']], [], ['actionNote' => 'reason']);

        app(MassBookingService::class)->cancel(MassBooking::query()->findOrFail($this->actionId), $this->actionNote, auth()->user());

        Flux::modal('cancelModal')->close();
        unset($this->bookings);

        return $this->respondSuccess(__('Booking cancelled. Any payment is untouched — record a refund separately if one is due.'));
    }

    public function startLink(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->actionId = $id;
        $this->reset('linkUserId');
        Flux::modal('linkModal')->show();
    }

    #[On('personPicked')]
    public function whenPersonPicked(int $id, string $slot): void
    {
        if ($slot === 'link') {
            $this->linkUserId = $id;
        }
    }

    /**
     * Link a walk-in booking to the parishioner it was for, found on the
     * register by phone, email or member number - not by an email alone, which
     * a child or an elderly parishioner may not have.
     */
    public function link(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);
        $this->validate(['linkUserId' => ['required', 'integer']], ['linkUserId.required' => __('Find the person first.')]);

        $user = User::query()->whereKey($this->linkUserId)->where('user_type', UserTypeEnum::USER)->first();
        $this->respondError(__('Only a member account can hold a booking.'), ! $user, field: 'linkUserId');

        app(MassBookingService::class)->linkToUser(MassBooking::query()->findOrFail($this->actionId), $user);

        Flux::modal('linkModal')->close();
        unset($this->bookings);

        return $this->respondSuccess(__('Booking linked to :name.', ['name' => $user->name]));
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div class="grid gap-3 sm:grid-cols-2 lg:w-2/3">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Reference, name or intention')" />
            <flux:select wire:model.live="status">
                <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
                @foreach (StatusMassBooking::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
            </flux:select>
        </div>
        <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" :href="route('admin.mass.bookings.create')" wire:navigate>{{ __('Office entry') }}</x-dashboard.gate.button>
    </div>

    <flux:card>
        <flux:table :paginate="$this->bookings">
            <flux:table.columns>
                <flux:table.column>{{ __('Reference') }}</flux:table.column>
                <flux:table.column>{{ __('Offered by') }}</flux:table.column>
                <flux:table.column>{{ __('Intention') }}</flux:table.column>
                <flux:table.column>{{ __('Masses') }}</flux:table.column>
                <flux:table.column>{{ __('Booking') }}</flux:table.column>
                <flux:table.column>{{ __('Payment') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->bookings as $booking)
                    <flux:table.row wire:key="booking-{{ $booking->id }}">
                        <flux:table.cell class="font-medium tabular-nums">{{ $booking->reference }}@if (! $booking->user_id)<span class="block text-xs text-slate-500">{{ __('Walk-in') }}</span>@endif</flux:table.cell>
                        <flux:table.cell>{{ $booking->payer_name }}</flux:table.cell>
                        <flux:table.cell class="max-w-xs"><span class="text-xs text-slate-500">{{ $booking->intentionType->name }}</span><span class="block truncate">{{ $booking->intention }}</span>@if ($booking->review_note)<span class="block text-xs text-amber-700">{{ $booking->review_note }}</span>@endif</flux:table.cell>
                        <flux:table.cell class="text-sm">{{ $booking->items->count() }} · {{ $booking->items->sortBy('occurrence.starts_at')->first()?->occurrence->mass_date->format('j M') }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$booking->status" /></flux:table.cell>
                        <flux:table.cell>
                            @if ($booking->amount <= 0)
                                <span class="text-xs text-slate-500">{{ __('None') }}</span>
                            @elseif ($booking->transaction)
                                <flux:badge size="sm" :color="$booking->transaction->status->color()">{{ $booking->transaction->status->isConfirmed() ? __('Verified') : $booking->transaction->status->label() }}</flux:badge>
                                <span class="block text-xs text-slate-500">{{ $booking->transaction->via->label() }}</span>
                            @else
                                <span class="text-xs text-slate-500">{{ __('Unpaid') }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    @if ($booking->status->isAwaitingReview())
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="check" wire:click="approve({{ $booking->id }})">{{ __('Approve') }}</x-dashboard.gate.menu-item>
                                    @endif
                                    @if (! $booking->user_id)
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="link" wire:click="startLink({{ $booking->id }})">{{ __('Link to account') }}</x-dashboard.gate.menu-item>
                                    @endif
                                    @if ($booking->status->isActive())
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="x-mark" variant="danger" wire:click="startCancel({{ $booking->id }})">{{ __('Cancel booking') }}</x-dashboard.gate.menu-item>
                                    @endif
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="7" class="text-center text-slate-500">{{ __('No bookings.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="cancelModal" class="modal-md">
        <form wire:submit="cancel" class="space-y-4">
            <flux:heading size="lg">{{ __('Cancel booking') }}</flux:heading>
            <flux:text>{{ __('The Masses are released. Money already received is not refunded automatically.') }}</flux:text>
            <flux:textarea wire:model="actionNote" :label="__('Reason')" rows="2" :placeholder="__('Why this is being done')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Keep it') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Cancel booking') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="linkModal" class="modal-md">
        <form wire:submit="link" class="space-y-4">
            <flux:heading size="lg">{{ __('Link to a member account') }}</flux:heading>
            <livewire:livewire.person-picker slot="link" wire:key="link-picker-{{ $actionId }}" />
            <flux:error name="linkUserId" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Link') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
