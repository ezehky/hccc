<?php

use App\Services\MassBookingService;
use App\Traits\WithGateProps;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Today's intentions, by effective Mass time.
 *
 * Two views of the same list. The staff view shows status, payment and the
 * private note. The print sheet - what is read at Mass - shows only the type
 * and the public wording: no names beyond what the wording says, no contact
 * details, no payment, no evidence, no internal note.
 */
new class extends Component
{
    use WithGateProps;

    #[Url]
    public string $date = '';

    #[Url]
    public bool $print = false;

    public function mount(): void
    {
        kSetSiteTitle('mass', 'today');
        $this->setPageGate('mass.today');

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date)) {
            $this->date = kParishNow()->toDateString();
        }
    }

    #[Computed]
    public function masses(): Collection
    {
        return app(MassBookingService::class)->intentionsFor($this->date);
    }

    public function shiftDay(int $days): void
    {
        $this->date = CarbonImmutable::parse($this->date)->addDays($days)->toDateString();
        unset($this->masses);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <div class="flex items-center gap-2">
            <flux:button size="sm" icon="chevron-left" wire:click="shiftDay(-1)" :aria-label="__('Previous day')" />
            <flux:input type="date" size="sm" wire:model.live="date" class="w-44" />
            <flux:button size="sm" icon="chevron-right" wire:click="shiftDay(1)" :aria-label="__('Next day')" />
            <flux:button size="sm" variant="ghost" wire:click="$set('date', '{{ kParishNow()->toDateString() }}')">{{ __('Today') }}</flux:button>
        </div>
        <div class="flex gap-2">
            <flux:button size="sm" :variant="$print ? 'ghost' : 'primary'" wire:click="$set('print', false)">{{ __('Staff view') }}</flux:button>
            <flux:button size="sm" :variant="$print ? 'primary' : 'ghost'" wire:click="$set('print', true)">{{ __('Print sheet') }}</flux:button>
            @if ($print)
                <flux:button size="sm" icon="printer" x-on:click="window.print()">{{ __('Print') }}</flux:button>
            @endif
        </div>
    </div>

    <flux:heading size="xl" class="font-heading font-bold">{{ CarbonImmutable::parse($date)->format('l j F Y') }}</flux:heading>

    @forelse ($this->masses as $mass)
        @php($items = $print ? $mass->items->filter(fn ($item) => $item->status->isConfirmed()) : $mass->items)
        <flux:card class="space-y-3 print:break-inside-avoid print:border-0 print:p-0" wire:key="mass-{{ $mass->id }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading size="lg" class="font-heading font-bold">
                    {{ $mass->timeAndPlace() }} @if ($mass->title)· {{ $mass->title }}@endif
                </flux:heading>
                <div class="flex items-center gap-2">
                    @if ($mass->status->isCancelled())
                        <flux:badge color="red">{{ __('Cancelled') }}</flux:badge>
                    @elseif ($mass->isMoved())
                        <flux:badge color="amber">{{ __('Moved from :time', ['time' => kParishTime($mass->original_time)]) }}</flux:badge>
                    @endif
                    <flux:badge color="zinc">{{ trans_choice(':count intention|:count intentions', $items->count()) }}</flux:badge>
                </div>
            </div>

            @if ($items->isEmpty())
                <flux:text>{{ __('No intentions.') }}</flux:text>
            @elseif ($print)
                <ol class="list-decimal space-y-1 ps-5 text-[15px]">
                    @foreach ($items as $item)
                        <li><span class="text-slate-500">{{ $item->booking->intentionType->name }}:</span> {{ $item->booking->intention }}</li>
                    @endforeach
                </ol>
            @else
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Intention') }}</flux:table.column>
                        <flux:table.column>{{ __('Offered by') }}</flux:table.column>
                        <flux:table.column>{{ __('Booking') }}</flux:table.column>
                        <flux:table.column>{{ __('Payment') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($items as $item)
                            <flux:table.row wire:key="item-{{ $item->id }}">
                                <flux:table.cell>
                                    <span class="text-xs text-slate-500">{{ $item->booking->intentionType->name }}</span>
                                    <span class="block">{{ $item->booking->intention }}</span>
                                    @if ($item->booking->private_note)<span class="block text-xs text-amber-700 dark:text-amber-300">{{ __('Note:') }} {{ $item->booking->private_note }}</span>@endif
                                </flux:table.cell>
                                <flux:table.cell class="text-sm">{{ $item->booking->payer_name }}<span class="block text-xs text-slate-500">{{ $item->booking->reference }}</span></flux:table.cell>
                                <flux:table.cell><x-parish.status :enum="$item->status" /></flux:table.cell>
                                <flux:table.cell>
                                    @if ($item->booking->amount <= 0)
                                        <span class="text-xs text-slate-500">{{ __('No offering') }}</span>
                                    @elseif ($item->booking->transaction)
                                        <flux:badge size="sm" :color="$item->booking->transaction->status->color()">{{ $item->booking->transaction->status->isConfirmed() ? __('Verified') : $item->booking->transaction->status->label() }}</flux:badge>
                                    @else
                                        <span class="text-xs text-slate-500">{{ __('Unpaid') }}</span>
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </flux:card>
    @empty
        <x-parish.empty icon="calendar" :title="__('No Mass is scheduled on this date')" />
    @endforelse
</div>
