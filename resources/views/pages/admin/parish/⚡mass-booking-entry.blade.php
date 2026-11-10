<?php

use App\Enums\GateAccessEnum;
use App\Enums\TransactionViaEnum;
use App\Models\IntentionType;
use App\Models\MassOccurrence;
use App\Models\User;
use App\Services\MassBookingService;
use App\Traits\WithGateProps;
use App\Traits\WithMassPicker;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Enter a Mass booking for somebody who booked and paid at the office.
 *
 * Its own page rather than a modal: the offerer, the intention, the Masses and
 * the money are too long for one. Office entry is the only way cash reaches a
 * booking. It is verified on entry only when the person entering it also holds
 * transfer-verification access; otherwise it waits for a second member of
 * staff, which is the parish policy a single collector cannot get round.
 */
new class extends Component
{
    use WithGateProps, WithMassPicker;

    public ?int $payerId = null;

    /** @var array<string, mixed> */
    public array $entry = [];

    /** @var array<int, string> */
    public array $entryOccurrences = [];

    public function mount(): void
    {
        kSetSiteTitle('mass', 'bookings', 'office entry');
        $this->setPageGate('mass.bookings', GateAccessEnum::CREATE);

        $this->entry = [
            'payer_name' => '', 'payer_phone' => '', 'payer_email' => '', 'intention_type_id' => $this->types->first()?->id,
            'intention' => '', 'private_note' => '', 'method' => TransactionViaEnum::CASH->value, 'received' => null,
            'received_at' => kParishNow()->toDateString(), 'reference' => '', 'verify' => $this->canVerify,
        ];
        $this->initMassPicker(kParishNow()->toDateString());
    }

    #[Computed]
    public function types(): Collection
    {
        return IntentionType::query()->inFlowOrder()->get();
    }

    /**
     * The scheduled Masses the search finds that are not in the booking yet.
     */
    #[Computed]
    public function foundMasses(): Collection
    {
        return $this->matchingMasses()
            ->filter(fn (MassOccurrence $mass) => $mass->status->isScheduled() && ! \in_array((string) $mass->id, $this->entryOccurrences, true))
            ->values();
    }

    #[Computed]
    public function chosenOccurrences(): Collection
    {
        return MassOccurrence::query()->whereKey($this->entryOccurrences)->chronological()->get();
    }

    #[Computed]
    public function canVerify(): bool
    {
        return kGate('finance.transfers', GateAccessEnum::MODIFY);
    }

    #[Computed]
    public function payer(): ?User
    {
        return $this->payerId ? User::query()->find($this->payerId) : null;
    }

    /**
     * A parishioner found on the register: the booking is theirs, and shows on
     * their own Mass bookings with its receipt.
     */
    #[On('personPicked')]
    public function whenPersonPicked(int $id, string $slot): void
    {
        if ($slot !== 'offerer') {
            return;
        }

        $this->payerId = $id;
        unset($this->payer);

        $this->entry['payer_name'] = $this->payer->name;
        $this->entry['payer_email'] = (string) $this->payer->email;
        $this->entry['payer_phone'] = (string) $this->payer->phoneInternational();
    }

    #[On('personCleared')]
    public function whenPersonCleared(string $slot): void
    {
        if ($slot === 'offerer') {
            $this->reset('payerId');
            $this->entry = [...$this->entry, 'payer_name' => '', 'payer_email' => '', 'payer_phone' => ''];
        }
    }

    public function addOccurrence(int $id): void
    {
        $this->entryOccurrences = array_values(array_unique([...$this->entryOccurrences, (string) $id]));
        unset($this->chosenOccurrences, $this->foundMasses);
    }

    /**
     * Every Mass the search found, in one click. Ones already added stay once.
     */
    public function addFound(): void
    {
        $this->entryOccurrences = array_values(array_unique([
            ...$this->entryOccurrences,
            ...$this->foundMasses->map(fn (MassOccurrence $mass) => (string) $mass->id)->all(),
        ]));
        unset($this->chosenOccurrences, $this->foundMasses);
    }

    public function clearOccurrences(): void
    {
        $this->entryOccurrences = [];
        unset($this->chosenOccurrences, $this->foundMasses);
    }

    public function removeOccurrence(int $id): void
    {
        $this->entryOccurrences = array_values(array_diff($this->entryOccurrences, [(string) $id]));
        unset($this->chosenOccurrences, $this->foundMasses);
    }

    public function save()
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
            'entry.received_at' => ['required', 'date', 'before_or_equal:'.kParishNow()->toDateString()],
            'entry.reference' => ['nullable', 'string', 'max:120'],
            'entryOccurrences' => ['required', 'array', 'min:1'],
        ], [], ['entry.payer_name' => 'payer', 'entry.intention' => 'intention', 'entryOccurrences' => 'Mass', 'entry.received' => 'amount received', 'entry.received_at' => 'date received']);

        // Self-verification needs verification access; without it the entry
        // waits for somebody who has it.
        $verify = (bool) $this->entry['verify'] && $this->canVerify;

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
            $this->payer?->isUser() ? $this->payer : null,
        );

        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        $this->respondSuccess($verify
            ? __('Booking :ref entered and payment verified. Receipt issued.', ['ref' => $result->reference])
            : __('Booking :ref entered. The payment waits for verification by finance.', ['ref' => $result->reference]));

        return $this->redirectRoute('admin.mass.bookings', navigate: true);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ __('Office entry') }}</flux:heading>
            <flux:text class="mt-1">{{ __('For somebody who booked and paid at the office. Enter what was actually received.') }}</flux:text>
        </div>
        <flux:button :href="route('admin.mass.bookings')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to Mass bookings') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Offered by') }}</flux:heading>
            <livewire:livewire.person-picker slot="offerer" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="entry.payer_name" :label="__('Name')" badge="required" :readonly="(bool) $payerId" :placeholder="__('Name of the person offering, if not on the register')" />
                <flux:input wire:model="entry.payer_phone" :label="__('Phone')" :readonly="(bool) $payerId" :placeholder="__('e.g. 0803 000 0000')" />
                <flux:input type="email" wire:model="entry.payer_email" :label="__('Email')" :readonly="(bool) $payerId" :placeholder="__('name@example.com')" />
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('The intention') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:select wire:model="entry.intention_type_id" :label="__('Type')">
                    @foreach ($this->types as $type)<flux:select.option :value="$type->id">{{ $type->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:input wire:model="entry.intention" :label="__('Intention wording')" badge="required" class="sm:col-span-2" :placeholder="__('e.g. Repose of the soul of …')" />
            </div>
            <flux:input wire:model="entry.private_note" :label="__('Private note')" :placeholder="__('Seen only by staff')" />
        </flux:card>

        <flux:card class="space-y-3">
            <flux:heading size="lg">{{ __('The Masses') }}</flux:heading>
            @include('components.parish._mass-picker')

            <div>
                <div class="mb-2 flex items-center justify-between gap-3">
                    <flux:text class="font-medium">{{ __('Masses found') }}</flux:text>
                    @if ($this->foundMasses->isNotEmpty())
                        <flux:button size="sm" type="button" icon="plus" wire:click="addFound">{{ trans_choice('Add :count Mass|Add all :count Masses', $this->foundMasses->count()) }}</flux:button>
                    @endif
                </div>
                <div wire:loading.delay wire:target="mode, single_date, range_from, range_until, weekdays, times, time_mode, pickDays" class="text-sm text-slate-500">{{ __('Finding Masses…') }}</div>
                <div class="flex flex-wrap gap-2">
                    @forelse ($this->foundMasses as $mass)
                        <flux:button size="sm" type="button" icon="plus" wire:key="found-{{ $mass->id }}" wire:click="addOccurrence({{ $mass->id }})">
                            {{ $mode === 'single' ? $mass->timeLabel() : $mass->mass_date->format('D j M').' · '.$mass->timeLabel() }}
                        </flux:button>
                    @empty
                        <span class="text-sm text-slate-500">
                            {{ $mode !== 'single' && ! $weekdays ? __('Choose at least one day of the week.') : __('No other scheduled Mass matches.') }}
                        </span>
                    @endforelse
                </div>
            </div>

            @if ($this->chosenOccurrences->isNotEmpty())
                <div class="border-t border-slate-200 pt-3 dark:border-white/10">
                    <div class="mb-1 flex items-center justify-between gap-3">
                        <flux:text class="font-medium">{{ trans_choice(':count Mass in this booking|:count Masses in this booking', $this->chosenOccurrences->count()) }}</flux:text>
                        <flux:button size="xs" variant="ghost" type="button" wire:click="clearOccurrences">{{ __('Remove all') }}</flux:button>
                    </div>
                    <ul class="space-y-1 text-sm">
                        @foreach ($this->chosenOccurrences as $occurrence)
                            <li class="flex items-center justify-between" wire:key="chosen-{{ $occurrence->id }}">{{ $occurrence->label() }} <flux:button size="xs" variant="ghost" icon="x-mark" type="button" wire:click="removeOccurrence({{ $occurrence->id }})" :aria-label="__('Remove')" /></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <flux:error name="entryOccurrences" />
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('The offering') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-4">
                <flux:select wire:model="entry.method" :label="__('Paid by')">
                    @foreach (TransactionViaEnum::manualMethods() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <x-form.money-field wire:model="entry.received" :label="__('Amount received')" />
                <flux:input type="date" wire:model="entry.received_at" :max="kParishNow()->toDateString()" :label="__('Received on')" />
                <flux:input wire:model="entry.reference" :label="__('Slip / POS ref')" :placeholder="__('Slip or POS reference')" />
            </div>
            @if ($this->canVerify)
                <flux:switch wire:model="entry.verify" :label="__('I have counted / confirmed this money')" :description="__('Verifies the payment and issues the receipt now.')" />
            @else
                <flux:callout icon="information-circle" class="text-sm">{{ __('The payment will wait for verification by a member of staff with finance access.') }}</flux:callout>
            @endif
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" type="submit" variant="primary">{{ __('Enter booking') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>
</div>
