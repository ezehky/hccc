<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\PaymentVendorEnum;
use App\Enums\StatusDefault;
use App\Enums\TransactionGroupEnum;
use App\Models\PaymentSubaccount;
use App\Rules\EmailRule;
use App\Services\ActivityLogService;
use App\Services\Payment\PaymentSubaccountService;
use App\Traits\WithGateProps;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Add or change one split account. Created or changed on the provider first;
 * the row is saved only once the provider accepts it, and the provider names
 * the account holder, so a wrong account number shows up before any money
 * moves. A split account stays on the provider it was made on - moving one is
 * a new split account.
 */
new class extends Component
{
    use WithGateProps;

    public ?PaymentSubaccount $subaccount = null;

    /** "parish", "society:3" or "harvest:2". */
    public string $holder = 'parish';

    /** A TransactionGroupEnum value, or '' for everything the holder collects. */
    public string $purpose = '';

    public string $vendor = '';

    public string $business_name = '';

    public string $description = '';

    public string $bank_code = '';

    public string $account_number = '';

    public string $contact_email = '';

    public string $contact_phone = '';

    public $platform_percentage = 0;

    public bool $active = true;

    public function mount(): void
    {
        $this->setPageGate('finance.subaccounts', $this->subaccount ? GateAccessEnum::MODIFY : GateAccessEnum::CREATE);
        kSetSiteTitle('finance', 'subaccounts', $this->subaccount ? 'edit' : 'new');

        if (! $this->subaccount) {
            $this->vendor = (string) $this->firstConfiguredVendor;

            return;
        }

        $service = app(PaymentSubaccountService::class);
        $record = $this->subaccount;

        $this->holder = $service->holderKey($record->owner);
        $this->purpose = (string) $record->purpose?->value;
        $this->vendor = $record->vendor->value;
        $this->business_name = $record->business_name;
        $this->description = (string) $record->description;
        $this->bank_code = $record->bank_code;
        $this->account_number = $record->account_number;
        $this->contact_email = (string) $record->contact_email;
        $this->contact_phone = (string) $record->contact_phone;
        $this->platform_percentage = (float) $record->platform_percentage;
        $this->active = $record->status->isActive();
    }

    /**
     * Bank codes are the vendor's own, so a bank picked for one vendor means
     * nothing to the next.
     */
    public function updatedVendor(): void
    {
        // The select is disabled on an edit; a request that changes it anyway
        // gets the account's own provider back.
        if ($this->subaccount) {
            $this->vendor = $this->subaccount->vendor->value;

            return;
        }

        $this->bank_code = '';
        $this->resetValidation(['vendor', 'bank_code']);
        unset($this->bankList, $this->banks, $this->bankError, $this->needsEmail, $this->needsPhone);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // READS

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function holders(): array
    {
        return app(PaymentSubaccountService::class)->holderOptions();
    }

    /**
     * @return array<int, TransactionGroupEnum>
     */
    #[Computed]
    public function purposes(): array
    {
        return app(PaymentSubaccountService::class)->purposes();
    }

    /**
     * Every provider a split account can be created on, and whether this
     * install has its keys. One without keys is shown but cannot be picked.
     *
     * @return array<int, array{vendor: PaymentVendorEnum, configured: bool}>
     */
    #[Computed]
    public function vendorOptions(): array
    {
        return collect(PaymentVendorEnum::subaccountVendors())
            ->map(fn (PaymentVendorEnum $vendor) => ['vendor' => $vendor, 'configured' => $vendor->isConfigured()])
            ->all();
    }

    #[Computed]
    public function firstConfiguredVendor(): ?string
    {
        return collect($this->vendorOptions)->firstWhere('configured', true)['vendor']->value ?? null;
    }

    /**
     * The vendor's banks for the picked provider. Empty until one is picked,
     * or when the vendor could not be asked - bankError then says why.
     *
     * @return array<int, array{code: string, name: string}>
     */
    #[Computed]
    public function banks(): array
    {
        return \is_array($this->bankList) ? $this->bankList : [];
    }

    #[Computed]
    public function bankError(): ?string
    {
        return \is_string($this->bankList) ? $this->bankList : null;
    }

    /**
     * @return string|array<int, array{code: string, name: string}>
     */
    #[Computed]
    public function bankList(): string|array
    {
        $vendor = PaymentVendorEnum::tryFrom($this->vendor);

        return $vendor ? app(PaymentSubaccountService::class)->banks($vendor) : [];
    }

    /**
     * What each provider insists on beyond the bank account.
     */
    #[Computed]
    public function needsEmail(): bool
    {
        return PaymentVendorEnum::tryFrom($this->vendor)?->isMonnify() ?? false;
    }

    #[Computed]
    public function needsPhone(): bool
    {
        return PaymentVendorEnum::tryFrom($this->vendor)?->isFlutterwave() ?? false;
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // SAVE

    protected function rules(): array
    {
        $vendors = collect($this->vendorOptions)
            ->filter(fn (array $row) => $row['configured'])
            ->map(fn (array $row) => $row['vendor']->value)
            ->all();

        return [
            'holder' => ['required', Rule::in(array_keys($this->holders))],
            // The parish's general giving is the main account; a parish split
            // has to say which collection it takes.
            'purpose' => [Rule::requiredIf(fn () => $this->holder === 'parish'), 'nullable', Rule::in(array_map(fn ($case) => $case->value, $this->purposes))],
            'vendor' => ['required', Rule::in($vendors)],
            'business_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:250'],
            'bank_code' => ['required', Rule::in(collect($this->banks)->pluck('code')->all())],
            'account_number' => ['required', 'digits_between:6,20'],
            // EmailRule is not an implicit rule, so Laravel never runs it on a
            // blank value - the presence check has to be its own rule.
            'contact_email' => [$this->needsEmail ? 'required' : 'nullable', new EmailRule(required: $this->needsEmail, max: 190)],
            'contact_phone' => [$this->needsPhone ? 'required' : 'nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'platform_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'active' => ['boolean'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'holder' => 'collection holder',
            'bank_code' => 'bank',
            'contact_email' => 'contact email',
            'contact_phone' => 'contact phone',
            'platform_percentage' => 'main account share',
        ];
    }

    public function save(): mixed
    {
        $isNew = $this->subaccount === null;

        $this->checkGate($isNew ? GateAccessEnum::CREATE : GateAccessEnum::MODIFY);

        $subaccount = $this->subaccount ?? new PaymentSubaccount(['added_by' => auth()->id()]);

        if (! $isNew) {
            $this->vendor = $subaccount->vendor->value;
        }

        $this->validate();

        $service = app(PaymentSubaccountService::class);

        $subaccount->owner()->associate($service->holderFromKey($this->holder));
        $subaccount->purpose = TransactionGroupEnum::tryFrom($this->purpose);
        $subaccount->vendor = PaymentVendorEnum::from($this->vendor);
        $subaccount->business_name = trim($this->business_name);
        $subaccount->description = $this->description ?: null;
        $subaccount->bank_code = $this->bank_code;
        $subaccount->bank_name = collect($this->banks)->firstWhere('code', $this->bank_code)['name'] ?? $subaccount->bank_name;
        $subaccount->account_number = $this->account_number;
        $subaccount->contact_email = $this->contact_email ?: null;
        $subaccount->contact_phone = $this->contact_phone ?: null;
        $subaccount->platform_percentage = round((float) $this->platform_percentage, 2);
        $subaccount->status = $this->active ? StatusDefault::ACTIVE : StatusDefault::INACTIVE;

        $activity = app(ActivityLogService::class);
        $affected = $isNew ? null : $activity->affectedColumns($subaccount);

        $result = $service->save($subaccount);

        $this->respondError($result, \is_string($result));

        $activity->logActivity(
            $isNew ? ActivityActionEnum::CREATE : ActivityActionEnum::UPDATE,
            " split account: {$result->label()} for ".$service->holderLabel($result->owner).' - '.$result->purposeLabel(),
            $affected,
            model: $result,
        );

        $this->respondSuccess($isNew ? "Split account created on {$result->vendor->label()}." : 'Split account updated.', flash: true);

        return $this->redirectRoute('admin.finance.subaccounts', navigate: true);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ $subaccount ? __('Edit split account') : __('New split account') }}</flux:heading>
        <flux:button :href="route('admin.finance.subaccounts')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to split accounts') }}</flux:button>
    </div>

    @unless ($this->firstConfiguredVendor)
        <flux:callout color="sky" icon="information-circle">
            <flux:callout.text>{{ __('No provider that splits payments has its keys set, so a split account cannot be created yet.') }}</flux:callout.text>
        </flux:callout>
    @endunless

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Collection') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Which payments are shared with this account. A society’s or harvest year’s split with no purpose takes everything it collects; the parish’s takes one purpose - the catechist’s office’s Mass offerings, say.') }}</flux:text>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="holder" :label="__('Held by')" badge="required">
                    @foreach ($this->holders as $key => $label)
                        <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model="purpose" :label="__('Purpose')" :badge="$holder === 'parish' ? 'required' : null">
                    <flux:select.option value="">{{ $holder === 'parish' ? __('Pick a purpose') : __('Everything it collects') }}</flux:select.option>
                    @foreach ($this->purposes as $case)
                        <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Payee') }}</flux:heading>

            <flux:select wire:model.live="vendor" :label="__('Provider')" badge="required" :disabled="(bool) $subaccount" :description="$subaccount ? __('A split account stays on the provider it was made on.') : __('Only providers that can split a payment are listed. Card payments for this collection are then offered through this provider only.')">
                @foreach ($this->vendorOptions as $row)
                    <flux:select.option value="{{ $row['vendor']->value }}" :disabled="! $row['configured']">
                        {{ $row['vendor']->label() }}{{ $row['configured'] ? '' : ' - '.__('keys not set') }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="business_name" :label="__('Business name')" badge="required" :placeholder="__('e.g. Catholic Women Organisation')" />
            <flux:input wire:model="description" :label="__('Description')" :placeholder="__('e.g. Dues and levies collected by the CWO')" />
        </flux:card>

        <flux:card class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Bank account') }}</flux:heading>
                <flux:text class="mt-1">{{ __('The provider checks the account and names its holder when it accepts it.') }}</flux:text>
            </div>

            @if ($this->bankError)
                <flux:callout color="red" icon="exclamation-triangle">
                    <flux:callout.text>{{ __('The bank list could not be fetched: :reason', ['reason' => $this->bankError]) }}</flux:callout.text>
                </flux:callout>
            @endif

            <div wire:key="banks-{{ $vendor }}" class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="bank_code" :label="__('Bank')" badge="required" :placeholder="__('Pick a bank')">
                    @foreach ($this->banks as $bank)
                        <flux:select.option value="{{ $bank['code'] }}">{{ $bank['name'] }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="account_number" :label="__('Account number')" badge="required" :placeholder="__('e.g. 0123456789')" inputmode="numeric" />
            </div>

            @if ($subaccount?->account_name)
                <flux:text>{{ __('Named by the provider: :name', ['name' => $subaccount->account_name]) }}</flux:text>
            @endif
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Split') }}</flux:heading>

            <flux:input
                wire:model="platform_percentage"
                type="number"
                step="0.01"
                min="0"
                max="100"
                :label="__('Main account share')"
                badge="required"
                :placeholder="__('e.g. 0')"
                suffix="%"
                :description="__('What the parish’s main account keeps of each payment. The split account is paid the rest - 0 sends it everything. The provider’s own fee comes out of the main account’s share.')"
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="contact_email" type="email" :label="$this->needsEmail ? __('Contact email') : __('Contact email (optional)')" :badge="$this->needsEmail ? 'required' : null" :placeholder="__('e.g. treasurer@example.com')" />
                <flux:input wire:model="contact_phone" type="tel" :label="$this->needsPhone ? __('Contact phone') : __('Contact phone (optional)')" :badge="$this->needsPhone ? 'required' : null" :placeholder="__('e.g. +234 803 000 0000')" />
            </div>

            <flux:switch wire:model="active" :label="__('Can be paid')" :description="__('Switched off, card payments for this collection go wholly to the main account again. Payments already split with it are untouched.')" />
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$subaccount ? $gateModify : $gateCreate" type="submit" variant="primary">
                {{ $subaccount ? __('Save split account') : __('Create split account') }}
            </x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>
</div>
