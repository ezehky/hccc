<?php

use App\Enums\StatusMassBooking;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Url]
    public string $status = '';

    public function mount(): void
    {
        kSetSiteTitle('mass-bookings');
    }

    #[Computed]
    public function bookings()
    {
        return auth()->user()->massBookings()
            ->when($this->status !== '', fn ($query) => $query->where('status', (int) $this->status))
            ->with(['intentionType', 'transaction', 'items.occurrence'])
            ->withCount('items')
            ->newestFirst()
            ->paginate(15);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="w-full max-w-xs">
            <flux:select wire:model.live="status" :label="__('Status')">
                <flux:select.option value="">{{ __('All bookings') }}</flux:select.option>
                @foreach (StatusMassBooking::cases() as $case)
                    <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:button :href="route('mass.book')" variant="primary" icon="plus" wire:navigate>{{ __('Book a Mass') }}</flux:button>
    </div>

    <flux:card>
        @if ($this->bookings->isEmpty())
            <x-parish.empty icon="book-open" :title="__('No bookings yet')" class="border-none bg-transparent">
                {{ __('Bookings made at the catechist office appear here once they are linked to your account.') }}
            </x-parish.empty>
        @else
            <flux:table :paginate="$this->bookings">
                <flux:table.columns>
                    <flux:table.column>{{ __('Reference') }}</flux:table.column>
                    <flux:table.column>{{ __('Intention') }}</flux:table.column>
                    <flux:table.column>{{ __('Masses') }}</flux:table.column>
                    <flux:table.column>{{ __('Booking') }}</flux:table.column>
                    <flux:table.column>{{ __('Payment') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->bookings as $booking)
                        <flux:table.row wire:key="booking-{{ $booking->id }}">
                            <flux:table.cell><a href="{{ route('user.mass-booking', $booking) }}" wire:navigate class="font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $booking->reference }}</a></flux:table.cell>
                            <flux:table.cell class="max-w-xs truncate">{{ $booking->intention }}</flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ $booking->items_count }}</flux:table.cell>
                            <flux:table.cell><x-parish.status :enum="$booking->status" /></flux:table.cell>
                            <flux:table.cell>
                                @if ($booking->amount <= 0)
                                    <span class="text-sm text-slate-500">{{ __('No offering') }}</span>
                                @elseif ($booking->transaction)
                                    <flux:badge size="sm" :color="$booking->transaction->status->color()">{{ $booking->transaction->status->isConfirmed() ? __('Payment verified') : $booking->transaction->status->label() }}</flux:badge>
                                @else
                                    <span class="text-sm text-slate-500">{{ __('Not paid') }}</span>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </flux:card>
</div>
