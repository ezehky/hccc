<?php

use App\Enums\GateAccessEnum;
use App\Enums\StatusMassBooking;
use App\Enums\TransactionViaEnum;
use App\Enums\UserTypeEnum;
use App\Models\IntentionType;
use App\Models\MassBooking;
use App\Models\User;
use App\Services\MassBookingService;
use App\Services\MassScheduleService;
use App\Traits\WithGateProps;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mass bookings for the catechist office: the list, approvals, cancellations,
 * linking a walk-in booking to an account, and entering a booking for somebody
 * who paid at the office.
 *
 * Office entry is the only way cash reaches a booking. It is verified on entry
 * only when the person entering it also holds transfer-verification access;
 * otherwise it waits for a second member of staff, which is the parish policy
 * a single collector cannot get round.
 */
new class extends Component
{
    use WithGateProps, WithPagination;

    #[Url]
    public string $status = '';

    #[Url]
    public string $search = '';

    // Office entry
    /** @var array<string, mixed> */
    public array $entry = [];

    /** @var array<int, string> */
    public array $entryOccurrences = [];

    public string $entryDate = '';

    public ?int $actionId = null;

    public string $actionNote = '';

    public string $linkEmail = '';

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

    #[Computed]
    public function types(): Collection
    {
        return IntentionType::query()->inFlowOrder()->get();
    }

    #[Computed]
    public function dayMasses(): Collection
    {
        return $this->entryDate ? app(MassScheduleService::class)->forDate($this->entryDate)->filter(fn ($mass) => $mass->status->isScheduled()) : collect();
    }

    #[Computed]
    public function canVerify(): bool
    {
        return kGate('finance.transfers', GateAccessEnum::MODIFY);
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
    // OFFICE ENTRY

    public function newEntry(): void
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->resetValidation();
        $this->entry = [
            'payer_name' => '', 'payer_phone' => '', 'payer_email' => '', 'intention_type_id' => $this->types->first()?->id,
            'intention' => '', 'private_note' => '', 'method' => TransactionViaEnum::CASH->value, 'received' => null,
            'received_at' => kParishNow()->toDateString(), 'reference' => '', 'verify' => $this->canVerify,
        ];
        $this->entryOccurrences = [];
        $this->entryDate = kParishNow()->toDateString();

        Flux::modal('entryModal')->show();
    }

    public function addOccurrence(int $id): void
    {
        $this->entryOccurrences = array_values(array_unique([...$this->entryOccurrences, (string) $id]));
    }

    public function removeOccurrence(int $id): void
    {
        $this->entryOccurrences = array_values(array_diff($this->entryOccurrences, [(string) $id]));
    }

    #[Computed]
    public function chosenOccurrences(): Collection
    {
        return \App\Models\MassOccurrence::query()->whereKey($this->entryOccurrences)->chronological()->get();
    }

    public function saveEntry(): bool
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->validate([
            'entry.payer_name' => ['required', 'string', 'max:190'],
            'entry.payer_phone' => ['nullable', 'string', 'max:40'],
            'entry.payer_email' => ['nullable', 'email', 'max:190'],
            'entry.intention_type_id' => ['required', Rule::exists(IntentionType::class, 'id')],
            'entry.intention' => ['required', 'string', 'max:500'],
            'entry.method' => ['required', Rule::in(array_map(fn ($case) => $case->value, TransactionViaEnum::manualMethods()))],
            'entry.received' => ['nullable', 'numeric', 'min:0'],
            'entry.received_at' => ['required', 'date', 'before_or_equal:today'],
            'entry.reference' => ['nullable', 'string', 'max:120'],
            'entryOccurrences' => ['required', 'array', 'min:1'],
        ], [], ['entry.payer_name' => 'payer', 'entry.intention' => 'intention', 'entryOccurrences' => 'Mass', 'entry.received' => 'amount received']);

        // Self-verification needs verification access; without it the entry
        // waits for somebody who has it.
        $verify = (bool) $this->entry['verify'] && $this->canVerify;

        $owner = filled($this->entry['payer_email'])
            ? User::query()->where('email', $this->entry['payer_email'])->where('user_type', UserTypeEnum::USER)->first()
            : null;

        $result = app(MassBookingService::class)->staffEntry(
            auth()->user(),
            ['name' => $this->entry['payer_name'], 'email' => $this->entry['payer_email'] ?: null, 'phone' => $this->entry['payer_phone'] ?: null],
            IntentionType::query()->findOrFail($this->entry['intention_type_id']),
            array_map('intval', $this->entryOccurrences),
            $this->entry['intention'],
            $this->entry['private_note'] ?: null,
            TransactionViaEnum::from($this->entry['method']),
            (float) ($this->entry['received'] ?? 0),
            $verify,
            $this->entry['received_at'],
            $this->entry['reference'] ?: null,
            $owner,
        );

        $this->respondError(\is_string($result) ? $result : '', \is_string($result));

        Flux::modal('entryModal')->close();
        unset($this->bookings);

        return $this->respondSuccess($verify
            ? __('Booking :ref entered and payment verified. Receipt issued.', ['ref' => $result->reference])
            : __('Booking :ref entered. The payment waits for verification by finance.', ['ref' => $result->reference]));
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
        $this->reset('linkEmail');
        Flux::modal('linkModal')->show();
    }

    public function link(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);
        $this->validate(['linkEmail' => ['required', 'email']], [], ['linkEmail' => 'email']);

        $user = User::query()->where('email', $this->linkEmail)->where('user_type', UserTypeEnum::USER)->first();
        $this->respondError(__('No member account uses that email.'), ! $user, field: 'linkEmail');

        app(MassBookingService::class)->linkToUser(MassBooking::query()->findOrFail($this->actionId), $user);

        Flux::modal('linkModal')->close();
        unset($this->bookings);

        return $this->respondSuccess(__('Booking linked to :email.', ['email' => $user->email]));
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
        <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="newEntry">{{ __('Office entry') }}</x-dashboard.gate.button>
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

    <flux:modal name="entryModal" class="md:w-3xl">
        <form wire:submit="saveEntry" class="space-y-4">
            <flux:heading size="lg">{{ __('Office entry') }}</flux:heading>
            <flux:text>{{ __('For somebody who booked and paid at the office. Enter what was actually received.') }}</flux:text>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="entry.payer_name" :label="__('Offered by')" badge="required" :placeholder="__('Name of the person offering')" />
                <flux:input wire:model="entry.payer_phone" :label="__('Phone')" :placeholder="__('e.g. 0803 000 0000')" />
                <flux:input type="email" wire:model="entry.payer_email" :label="__('Email (links to their account)')" :placeholder="__('name@example.com')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:select wire:model="entry.intention_type_id" :label="__('Type')">
                    @foreach ($this->types as $type)<flux:select.option :value="$type->id">{{ $type->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:input wire:model="entry.intention" :label="__('Intention wording')" badge="required" class="sm:col-span-2" :placeholder="__('e.g. Repose of the soul of …')" />
            </div>
            <flux:input wire:model="entry.private_note" :label="__('Private note')" :placeholder="__('Seen only by staff')" />

            <div class="rounded-xl border border-slate-200 p-4 dark:border-white/10">
                <div class="flex flex-wrap items-end gap-3">
                    <flux:input type="date" wire:model.live="entryDate" :label="__('Add Masses on')" class="max-w-xs" />
                    <div class="flex flex-wrap gap-2">
                        @forelse ($this->dayMasses as $mass)
                            <flux:button size="sm" type="button" icon="plus" wire:click="addOccurrence({{ $mass->id }})">{{ $mass->timeLabel() }}</flux:button>
                        @empty
                            <span class="text-sm text-slate-500">{{ __('No Mass that day.') }}</span>
                        @endforelse
                    </div>
                </div>
                <ul class="mt-3 space-y-1 text-sm">
                    @foreach ($this->chosenOccurrences as $occurrence)
                        <li class="flex items-center justify-between">{{ $occurrence->label() }} <flux:button size="xs" variant="ghost" icon="x-mark" type="button" wire:click="removeOccurrence({{ $occurrence->id }})" /></li>
                    @endforeach
                </ul>
                <flux:error name="entryOccurrences" />
            </div>

            <div class="grid gap-4 sm:grid-cols-4">
                <flux:select wire:model="entry.method" :label="__('Paid by')">
                    @foreach (TransactionViaEnum::manualMethods() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <x-form.money-field wire:model="entry.received" :label="__('Amount received')" />
                <flux:input type="date" wire:model="entry.received_at" :label="__('Received on')" />
                <flux:input wire:model="entry.reference" :label="__('Slip / POS ref')" :placeholder="__('Slip or POS reference')" />
            </div>
            @if ($this->canVerify)
                <flux:switch wire:model="entry.verify" :label="__('I have counted / confirmed this money')" :description="__('Verifies the payment and issues the receipt now.')" />
            @else
                <flux:callout icon="information-circle" class="text-sm">{{ __('The payment will wait for verification by a member of staff with finance access.') }}</flux:callout>
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Enter booking') }}</flux:button>
            </div>
        </form>
    </flux:modal>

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
            <flux:input type="email" wire:model="linkEmail" :label="__('Member email')" :placeholder="__('member@example.com')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Link') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
