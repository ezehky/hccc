<?php

use App\Enums\GateAccessEnum;
use App\Enums\TransactionGroupEnum;
use App\Enums\TransactionViaEnum;
use App\Models\HarvestYear;
use App\Models\Project;
use App\Models\Society;
use App\Models\User;
use App\Models\Zone;
use App\Services\ParishPaymentService;
use App\Traits\WithGateProps;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Record money received at the office - tithes, donations, levies, project
 * gifts - split across as many purposes as the payer asked.
 *
 * Its own page rather than a modal on the ledger: the payer, the method and
 * a list of shares are too long for one. The payer is found on the register
 * where they are a parishioner, so the payment lands on their account and
 * their receipts; a visitor is entered by name alone.
 *
 * A Mass offering is never entered here - it belongs to a booking, and is
 * recorded from Mass bookings so the intention exists with it.
 */
new class extends Component
{
    use WithGateProps;

    public ?int $payerId = null;

    /** @var array<string, mixed> */
    public array $entry = [];

    /** @var array<int, array<string, mixed>> */
    public array $shares = [];

    public function mount(): void
    {
        kSetSiteTitle('finance', 'ledger', 'record payment');
        $this->setPageGate('finance.ledger', GateAccessEnum::CREATE);

        $this->entry = ['payer_name' => '', 'payer_email' => '', 'payer_phone' => '', 'method' => TransactionViaEnum::CASH->value, 'amount' => null, 'received_at' => kParishNow()->toDateString(), 'reference' => '', 'verify' => true];
        $this->shares = [$this->blankShare()];
    }

    #[Computed]
    public function options(): array
    {
        return [
            'societies' => Society::query()->orderBy('name')->get(['id', 'name']),
            'zones' => Zone::query()->inFlowOrder()->get(['id', 'name']),
            'years' => HarvestYear::query()->orderByDesc('year')->get(['id', 'year']),
            'projects' => Project::query()->orderBy('title')->get(['id', 'title']),
        ];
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
     * A parishioner found on the register: their name and contacts are taken
     * from the account, and the payment is theirs.
     */
    #[On('personPicked')]
    public function whenPersonPicked(int $id, string $slot): void
    {
        if ($slot !== 'payer') {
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
        if ($slot === 'payer') {
            $this->reset('payerId');
            $this->entry = [...$this->entry, 'payer_name' => '', 'payer_email' => '', 'payer_phone' => ''];
        }
    }

    public function addShare(): void
    {
        $this->shares[] = $this->blankShare();
    }

    public function removeShare(int $index): void
    {
        unset($this->shares[$index]);
        $this->shares = array_values($this->shares);
    }

    public function save()
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->validate([
            'entry.payer_name' => ['required', 'string', 'max:190'],
            'entry.payer_email' => ['nullable', 'email'],
            'entry.payer_phone' => ['nullable', 'string', 'max:40'],
            'entry.method' => ['required', Rule::in(array_map(fn ($case) => $case->value, TransactionViaEnum::manualMethods()))],
            'entry.amount' => ['required', 'numeric', 'min:0.01'],
            'entry.received_at' => ['required', 'date', 'before_or_equal:'.kParishNow()->toDateString()],
            'entry.reference' => ['nullable', 'string', 'max:120'],
            'shares' => ['required', 'array', 'min:1'],
            'shares.*.group' => ['required', Rule::in(array_map(fn ($case) => $case->value, TransactionGroupEnum::parishPurposes()))],
            'shares.*.amount' => ['required', 'numeric', 'min:0.01'],
        ], [], ['entry.payer_name' => 'payer', 'entry.amount' => 'amount', 'entry.received_at' => 'date received', 'shares.*.group' => 'purpose', 'shares.*.amount' => 'share']);

        $this->respondError(__('Enter Mass offerings from Mass bookings, so the intention is recorded with them.'), collect($this->shares)->contains('group', TransactionGroupEnum::MASS_OFFERING->value));

        $allocations = collect($this->shares)->map(fn ($share) => [
            'group' => TransactionGroupEnum::from($share['group']),
            'amount' => (float) $share['amount'],
            'allocatable' => match ($share['group']) {
                'project' => filled($share['project_id'] ?? null) ? Project::query()->find($share['project_id']) : null,
                'harvest-levy' => filled($share['harvest_year_id'] ?? null) ? HarvestYear::query()->find($share['harvest_year_id']) : null,
                default => null,
            },
            'harvest_year_id' => $share['group'] === 'harvest-levy' ? ($share['harvest_year_id'] ?: null) : null,
            'society_id' => $share['society_id'] ?: null,
            'zone_id' => $share['zone_id'] ?: null,
        ])->all();

        $verify = (bool) $this->entry['verify'] && $this->canVerify;

        // The payment belongs to the account found on the register. A staff
        // account is never the owner of a parish receipt.
        $owner = $this->payer?->isUser() ? $this->payer : null;

        $result = app(ParishPaymentService::class)->recordManual(
            ['name' => $this->entry['payer_name'], 'email' => $this->entry['payer_email'] ?: null, 'phone' => $this->entry['payer_phone'] ?: null],
            TransactionViaEnum::from($this->entry['method']),
            (float) $this->entry['amount'],
            $allocations,
            auth()->user(),
            $verify,
            $this->entry['received_at'],
            $this->entry['reference'] ?: null,
            $owner,
        );

        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        $this->respondSuccess($verify ? __('Payment recorded and receipted.') : __('Payment recorded; it waits for verification.'));

        return $this->redirectRoute('admin.finance.ledger', navigate: true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function blankShare(): array
    {
        return ['group' => TransactionGroupEnum::DONATION->value, 'amount' => null, 'project_id' => null, 'harvest_year_id' => null, 'society_id' => null, 'zone_id' => null];
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ __('Record a payment received') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Tithes, donations, levies and project gifts received at the office. Shares must add up exactly to the amount received.') }}</flux:text>
        </div>
        <flux:button :href="route('admin.finance.ledger')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to the ledger') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Who paid') }}</flux:heading>
            <livewire:livewire.person-picker slot="payer" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="entry.payer_name" :label="__('Payer')" badge="required" :readonly="(bool) $payerId" :placeholder="__('Full name, for a visitor not on the register')" />
                <flux:input type="email" wire:model="entry.payer_email" :label="__('Email')" :readonly="(bool) $payerId" :placeholder="__('name@example.com')" />
                <flux:input wire:model="entry.payer_phone" :label="__('Phone')" :readonly="(bool) $payerId" :placeholder="__('e.g. 0803 000 0000')" />
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('The payment') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-4">
                <flux:select wire:model="entry.method" :label="__('Method')">
                    @foreach (TransactionViaEnum::manualMethods() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <x-form.money-field wire:model="entry.amount" :label="__('Amount')" />
                <flux:input type="date" wire:model="entry.received_at" :max="kParishNow()->toDateString()" :label="__('Received on')" />
                <flux:input wire:model="entry.reference" :label="__('Reference')" :placeholder="__('Slip, teller or POS reference')" />
            </div>
        </flux:card>

        <flux:card class="space-y-3">
            <div class="flex items-center justify-between"><flux:heading size="lg">{{ __('What it is for') }}</flux:heading><flux:button size="sm" type="button" icon="plus" wire:click="addShare">{{ __('Split') }}</flux:button></div>
            @foreach ($shares as $index => $share)
                <div class="grid gap-3 sm:grid-cols-6" wire:key="share-{{ $index }}">
                    <flux:select wire:model.live="shares.{{ $index }}.group" class="sm:col-span-2" :aria-label="__('Purpose')">
                        @foreach (TransactionGroupEnum::parishPurposes() as $case)
                            @continue($case->isMassOffering())
                            <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <x-form.money-field wire:model="shares.{{ $index }}.amount" />
                    @if (($share['group'] ?? '') === 'project')
                        <flux:select wire:model="shares.{{ $index }}.project_id" class="sm:col-span-2" :aria-label="__('Project')">
                            <flux:select.option value="">{{ __('Project…') }}</flux:select.option>
                            @foreach ($this->options['projects'] as $item)<flux:select.option :value="$item->id">{{ $item->title }}</flux:select.option>@endforeach
                        </flux:select>
                    @elseif (($share['group'] ?? '') === 'harvest-levy')
                        <flux:select wire:model="shares.{{ $index }}.harvest_year_id" :aria-label="__('Harvest year')">
                            <flux:select.option value="">{{ __('Year…') }}</flux:select.option>
                            @foreach ($this->options['years'] as $item)<flux:select.option :value="$item->id">{{ $item->year }}</flux:select.option>@endforeach
                        </flux:select>
                        <flux:select wire:model="shares.{{ $index }}.society_id" :aria-label="__('Society')">
                            <flux:select.option value="">{{ __('Society…') }}</flux:select.option>
                            @foreach ($this->options['societies'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                        </flux:select>
                    @else
                        <span class="sm:col-span-2"></span>
                    @endif
                    <div class="flex items-center justify-end">
                        @if (count($shares) > 1)<flux:button size="sm" variant="ghost" icon="x-mark" type="button" wire:click="removeShare({{ $index }})" :aria-label="__('Remove share')" />@endif
                    </div>
                </div>
            @endforeach
        </flux:card>

        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            @if ($this->canVerify)
                <flux:switch wire:model="entry.verify" :label="__('I have confirmed this money was received')" :description="__('Leave off to have another member of staff verify it.')" />
            @else
                <span></span>
            @endif
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" type="submit" variant="primary">{{ __('Record payment') }}</x-dashboard.gate.button>
        </div>
    </form>
</div>
