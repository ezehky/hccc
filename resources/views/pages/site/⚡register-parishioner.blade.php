<?php

use App\Models\Outstation;
use App\Models\Zone;
use App\Services\OutstationService;
use App\Services\ParishRegistrationService;
use App\Traits\WithCaptcha;
use App\Traits\WithFormResponseMessage;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Register with the parish. Not an account: the form files a registration that
 * waits for approval, and approving it is what makes the account. An outstation's
 * page links here with ?church= so the church is already chosen.
 */
new #[Layout('layouts::site')] class extends Component
{
    use WithCaptcha, WithFormResponseMessage;

    #[Url(as: 'church', except: '')]
    public string $churchSlug = '';

    public string $name = '';

    public string $email = '';

    public string $phone_number = '';

    public string $phone_dial_code = '';

    public string $phone_iso2 = '';

    public string $outstation_id = '';

    public string $zone_id = '';

    public string $address = '';

    public string $note = '';

    public bool $submitted = false;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'register');

        if ($this->churchSlug !== '') {
            $this->outstation_id = (string) ($this->outstations->firstWhere('slug', $this->churchSlug)?->id ?? '');
        }
    }

    /**
     * @return Collection<int, Outstation>
     */
    #[Computed]
    public function outstations(): Collection
    {
        return app(OutstationService::class)->published();
    }

    #[Computed]
    public function parishChurch(): string
    {
        return app(OutstationService::class)->parishChurchLabel();
    }

    /**
     * @return Collection<int, Zone>
     */
    #[Computed]
    public function zones(): Collection
    {
        return Zone::query()->active()->inFlowOrder()->get();
    }

    protected function rules(): array
    {
        return $this->captchaRules(app(ParishRegistrationService::class)->rules([
            'phone_number' => $this->phone_number,
            'phone_dial_code' => $this->phone_dial_code,
        ]));
    }

    protected function messages(): array
    {
        return [
            'email.required_without' => __('Give an email address or a phone number.'),
            'phone_number.required_without' => __('Give a phone number or an email address.'),
            'email.unique' => __('This email is already registered with the parish.'),
        ];
    }

    protected function validationAttributes(): array
    {
        return ['outstation_id' => 'church', 'zone_id' => 'zone', 'phone_number' => 'phone number'];
    }

    public function submit(): void
    {
        $data = $this->validate();

        app(ParishRegistrationService::class)->submit($data);

        $this->resetCaptcha();
        $this->submitted = true;
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Register with the parish')" :crumbs="[__('Parish') => route('about')]">
        {{ __('New to the parish? Send your details and the parish will confirm your registration.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-3xl px-4 pb-12 sm:px-6">
        @if ($submitted)
            <div class="rounded-2xl border border-brand-300 bg-brand-50 p-8 text-center">
                <flux:icon.check-circle class="mx-auto size-10 text-brand-600" />
                <h2 class="mt-3 font-heading text-xl font-bold text-ink">{{ __('Registration received') }}</h2>
                <p class="mt-2 text-sm text-slate-600">{{ __('Your registration is awaiting approval. You will be contacted once it is confirmed.') }}</p>
            </div>
        @else
            <form wire:submit="submit" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6">
                <flux:input wire:model="name" :label="__('Full name')" badge="required" :placeholder="__('e.g. Mary Okafor')" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="email" type="email" :label="__('Email')" :placeholder="__('e.g. mary@example.com')" :description:trailing="__('An email or a phone number is needed.')" />
                    <x-form.phone-field wire:model="phone_number" dial-code="phone_dial_code" iso2="phone_iso2" :label="__('Phone')" :placeholder="__('e.g. 0803 000 0000')" />
                </div>

                @if ($this->outstations->isNotEmpty() || $this->zones->isNotEmpty())
                    <div class="grid gap-4 sm:grid-cols-2">
                        @if ($this->outstations->isNotEmpty())
                            <flux:select wire:model="outstation_id" :label="__('Church you attend')">
                                <flux:select.option value="">{{ $this->parishChurch }}</flux:select.option>
                                @foreach ($this->outstations as $outstation)
                                    <flux:select.option :value="(string) $outstation->id">{{ $outstation->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                        @if ($this->zones->isNotEmpty())
                            <flux:select wire:model="zone_id" :label="__('Zone you live in (optional)')">
                                <flux:select.option value="">{{ __('Not sure') }}</flux:select.option>
                                @foreach ($this->zones as $zone)
                                    <flux:select.option :value="(string) $zone->id">{{ $zone->publicName() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                    </div>
                @endif

                <flux:input wire:model="address" :label="__('Address (optional)')" :placeholder="__('e.g. 12 Market Road')" />
                <flux:textarea wire:model="note" rows="2" :label="__('Anything the parish should know (optional)')" :placeholder="__('e.g. Moved here from another parish in January')" />

                @if ($this->captchaRequired())
                    <x-form.captcha action="register" />
                @endif

                <div class="flex justify-end border-t border-slate-100 pt-5">
                    <flux:button type="submit" variant="primary" icon="paper-airplane" wire:loading.attr="disabled">{{ __('Send registration') }}</flux:button>
                </div>
            </form>
        @endif
    </div>
</div>
